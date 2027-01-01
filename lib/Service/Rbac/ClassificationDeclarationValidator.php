<?php

/**
 * ClassificationDeclarationValidator: refuses a classification block that cannot be honoured.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Finds what is wrong with an `x-openregister-classification` block.
 *
 * Every fault is an error, not a warning: the block decides who reads which
 * objects, and each way of getting it wrong is silent afterwards. A label
 * property the schema does not declare would leave every object unlabelled,
 * and so hidden from everyone below the top level.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-schema-declares-its-own-ordered-classification-vocabulary
 */
final class ClassificationDeclarationValidator {

	/**
	 * The schema key the block sits under: the scale's own.
	 *
	 * @var string
	 */
	public const ANNOTATION = ClassificationScale::ANNOTATION;

	/**
	 * The faults in a block, empty when it can be honoured.
	 *
	 * @param mixed               $block      The block as written.
	 * @param array<string,mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-schema-declares-its-own-ordered-classification-vocabulary
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	public function validate(mixed $block, array $properties): array {
		if (is_array($block) === false) {
			return ['must be an object with property and levels'];
		}

		$errors = $this->levelErrors(levels: ($block['levels'] ?? null));
		$errors = array_merge(
			$errors,
			self::located(where: 'property', problem: self::propertyProblem(property: ($block['property'] ?? null), properties: $properties))
		);

		return ($errors !== []) ? $errors : $this->declaredErrors(block: $block, properties: $properties);
	}//end validate()

	/**
	 * The faults in the default, the clearances, the ceilings, the floor and the administrator clearance of a block whose levels and property hold.
	 *
	 * @param array<string,mixed> $block      The block, its levels already checked.
	 * @param array<string,mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 */
	private function declaredErrors(array $block, array $properties): array {
		$levels = array_values($block['levels']);

		return array_merge(
			$this->defaultErrors(block: $block, levels: $levels),
			$this->clearanceErrors(clearances: ($block['clearances'] ?? []), levels: $levels),
			$this->ceilingErrors(ceilings: ($block['ceilings'] ?? []), levels: $levels),
			$this->floorErrors(floor: ($block['floor'] ?? null), properties: $properties),
			$this->administratorErrors(block: $block)
		);
	}//end declaredErrors()

	/**
	 * A declared `administratorClearance`, when one is written: `top` or `groups`.
	 *
	 * @param array<string,mixed> $block The block.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	private function administratorErrors(array $block): array {
		$key = ClassificationScale::ADMINISTRATOR_CLEARANCE;
		if (array_key_exists($key, $block) === false
			|| in_array($block[$key], [ClassificationScale::ADMINISTRATORS_TOP, ClassificationScale::ADMINISTRATORS_FROM_GROUPS], true) === true
		) {
			return [];
		}

		return [$key . ' must be "' . ClassificationScale::ADMINISTRATORS_TOP . '" or "' . ClassificationScale::ADMINISTRATORS_FROM_GROUPS . '"'];
	}//end administratorErrors()

	/**
	 * At least two distinct, non-empty string levels.
	 *
	 * @param mixed $levels The `levels` entry.
	 *
	 * @return array<int, string>
	 */
	private function levelErrors(mixed $levels): array {
		if (is_array($levels) === false || count($levels) < 2) {
			return ['levels must list at least two labels'];
		}

		$errors = [];
		$seen   = [];
		foreach ($levels as $level) {
			$errors[] = $this->levelError(level: $level, seen: $seen);
			if (self::isLabel(value: $level) === true) {
				$seen[$level] = true;
			}
		}

		return array_values(array_unique(array_filter($errors)));
	}//end levelErrors()

	/**
	 * The fault of one level given the labels before it, or null.
	 *
	 * @param mixed               $level The level as written.
	 * @param array<string, true> $seen  The labels already listed.
	 *
	 * @return string|null
	 */
	private function levelError(mixed $level, array $seen): ?string {
		if (self::isLabel(value: $level) === false) {
			return 'levels must be non-empty strings';
		}

		if (isset($seen[$level]) === true) {
			return 'levels names "' . $level . '" twice';
		}

		return null;
	}//end levelError()

	/**
	 * Whether a value is a non-blank string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isLabel(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isLabel()

	/**
	 * Whether an entry is an object naming a non-empty string under a key.
	 *
	 * @param mixed  $entry The entry as written.
	 * @param string $key   The key that must name something.
	 *
	 * @return bool
	 */
	private static function namesKey(mixed $entry, string $key): bool {
		return is_array($entry) === true && is_string($entry[$key] ?? null) === true && $entry[$key] !== '';
	}//end namesKey()

	/**
	 * What is wrong with a property name, or null when the schema declares it.
	 *
	 * @param mixed               $property   The property name as written.
	 * @param array<string,mixed> $properties The schema's properties.
	 *
	 * @return string|null The problem, without where it was written.
	 */
	private static function propertyProblem(mixed $property, array $properties): ?string {
		if (is_string($property) === false || $property === '') {
			return 'must name a property';
		}

		if (array_key_exists($property, $properties) === false) {
			return '"' . $property . '" is not a property of this schema';
		}

		return null;
	}//end propertyProblem()

