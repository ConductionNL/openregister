<?php

/**
 * Builds the payload an object-write step writes for one item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IL10N;
use RuntimeException;

/**
 * Templates the configured fields, or reads the object at `payloadFrom`.
 */
final class ObjectWritePayload {

	/**
	 * Reads paths and placeholders out of the item.
	 *
	 * @var ObjectWriteTemplate
	 */
	public readonly ObjectWriteTemplate $template;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations.
	 */
	public function __construct(private readonly IL10N $l10n) {
		$this->template = new ObjectWriteTemplate();
	}//end __construct()

	/**
	 * Template the configured field mapping against one item.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan: fields, missing-field policy and `payloadFrom`.
	 * @param array           $json The item's record.
	 *
	 * Templated values are then cast to the target schema's declared scalar types
	 * ({@see ObjectWriteTypes}): a placeholder that resolves to the text "8" lands
	 * in an integer property as 8.
	 *
	 * @return array The payload to write.
	 *
	 * @throws RuntimeException When a value is unresolvable and `onMissing` is `fail`.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectWriteTypes::cast() is the stateless scalar caster of the node.
	 */
	public function build(ObjectWritePlan $plan, array $json): array {
		$properties = $plan->schema->getProperties();
		if (trim($plan->payloadFrom) !== '') {
			return ObjectWriteTypes::cast(payload: $this->wholePayload(path: trim($plan->payloadFrom), json: $json), properties: $properties);
		}

		$payload = $this->buildMap(plan: $plan, level: new ObjectWriteMappingLevel(fields: $plan->fields), json: $json);
		return ObjectWriteTypes::cast(payload: $payload, properties: $properties);
	}//end build()

	/**
	 * Template the step's `inputs` against one item; an input that does not resolve, or resolves to null, is omitted.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan: its sync options.
	 * @param array           $json The item's record.
	 *
	 * @return array<string, mixed> The inputs, by name.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-passes-transient-transition-inputs-to-the-apps-lifecycle-actions-req-fesr-019
	 */
	public function inputs(ObjectWritePlan $plan, array $json): array {
		$inputs = [];
		foreach ($plan->sync->inputs as $name => $value) {
			$resolved = $this->template->resolve(value: $value, json: $json);
			if ($resolved['resolved'] === true && $resolved['value'] !== null) {
				$inputs[(string)$name] = $resolved['value'];
			}
		}

		return $inputs;
	}//end inputs()

	/**
	 * Template one level of a field mapping; a nested map is templated too.
	 *
	 * A nested map (`address: {houseNumber: "{{answers.nr}}"}`) is resolved key
	 * by key, with the same missing-field policy as the top level. A nested map
	 * whose every key is missing is omitted, never written as `{}`. A list is a
	 * literal and passes through unchanged.
	 *
	 * @param ObjectWritePlan         $plan  The step's resolved plan.
	 * @param ObjectWriteMappingLevel $level The mapping at this level, with its dotted path for messages.
	 * @param array                   $json  The item's record.
	 *
	 * @return array The payload at this level.
	 *
	 * @throws RuntimeException When a value is unresolvable and `onMissing` is `fail`.
	 *
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 */
	private function buildMap(ObjectWritePlan $plan, ObjectWriteMappingLevel $level, array $json): array {
		$payload = [];
		foreach ($level->fields as $key => $value) {
			$path = $level->pathOf(key: $key);
			if (self::isNestedMap(value: $value) === true) {
				$nested = $this->buildMap(plan: $plan, level: $level->under(key: $key, fields: $value), json: $json);
				if ($nested !== []) {
					$payload[(string)$key] = $nested;
				}

				continue;
			}

			$resolved = $this->template->resolve(value: $value, json: $json);
			if ($resolved['resolved'] === true) {
				$payload[(string)$key] = $resolved['value'];
			}

			$this->guardMissingField(plan: $plan, field: ['key' => $path, 'resolved' => $resolved['resolved']]);
		}

		return $payload;
	}//end buildMap()

	/**
	 * Whether a mapping value is a nested mapping: a non-empty keyed array.
	 *
	 * @param mixed $value The mapping value.
	 *
	 * @return bool True when the value is a keyed, non-empty array.
	 *
	 * @psalm-assert-if-true array<mixed, mixed> $value
	 */
	private static function isNestedMap(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === false;
	}//end isNestedMap()

	/**
	 * Fail an unresolved field when `onMissing` says so; otherwise it is omitted.
	 *
	 * Omission — not `""`, not `null`, not `{}`. OpenRegister's validator rejects
	 * both `{}` and `null` for an object property nested inside an array item, and
	 * an empty string is worse still: it passes validation and writes a wrong value.
	 *
	 * @param ObjectWritePlan                    $plan  The step's resolved plan.
	 * @param array{key: string, resolved: bool} $field The field and whether it resolved.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the value is unresolved and `onMissing` is `fail`.
	 */
	private function guardMissingField(ObjectWritePlan $plan, array $field): void {
		if ($field['resolved'] === false && $plan->onMissing === ObjectWriteOptions::ON_MISSING_FAIL) {
			throw new RuntimeException(
				$this->l10n->t('The value for field "%s" could not be resolved from the item.', [$field['key']])
			);
		}
	}//end guardMissingField()

	/**
	 * The object at a path, written whole.
	 *
	 * `fields` enumerates the properties to write, which requires knowing them up
	 * front: a synchronization with no mapping has no such list, and that single
	 * gap refused 98 of 99 unmigratable synchronizations measured on the dev
	 * instance. `payloadFrom` names a path whose resolved value IS the payload.
	 *
	 * An unresolvable path THROWS regardless of `onMissing`, deliberately.
	 * `onMissing: omit` is a per-field rule: it drops one property and writes the
	 * rest. There is no "rest" here, and omitting a whole payload would write a
	 * BLANK object.
	 *
	 * @param string $path The configured path.
	 * @param array  $json The item's record.
	 *
	 * @return array The payload to write.
	 *
	 * @throws RuntimeException When the path holds no object.
	 */
	private function wholePayload(string $path, array $json): array {
		$found = $this->template->lookup(path: $path, json: $json);
		if (is_array($found['value']) === false) {
			throw new RuntimeException(
				$this->l10n->t(
					'"payloadFrom" path "%s" did not resolve to an object on this item, so there is '
					. 'nothing to write. Writing an empty object instead would create a blank record.',
					[$path]
				)
			);
		}

		return $found['value'];
	}//end wholePayload()
}//end class
