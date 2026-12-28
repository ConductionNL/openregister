<?php

/**
 * SchemaPropertyInheritance
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use Exception;
use OCA\OpenRegister\Support\NameList;

/**
 * Merges a child schema's properties over its resolved parent's.
 *
 * A child may override metadata freely and add constraints, but may not relax
 * a constraint of its parent (Liskov substitution). Each instance reports
 * violations for one schema, at one property path.
 *
 * @spec exclude Internal helper of SchemaMapper schema extension; behaviour pinned by SchemaPropertyInheritanceGoldenTest.
 */
final class SchemaPropertyInheritance {

	/**
	 * Fields a child may override freely.
	 *
	 * The names are in schema-property-metadata-fields.json, beside this class, read through NameList.
	 */
	private const METADATA_FIELDS_FILE = __DIR__ . '/schema-property-metadata-fields.json';

	/**
	 * Fields whose change is checked against the parent's value.
	 *
	 * The names are in schema-property-validation-fields.json, beside this class, read through NameList.
	 */
	private const VALIDATION_FIELDS_FILE = __DIR__ . '/schema-property-validation-fields.json';

	/**
	 * Constraints a child may not change once the parent sets them, with their violation message
	 * (`fixedValueMessages`), and numeric bounds with the direction in which a child would relax
	 * them and its comparison sign (`boundRelaxations`), in schema-property-relaxation-rules.json.
	 */
	private const RULES_FILE = __DIR__ . '/schema-property-relaxation-rules.json';

	/**
	 * The rules file once read, or null before the first read.
	 *
	 * @var array{fixedValueMessages: array<string, string>, boundRelaxations: array<string, array{0: string, 1: int}>}|null
	 */
	private static ?array $rules = null;

	/**
	 * The relaxation rules, read from RULES_FILE once per request.
	 *
	 * @return array{fixedValueMessages: array<string, string>, boundRelaxations: array<string, array{0: string, 1: int}>}
	 *
	 * @throws \JsonException When the rules file is not valid JSON.
	 */
	private static function rules(): array {
		if (self::$rules === null) {
			self::$rules = json_decode((string) file_get_contents(self::RULES_FILE), true, 4, JSON_THROW_ON_ERROR);
		}

		return self::$rules;
	}//end rules()

	/**
	 * Constructor.
	 *
	 * @param string $schemaId The child schema, for violation messages.
	 * @param string $path     The property path being merged, for violation messages.
	 *
	 * @spec exclude Internal helper of SchemaMapper schema extension, pinned by SchemaPropertyInheritanceGoldenTest.
	 */
	public function __construct(
		private readonly string $schemaId,
		private readonly string $path = '',
	) {
	}//end __construct()

	/**
	 * Merge the child's properties over the parent's.
	 *
	 * @param array $parentProperties The parent's resolved properties.
	 * @param array $childProperties  The child's own properties.
	 *
	 * @throws Exception If the child relaxes a constraint of the parent.
	 *
	 * @return array The merged properties.
	 *
	 * @spec exclude Internal helper of SchemaMapper schema extension, pinned by SchemaPropertyInheritanceGoldenTest.
	 */
	public function mergeProperties(array $parentProperties, array $childProperties): array {
		$merged = $parentProperties;

		foreach ($childProperties as $propertyName => $childProperty) {
			$merged[$propertyName] = $this->mergeNamedProperty(
				propertyName: $propertyName,
				pair: [($merged[$propertyName] ?? null), $childProperty]
			);
		}

		return $merged;
	}//end mergeProperties()