	/**
	 * A problem as an error list, prefixed with where it was written; no problem is no error.
	 *
	 * @param string      $where   Where the value was written, for the message.
	 * @param string|null $problem The problem, or null.
	 *
	 * @return array<int, string>
	 */
	private static function located(string $where, ?string $problem): array {
		if ($problem === null) {
			return [];
		}

		return [$where . ' ' . $problem];
	}//end located()

	/**
	 * A declared `default`, when one is written.
	 *
	 * @param array<string,mixed> $block  The block.
	 * @param array<int, string>  $levels The declared levels.
	 *
	 * @return array<int, string>
	 */
	private function defaultErrors(array $block, array $levels): array {
		if (array_key_exists('default', $block) === false || $block['default'] === null) {
			return [];
		}

		return self::located(where: 'default', problem: self::levelProblem(value: $block['default'], levels: $levels));
	}//end defaultErrors()

	/**
	 * Each clearance a `{group, level}` naming a declared level.
	 *
	 * @param mixed              $clearances The `clearances` entry.
	 * @param array<int, string> $levels     The declared levels.
	 *
	 * @return array<int, string>
	 */
	private function clearanceErrors(mixed $clearances, array $levels): array {
		if (is_array($clearances) === false) {
			return ['clearances must be a list of {group, level}'];
		}

		return $this->entryListErrors(entries: $clearances, shape: ['list' => 'clearances', 'name' => 'group', 'level' => 'level', 'levels' => $levels]);
	}//end clearanceErrors()

	/**
	 * Each ceiling a `{scope, atOrAbove}` naming a declared level.
	 *
	 * @param mixed              $ceilings The `ceilings` entry.
	 * @param array<int, string> $levels   The declared levels.
	 *
	 * @return array<int, string>
	 */
	private function ceilingErrors(mixed $ceilings, array $levels): array {
		if (is_array($ceilings) === false) {
			return ['ceilings must be a list of {scope, atOrAbove}'];
		}

		return $this->entryListErrors(entries: $ceilings, shape: ['list' => 'ceilings', 'name' => 'scope', 'level' => 'atOrAbove', 'levels' => $levels]);
	}//end ceilingErrors()

	/**
	 * The faults of a list of entries that each name something and a declared level.
	 *
	 * @param array<array-key, mixed>                                                  $entries The entries as written.
	 * @param array{list: string, name: string, level: string, levels: array<int, string>} $shape   The list's name, the key
	 *        each entry names something under, the key of its level, and the declared levels.
	 *
	 * @return array<int, string>
	 */
	private function entryListErrors(array $entries, array $shape): array {
		$errors = [];
		foreach ($entries as $index => $entry) {
			$errors = array_merge(
				$errors,
				self::entryErrors(entry: $entry, shape: ['where' => $shape['list'] . '[' . $index . ']'] + $shape)
			);
		}

		return $errors;
	}//end entryListErrors()

	/**
	 * The faults of one entry of such a list: it names nothing, or its level is not declared.
	 *
	 * @param mixed                                                                                   $entry The entry as written.
	 * @param array{where: string, list: string, name: string, level: string, levels: array<int, string>} $shape Where the entry
	 *        sits (such as `ceilings[0]`) and the list's shape, as in entryListErrors().
	 *
	 * @return array<int, string>
	 */
	private static function entryErrors(mixed $entry, array $shape): array {
		if (self::namesKey(entry: $entry, key: $shape['name']) === false) {
			return [$shape['where'] . ' must name a ' . $shape['name']];
		}

		return self::located(
			where: $shape['where'] . '.' . $shape['level'],
			problem: self::levelProblem(value: ($entry[$shape['level']] ?? null), levels: $shape['levels'])
		);
	}//end entryErrors()

	/**
	 * A floor read from a declared property, directly or behind one declared reference.
	 *
	 * Behind a reference only the reference is checked here: the property sits
	 * on the referenced schema, which this save cannot see.
	 *
	 * @param mixed               $floor      The `floor` entry.
	 * @param array<string,mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 */
	private function floorErrors(mixed $floor, array $properties): array {
		if ($floor === null) {
			return [];
		}

		if (self::namesKey(entry: $floor, key: 'property') === false) {
			return ['floor must name a property'];
		}

		if (array_key_exists('sourceRelation', $floor) === true) {
			return self::located(where: 'floor.sourceRelation', problem: self::propertyProblem(property: $floor['sourceRelation'], properties: $properties));
		}

		return self::located(where: 'floor.property', problem: self::propertyProblem(property: $floor['property'], properties: $properties));
	}//end floorErrors()

	/**
	 * What is wrong with a value that must name one of the declared levels, or null when it does.
	 *
	 * @param mixed              $value  The value.
	 * @param array<int, string> $levels The declared levels.
	 *
	 * @return string|null The problem, without where it was written.
	 */
	private static function levelProblem(mixed $value, array $levels): ?string {
		if (is_string($value) === true && in_array($value, $levels, true) === true) {
			return null;
		}

		return 'must name a declared level';
	}//end levelProblem()
}//end class
