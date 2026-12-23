<?php

/**
 * CaseTargetResolver: which object a case step acts on, from the items it received.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case\Nodes;

use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCP\IL10N;
use RuntimeException;

/**
 * Works out the distinct objects a case step acts on.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
 */
class CaseTargetResolver {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations for the refusal.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The distinct objects the step acts on, with the register and schema
	 * the received item names in its `@self` block, when numeric and when the
	 * target is that item's own object (a configured `uuid` naming another
	 * object carries none).
	 *
	 * @param array $items The incoming items.
	 * @param array $config The step configuration.
	 *
	 * @return array<string, CaseAnchor> The targets, by uuid.
	 *
	 * @throws RuntimeException When an item names no object.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	public function targets(array $items, array $config): array {
		$configured = ($config['uuid'] ?? null);
		$targets = [];
		foreach ($items as $item) {
			$target = $this->targetOf(item: $item, configured: $configured);
			$targets[$target->objectUuid] = $target;
		}

		return $targets;
	}//end targets()

	/**
	 * The object one received item makes the step act on.
	 *
	 * @param mixed $item The incoming item.
	 * @param mixed $configured The configured `uuid` template, when any.
	 *
	 * @return CaseAnchor The target, with the register and schema only when they are its own.
	 *
	 * @throws RuntimeException When the item names no object.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	private function targetOf(mixed $item, mixed $configured): CaseAnchor {
		$json = self::arrayOrEmpty(value: ($item[FlowItems::JSON] ?? []));
		$own = self::ownUuid(json: $json);
		$uuid = self::resolveUuid(configured: $configured, json: $json);
		if ($uuid === '') {
			throw new RuntimeException($this->l10n->t('A case step could not work out which object the case is from the item it received.'));
		}

		// The register and schema in `@self` belong to the RECEIVED item. A configured `uuid` may name another
		// object (a parent, a related record); anchoring that object's plan to the item's register and schema
		// would make a later ensure refuse the anchor and every read that filters on them miss the rows, so
		// such a plan is anchored to neither.
		$self = self::arrayOrEmpty(value: ($json['@self'] ?? []));
		$ownObject = ($uuid === $own);

		return new CaseAnchor(
			objectUuid: $uuid,
			registerId: $this->anchorId(value: ($self['register'] ?? null), ownObject: $ownObject),
			schemaId: $this->anchorId(value: ($self['schema'] ?? null), ownObject: $ownObject)
		);
	}//end targetOf()

	/**
	 * The object uuid: the configured template rendered over the item, or the item's own.
	 *
	 * @param mixed $configured The configured `uuid` template, when any.
	 * @param array $json       The item's data.
	 *
	 * @return string The trimmed uuid, possibly ''.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate is the engine's
	 * stateless template renderer and every node calls it this way.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	private static function resolveUuid(mixed $configured, array $json): string {
		if (is_string($configured) === true && trim($configured) !== '') {
			return trim((string)FlowValueTemplate::render($configured, $json));
		}

		return self::ownUuid(json: $json);
	}//end resolveUuid()

	/**
	 * The received item's own uuid (or id), trimmed; '' when it names none.
	 *
	 * @param array<string, mixed> $json The item's data.
	 *
	 * @return string The uuid.
	 */
	private static function ownUuid(array $json): string {
		return trim((string)($json['uuid'] ?? ($json['id'] ?? '')));
	}//end ownUuid()

	/**
	 * An array value, or an empty one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array The value when it is an array, otherwise [].
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	private static function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end arrayOrEmpty()

	/**
	 * The register or schema id to anchor a plan to: the item's own, only for the item's own object.
	 *
	 * @param mixed $value The `@self` value.
	 * @param bool $ownObject Whether the target is the object the item is.
	 *
	 * @return int|null The id, or null when it is not numeric or the target is another object.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	private function anchorId(mixed $value, bool $ownObject): ?int {
		if ($ownObject === false) {
			return null;
		}

		return $this->intOrNull(value: $value);
	}//end anchorId()

	/**
	 * A numeric id, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null The id.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-flow-step-opens-or-advances-a-case
	 */
	private function intOrNull(mixed $value): ?int {
		if (is_string($value) === true && ctype_digit($value) === true) {
			return (int)$value;
		}

		if (is_int($value) === false) {
			return null;
		}

		return $value;
	}//end intOrNull()
}//end class