	/**
	 * One child property merged over its parent's: a new or null parent property is the child's.
	 *
	 * A property that is not an array on either side is replaced, provided
	 * the child does not empty what the parent constrained.
	 *
	 * @param int|string $propertyName The property's name.
	 * @param array      $pair         The parent's definition (or null) and the child's definition.
	 *
	 * @return mixed The merged definition.
	 *
	 * @throws Exception When the child relaxes or removes a parent constraint.
	 */
	private function mergeNamedProperty(int|string $propertyName, array $pair): mixed {
		[$parentProperty, $childProperty] = $pair;
		if ($parentProperty === null) {
			return $childProperty;
		}

		$atProperty = $this->atPath(path: (string) $propertyName);
		if (is_array($parentProperty) === false || is_array($childProperty) === false) {
			$atProperty->assertNotRemoved(pair: $pair);
			return $childProperty;
		}

		return $atProperty->mergeProperty(parentProperty: $parentProperty, childProperty: $childProperty);
	}//end mergeNamedProperty()

	/**
	 * The same merge, at another property path.
	 *
	 * @param string $path The property path.
	 *
	 * @return self The merge at that path.
	 */
	private function atPath(string $path): self {
		return new self(schemaId: $this->schemaId, path: $path);
	}//end atPath()

	/**
	 * Merge one child property definition over the parent's definition at this path.
	 *
	 * @param array $parentProperty The parent's definition.
	 * @param array $childProperty  The child's definition.
	 *
	 * @throws Exception If the child relaxes a constraint of the parent.
	 *
	 * @return array The merged definition.
	 */
	private function mergeProperty(array $parentProperty, array $childProperty): array {
		$merged = $parentProperty;

		foreach ($childProperty as $key => $childValue) {
			$merged[$key] = $childValue;
			if (isset($parentProperty[$key]) === true) {
				$merged[$key] = $this->mergeValue(key: $key, pair: [$parentProperty[$key], $childValue]);
			}
		}

		return $merged;
	}//end mergeProperty()

	/**
	 * Merge one key of a definition that both parent and child set.
	 *
	 * @param int|string $key  The definition key.
	 * @param array      $pair The parent's value and the child's value.
	 *
	 * @throws Exception If the child relaxes a constraint of the parent.
	 *
	 * @return mixed The merged value.
	 */
	private function mergeValue(int|string $key, array $pair): mixed {
		[$parentValue, $childValue] = $pair;

		if (in_array($key, NameList::read(file: self::METADATA_FIELDS_FILE)) === true) {
			return $childValue;
		}

		if (in_array($key, ['properties', 'items'], true) === true && self::bothArrays(pair: $pair) === true) {
			return $this->atPath(path: "{$this->path}.{$key}")->mergeNested(parentValue: $parentValue, childValue: $childValue);
		}

		return $this->mergeConstraintOrObject(key: $key, pair: $pair);
	}//end mergeValue()

	/**
	 * Merge a value that is not metadata nor a nested schema: a validation keyword, a scalar or an object.
	 *
	 * @param int|string $key  The keyword.
	 * @param array      $pair The parent's and the child's value.
	 *
	 * @return mixed The merged value.
	 *
	 * @throws Exception When the child relaxes a parent constraint.
	 */
	private function mergeConstraintOrObject(int|string $key, array $pair): mixed {
		[$parentValue, $childValue] = $pair;
		if (in_array($key, NameList::read(file: self::VALIDATION_FIELDS_FILE)) === true) {
			$this->assertNotRelaxed(constraint: (string) $key, pair: $pair);
			return $childValue;
		}

		if (self::bothArrays(pair: $pair) === false) {
			return $childValue;
		}

		return $this->atPath(path: "{$this->path}.{$key}")->mergeProperty(parentProperty: $parentValue, childProperty: $childValue);
	}//end mergeConstraintOrObject()

	/**
	 * Whether the parent's and the child's value are both arrays.
	 *
	 * @param array $pair The parent's and the child's value.
	 *
	 * @return bool
	 */
	private static function bothArrays(array $pair): bool {
		return is_array($pair[0]) === true && is_array($pair[1]) === true;
	}//end bothArrays()

