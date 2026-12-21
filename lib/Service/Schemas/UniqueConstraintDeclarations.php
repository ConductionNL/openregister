<?php

/**
 * UniqueConstraintDeclarations: normalises the uniqueness constraints a schema configuration declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Reads declared `uniqueConstraints` entries and the legacy `unique` key into normalised constraints.
 *
 * Split off UniqueConstraintEvaluator, which builds one in its constructor.
 * A malformed entry is dropped rather than guessed at, as it was there.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class UniqueConstraintDeclarations {

	/**
	 * The declared constraints that are well formed, in declaration order.
	 *
	 * @param mixed $declared The value of the `uniqueConstraints` key.
	 *
	 * @return array<int,array{name:string,properties:array<int,string>,action:string}> The constraints.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function constraintsOf(mixed $declared): array {
		if (is_array($declared) === false) {
			return [];
		}

		$constraints = [];
		foreach ($declared as $key => $entry) {
			$constraint = $this->constraintAt(key: $key, entry: $entry);
			if ($constraint !== null) {
				$constraints[] = $constraint;
			}
		}

		return $constraints;
	}//end constraintsOf()

	/**
	 * The pre-existing `unique` key read as an unnamed refusal: one constraint, or none.
	 *
	 * @param mixed $value The value of the legacy `unique` key.
	 *
	 * @return array<int,array{name:string,properties:array<int,string>,action:string}> The constraint, or nothing when none is declared.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function legacy(mixed $value): array {
		$properties = $this->propertyList(value: $value);
		if ($properties === []) {
			return [];
		}

		return [
			[
				'name' => implode('+', $properties),
				'properties' => $properties,
				'action' => UniqueConstraintEvaluatorInterface::ACTION_REFUSE,
			],
		];
	}//end legacy()

	/**
	 * One declared constraint entry, normalised, or null when it is malformed.
	 *
	 * A constraint naming no property, or an action that is neither refuse nor
	 * report, is dropped rather than guessed at.
	 *
	 * @param int|string $key   The declaration key, used as a name fallback.
	 * @param mixed      $entry The declared entry.
	 *
	 * @return array{name:string,properties:array<int,string>,action:string}|null The constraint, or null when malformed.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function constraintAt(int|string $key, mixed $entry): ?array {
		if ($this->isWellFormed(entry: $entry) === false) {
			return null;
		}

		return [
			'name' => $this->constraintName(entry: $entry, key: $key),
			'properties' => $this->propertyList(value: ($entry['properties'] ?? null)),
			'action' => $this->actionOf(entry: $entry),
		];
	}//end constraintAt()

	/**
	 * Whether a declared entry names at least one property and a known action.
	 *
	 * @param mixed $entry The declared entry.
	 *
	 * @return bool True when the entry can become a constraint.
	 */
	private function isWellFormed(mixed $entry): bool {
		return is_array($entry) === true
			&& $this->propertyList(value: ($entry['properties'] ?? null)) !== []
			&& in_array(
				$this->actionOf(entry: $entry),
				[UniqueConstraintEvaluatorInterface::ACTION_REFUSE, UniqueConstraintEvaluator::ACTION_REPORT],
				true
			) === true;
	}//end isWellFormed()

	/**
	 * The action an entry declares, lower-cased and trimmed; refuse when it declares none.
	 *
	 * @param array<string,mixed> $entry The declared entry.
	 *
	 * @return string The action, which may still be an unknown one.
	 */
	private function actionOf(array $entry): string {
		return strtolower(trim((string)($entry['action'] ?? UniqueConstraintEvaluatorInterface::ACTION_REFUSE)));
	}//end actionOf()

	/**
	 * The name a declared constraint carries: its own, else its key, else the
	 * property combination.
	 *
	 * @param array<string,mixed> $entry The declared entry.
	 * @param int|string          $key   The declaration key.
	 *
	 * @return string The resolved name.
	 */
	private function constraintName(array $entry, int|string $key): string {
		$name = trim((string)($entry['name'] ?? ''));
		if ($name !== '') {
			return $name;
		}

		if (is_string($key) === true) {
			return $key;
		}

		return implode('+', $this->propertyList(value: ($entry['properties'] ?? null)));
	}//end constraintName()

	/**
	 * Normalise a declared property list.
	 *
	 * @param mixed $value A property name, or a list of them.
	 *
	 * @return array<int,string> The property names.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function propertyList(mixed $value): array {
		if (is_string($value) === true) {
			$value = [$value];
		}

		if (is_array($value) === false) {
			return [];
		}

		$named = array_filter($value, static fn (mixed $entry): bool => is_string($entry) === true && trim($entry) !== '');
		return array_values(array_map('trim', $named));
	}//end propertyList()
}//end class
