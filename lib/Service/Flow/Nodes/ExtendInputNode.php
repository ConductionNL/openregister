<?php

/**
 * Replaces object references on the item with the objects they name.
 *
 * The endpoint pipeline's `extend_input` rule had no flow equivalent, so an
 * integration that needed the referenced objects next to the data it received
 * had to be built as an endpoint rule chain. This node is that capability as a
 * step: each configured property holding a reference (a uuid, an id, or a URL
 * ending in one) is replaced by the object it names; a property holding a list
 * of references becomes the list of objects.
 *
 * Two departures from the rule, both deliberate:
 *
 *  - The reads run AS the run's acting identity (`runAs`) through the
 *    RBAC-enforcing object read. A flow must not hand on an object its acting
 *    identity may not read.
 *  - A reference that does not resolve FAILS the step. The rule skipped it and
 *    left the raw reference in place; downstream that is indistinguishable from
 *    an extended item whose author forgot the property, and the step would be
 *    recorded as completed having done nothing.
 *
 * A property that is absent, null or empty holds no reference, and a property
 * that already holds an object (a keyed array) has been extended: both are left
 * as they are.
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
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FieldAssignment;
use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use RuntimeException;
use UnexpectedValueException;

/**
 * Puts the objects that configured properties refer to on each item.
 */