	/**
	 * Merge nested property definitions (properties or items), keyed by name.
	 *
	 * @param array $parentValue The parent's nested definitions.
	 * @param array $childValue  The child's nested definitions.
	 *
	 * @throws Exception If the child relaxes a nested constraint.
	 *
	 * @return array The merged nested definitions.
	 */
	private function mergeNested(array $parentValue, array $childValue): array {
		$merged = [];
		foreach ($childValue as $nestedKey => $nestedChild) {
			$merged[$nestedKey] = $this->mergeNestedEntry(
				nestedKey: $nestedKey,
				pair: [($parentValue[$nestedKey] ?? null), $nestedChild]
			);
		}

		return $this->withInherited(merged: $merged, parentValue: $parentValue);
	}//end mergeNested()

	/**
	 * One nested entry: the child's when the parent has none (or null), else merged over the parent's.
	 *
	 * @param int|string $nestedKey The nested key.
	 * @param array      $pair      The parent's entry (or null) and the child's entry.
	 *
	 * @return mixed The merged entry.
	 */
	private function mergeNestedEntry(int|string $nestedKey, array $pair): mixed {
		[$nestedParent, $nestedChild] = $pair;
		if ($nestedParent === null) {
			return $nestedChild;
		}

		return $this->atPath(path: "{$this->path}.{$nestedKey}")->mergeProperty(parentProperty: $nestedParent, childProperty: $nestedChild);
	}//end mergeNestedEntry()

	/**
	 * Add every parent entry the merge does not hold (or holds as null).
	 *
	 * @param array $merged      The merged child entries.
	 * @param array $parentValue The parent's entries.
	 *
	 * @return array
	 */
	private function withInherited(array $merged, array $parentValue): array {
		foreach ($parentValue as $nestedKey => $nestedParent) {
			if (isset($merged[$nestedKey]) === false) {
				$merged[$nestedKey] = $nestedParent;
			}
		}

		return $merged;
	}//end withInherited()

	/**
	 * Reject a change of a validation field that relaxes the parent's constraint.
	 *
	 * @param string $constraint The validation field.
	 * @param array  $pair       The parent's value and the child's value.
	 *
	 * @throws Exception If the change relaxes the constraint.
	 *
	 * @return void
	 */
	private function assertNotRelaxed(string $constraint, array $pair): void {
		match (true) {
			$constraint === 'type' => $this->assertTypeNotWidened(pair: $pair),
			$constraint === 'enum' => $this->assertEnumNotWidened(pair: $pair),
			isset(self::rules()['fixedValueMessages'][$constraint]) === true => $this->assertFixedValueKept(constraint: $constraint, pair: $pair),
			isset(self::rules()['boundRelaxations'][$constraint]) === true => $this->assertBoundNotRelaxed(constraint: $constraint, pair: $pair),
			default => null,
		};
	}//end assertNotRelaxed()

	/**
	 * Reject a type change that admits types the parent does not.
	 *
	 * @param array $pair The parent's type and the child's type.
	 *
	 * @throws Exception If the child's type is not the parent's or a subset of it.
	 *
	 * @return void
	 */
	private function assertTypeNotWidened(array $pair): void {
		[$parentValue, $childValue] = $pair;
		if ($parentValue === $childValue) {
			return;
		}

		$parentIsArray = is_array($parentValue);
		if ($parentIsArray !== is_array($childValue)) {
			throw new Exception("Schema '{$this->schemaId}': Property '{$this->path}' type change is not compatible");
		}

		if ($parentIsArray === true) {
			$this->assertTypesNotAdded(parentValue: $parentValue, childValue: $childValue);
			return;
		}

		$this->refuse(format: "Schema '%s': Property '%s' cannot change type from '%s' to '%s'", args: [$parentValue, $childValue]);
	}//end assertTypeNotWidened()