class ExtendInputNode extends ObjectNodeBase implements
	IFlowNode,
	ExtendInputNodeInterface,
	IFlowNodeConfigKeys,
	IFlowNodeConfigForm,
	IFlowNodeTaxonomy
{

	/**
	 * The step type.
	 *
	 * @var string
	 */
	public const NODE_ID = 'openregister.extend-input';

	/**
	 * Constructor.
	 *
	 * @param ExtendReferenceReader $references   Resolves the acting identity and reads the referenced objects.
	 * @param FlowNodePresentation  $presentation Translations and the palette icon.
	 */
	public function __construct(
		private readonly ExtendReferenceReader $references,
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return self::NODE_ID;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->presentation->l10n->t('Extend references');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->presentation->l10n->t('Replace the object references in chosen fields of the item with the objects they name.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->presentation->urls->imagePath('core', 'actions/external.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of an extend-input step.
	 *
	 * `properties` lists the item fields (dotted paths allowed) whose references
	 * are replaced by the objects they name.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['properties'];
	}//end configKeys()

	/**
	 * The editor form.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		$l10n = $this->presentation->l10n;

		return [
			[
				'key' => 'properties',
				'label' => $l10n->t('Fields'),
				'type' => 'text',
				'required' => true,
				'help' => $l10n->t('The fields holding object references, separated by commas. Use dots for nested fields, such as case.owner.'),
			],
		];
	}//end configForm()

	/**
	 * Refuse a step that names no field to extend.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When no field, or a field that is not text, is named.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->requireFields(properties: $this->namedProperties(config: $config));
	}//end validateConfig()

	/**
	 * Extend every item.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with its references replaced by the objects.
	 *
	 * @throws RuntimeException When the run has no usable acting identity, or a reference does not resolve.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		if ($call->items === []) {
			return [];
		}

		$scope = $this->scope(call: $call);

		$out = [];
		foreach ($call->items as $index => $item) {
			$out[] = FlowItems::item(
				json: $this->extendJson(json: (array)($item[FlowItems::JSON] ?? []), scope: $scope),
				options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: (int)$index)
			);
		}

		return $out;
	}//end execute()

	/**
	 * The fields to extend and the identity to read as, both checked before any item is touched.
	 *
	 * @param FlowNodeCall $call The step configuration and the run context.
	 *
	 * @return ExtendReferenceScope
	 *
	 * @throws UnexpectedValueException When no field, or a field that is not text, is named.
	 * @throws RuntimeException         When the run has no usable acting identity.
	 */
	private function scope(FlowNodeCall $call): ExtendReferenceScope {
		$properties = $this->properties(config: $call->config);

		return new ExtendReferenceScope(properties: $properties, owner: $this->references->owner(context: $call->context));
	}//end scope()

	/**
	 * One item's record with the references in each configured field replaced by the objects.
	 *
	 * @param array                $json  The item's record.
	 * @param ExtendReferenceScope $scope The fields and the acting identity.
	 *
	 * @return array The extended record.
	 *
	 * @throws RuntimeException When a reference does not resolve.
	 */
	private function extendJson(array $json, ExtendReferenceScope $scope): array {
		foreach ($scope->properties as $property) {
			$value = FlowFieldPath::read(json: $json, path: $property);
			if (self::holdsReferences(value: $value) === false) {
				continue;
			}

			FlowFieldPath::assign(
				json: $json,
				write: new FieldAssignment(path: $property, value: $this->references->extend(owner: $scope->owner, value: $value, property: $property))
			);
		}

		return $json;
	}//end extendJson()

	/**
	 * What kind of step this is: it reads from the register.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-node-taxonomy/spec.md#requirement-a-node-declares-a-semantic-kind-drawn-from-bpmn
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SERVICE_TASK;
	}//end getKind()

	/**
	 * The configured fields, from a list or a comma-separated text.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return array<int, string> The field paths.
	 *
	 * @throws UnexpectedValueException When no field, or a field that is not text, is named.
	 */
	private function properties(array $config): array {
		$properties = $this->namedProperties(config: $config);
		$this->requireFields(properties: $properties);

		return $properties;
	}//end properties()

	/**
	 * The field paths the configuration names, trimmed and without duplicates; none when it names none.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return array<int, string> The field paths.
	 *
	 * @throws UnexpectedValueException When a field that is not text is named.
	 */
	private function namedProperties(array $config): array {
		$properties = [];
		foreach ($this->rawProperties(config: $config) as $property) {
			$property = $this->trimmedProperty(property: $property);
			if ($property !== '') {
				$properties[] = $property;
			}
		}

		return array_values(array_unique($properties));
	}//end namedProperties()

	/**
	 * Refuse a configuration that names no field.
	 *
	 * @param array<int, string> $properties The field paths named.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When no field is named.
	 */
	private function requireFields(array $properties): void {
		if ($properties === []) {
			throw new UnexpectedValueException($this->presentation->l10n->t('An extend-references step needs the fields to extend.'));
		}
	}//end requireFields()

	/**
	 * The configured fields as given: a list, or a comma-separated text split into one.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return array The untrimmed fields.
	 *
	 * @throws UnexpectedValueException When the fields are neither a list nor a text.
	 */
	private function rawProperties(array $config): array {
		$raw = ($config['properties'] ?? null);
		if (is_string($raw) === true) {
			$raw = explode(',', $raw);
		}

		if (is_array($raw) === false) {
			throw new UnexpectedValueException($this->presentation->l10n->t('An extend-references step needs the fields to extend.'));
		}

		return $raw;
	}//end rawProperties()

	/**
	 * One configured field, trimmed.
	 *
	 * @param mixed $property The configured field.
	 *
	 * @return string The trimmed field path, '' for a blank one.
	 *
	 * @throws UnexpectedValueException When the field is not text.
	 */
	private function trimmedProperty(mixed $property): string {
		if (is_string($property) === false) {
			throw new UnexpectedValueException($this->presentation->l10n->t('An extend-references step\'s fields must be text.'));
		}

		return trim($property);
	}//end trimmedProperty()

	/**
	 * Whether a value is a reference or a list of references to resolve.
	 *
	 * Absent, null and empty hold none; a keyed array is an object already.
	 *
	 * @param mixed $value The field's value.
	 *
	 * @return bool True when there is something to resolve.
	 */
	private static function holdsReferences(mixed $value): bool {
		if (self::isReference(value: $value) === true) {
			return true;
		}

		if (is_array($value) === false || $value === [] || array_is_list($value) === false) {
			return false;
		}

		return self::allReferences(list: $value);
	}//end holdsReferences()

	/**
	 * Whether every entry of a list is a reference.
	 *
	 * @param array<int, mixed> $list The list.
	 *
	 * @return bool True when no entry is anything but a reference.
	 */
	private static function allReferences(array $list): bool {
		foreach ($list as $entry) {
			if (self::isReference(value: $entry) === false) {
				return false;
			}
		}

		return true;
	}//end allReferences()

	/**
	 * Whether a value is one reference: non-empty text or an id.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a reference.
	 */
	private static function isReference(mixed $value): bool {
		return is_int($value) === true || (is_string($value) === true && trim($value) !== '');
	}//end isReference()

}//end class