	/**
	 * Refuse a union type that adds types the parent does not allow.
	 *
	 * @param array $parentValue The parent's types.
	 * @param array $childValue  The child's types.
	 *
	 * @return void
	 *
	 * @throws Exception When the child adds a type.
	 */
	private function assertTypesNotAdded(array $parentValue, array $childValue): void {
		if (count(array_diff($childValue, $parentValue)) > 0) {
			$format = "Schema '%s': Property '%s' cannot change type from %s to %s (adds types not in parent)";
			$this->refuse(format: $format, args: [json_encode($parentValue), json_encode($childValue)]);
		}
	}//end assertTypesNotAdded()

	/**
	 * Reject an enum that adds values the parent does not allow.
	 *
	 * @param array $pair The parent's enum and the child's enum.
	 *
	 * @throws Exception If the child's enum adds values.
	 *
	 * @return void
	 */
	private function assertEnumNotWidened(array $pair): void {
		[$parentValue, $childValue] = $pair;
		if (is_array($parentValue) === false || is_array($childValue) === false) {
			return;
		}

		$diff = array_diff($childValue, $parentValue);
		if (count($diff) > 0) {
			$this->refuse(format: "Schema '%s': Property '%s' enum cannot add values not in parent (added: %s)", args: [json_encode($diff)]);
		}
	}//end assertEnumNotWidened()

	/**
	 * Reject a change of a format or pattern the parent sets.
	 *
	 * @param string $constraint The constraint, a key of the rules' fixedValueMessages.
	 * @param array  $pair       The parent's value and the child's value.
	 *
	 * @throws Exception If the child changes the parent's value.
	 *
	 * @return void
	 */
	private function assertFixedValueKept(string $constraint, array $pair): void {
		[$parentValue, $childValue] = $pair;
		if ($parentValue !== null && $parentValue !== $childValue) {
			$this->refuse(format: self::rules()['fixedValueMessages'][$constraint], args: [$parentValue, $childValue]);
		}
	}//end assertFixedValueKept()

	/**
	 * Reject a numeric bound moved in the direction that relaxes it.
	 *
	 * @param string $constraint The bound, a key of the rules' boundRelaxations.
	 * @param array  $pair       The parent's bound and the child's bound.
	 *
	 * @throws Exception If the child relaxes the bound.
	 *
	 * @return void
	 */
	private function assertBoundNotRelaxed(string $constraint, array $pair): void {
		[$parentValue, $childValue] = $pair;
		if (is_numeric($parentValue) === false || is_numeric($childValue) === false) {
			return;
		}

		[$direction, $sign] = self::rules()['boundRelaxations'][$constraint];
		if (($childValue <=> $parentValue) === $sign) {
			$format = "Schema '%s': Property '%s' %s cannot be %s from %s to %s (relaxes constraint)";
			$this->refuse(format: $format, args: [$constraint, $direction, $parentValue, $childValue]);
		}
	}//end assertBoundNotRelaxed()

	/**
	 * Reject a child that empties a scalar property the parent sets.
	 *
	 * @param array $pair The parent's value and the child's value.
	 *
	 * @throws Exception If the parent has a value and the child is empty.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called on another instance of this class.
	 */
	private function assertNotRemoved(array $pair): void {
		[$parentValue, $childValue] = $pair;
		if (empty($parentValue) === false && empty($childValue) === true) {
			$this->refuse(format: "Schema '%s': Property '%s' cannot remove constraints (parent had value, child is empty)");
		}
	}//end assertNotRemoved()

	/**
	 * Throw the refusal: the format gets this schema's id and the property path, then the arguments.
	 *
	 * @param string $format The sprintf format, starting with the schema id and path.
	 * @param array  $args   The remaining sprintf arguments.
	 *
	 * @return never
	 *
	 * @throws Exception Always.
	 */
	private function refuse(string $format, array $args = []): never {
		throw new Exception(sprintf($format, $this->schemaId, $this->path, ...$args));
	}//end refuse()
}//end class
