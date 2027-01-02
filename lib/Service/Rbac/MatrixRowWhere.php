<?php

/**
 * A department matrix row's `where`: extra conditions in the scope vocabulary.
 *
 * Read in one place so the compiler and the validator cannot disagree about
 * which `where` is readable: the compiler drops a row it cannot read, and the
 * validator refuses the same row at save.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;

/**
 * Reads a matrix row's `where`.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class MatrixRowWhere implements MatrixRowKeys {

	/**
	 * A row's extra conditions, key-sorted, or null when the row must be dropped.
	 *
	 * 🔴 A `where` that cannot be read drops the row, never the condition: a
	 * row without its condition is wider than the one written. That covers a
	 * non-object `where`, a key that repeats the matrix field, a value that is
	 * not a scalar, a list of scalars or `{$in: [...]}`, and an empty list,
	 * which the SQL builder would drop the same way it drops an empty `$in`.
	 * A condition that binds a field other than `_organisation` to the
	 * caller's organisation makes the compiled rule read across organisations,
	 * so it also drops the row unless the row declares
	 * `"crossOrganisation": true` ({@see crossesWithoutIntent()}).
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param string               $field The matrix field.
	 *
	 * @return array<string, mixed>|null The conditions, or null to drop the row.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function conditionsOf(array $row, string $field): ?array {
		$where = ($row['where'] ?? []);
		if (is_array($where) === false || self::namesNoOtherField(where: $where, field: $field) === false) {
			return null;
		}

		return $this->readableConditions(row: $row);
	}//end conditionsOf()

	/**
	 * Whether every key of a `where` names a field, and none of them the matrix field.
	 *
	 * @param array<int|string, mixed> $where The row's `where`.
	 * @param string                   $field The matrix field.
	 *
	 * @return bool False when a key is blank or repeats the matrix field.
	 */
	private static function namesNoOtherField(array $where, string $field): bool {
		foreach (array_keys($where) as $key) {
			$key = trim((string)$key);
			if ($key === '' || $key === $field) {
				return false;
			}
		}

		return true;
	}//end namesNoOtherField()

	/**
	 * The row's `where` as conditions sorted by key, or null when a value cannot be read or crosses without intent.
	 *
	 * @param array<string, mixed> $row The row, its `where` absent or an object with readable keys.
	 *
	 * @return array<string, mixed>|null The conditions, or null to drop the row.
	 */
	private function readableConditions(array $row): ?array {
		if ($this->crossesUndeclared(row: $row) === true) {
			return null;
		}

		$conditions = [];
		foreach (($row['where'] ?? []) as $key => $value) {
			$condition = $this->condition(value: $value);
			if ($condition === null) {
				return null;
			}

			$conditions[trim((string)$key)] = $condition;
		}

		ksort($conditions);
		return $conditions;
	}//end readableConditions()

	/**
	 * Whether a row binds a where key to the caller's organisation without declaring that it crosses organisations.
	 *
	 * @param array<string, mixed> $row The matrix row.
	 *
	 * @return bool True when it crosses undeclared.
	 */
	private function crossesUndeclared(array $row): bool {
		if ($this->declaresCrossing(row: $row) === true) {
			return false;
		}

		foreach (($row['where'] ?? []) as $key => $value) {
			if ($this->bindsToOrganisation(key: trim((string)$key), value: $value) === true) {
				return true;
			}
		}

		return false;
	}//end crossesUndeclared()

	/**
	 * Findings for the conditions of a row that read across organisations
	 * without the row saying so ({@see declaresCrossing()}, {@see bindsToOrganisation()}).
	 *
	 * @param array<string, mixed> $row  The row.
	 * @param string               $name The row, as messages name it.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-matrix-row-may-add-conditions-and-an-end
	 */
	public function crossingFindings(array $row, string $name): array {
		$findings = [];
		foreach ((array)($row['where'] ?? []) as $key => $value) {
			if ($this->declaresCrossing(row: $row) === false && $this->bindsToOrganisation(key: (string)$key, value: $value) === true) {
				$findings[] = [
					'code' => 'matrix.where-crosses-organisations',
					'message' => $name . ': where binds "' . (string)$key . '" to the caller\'s organisation, which reads'
						. ' other organisations\' rows; set crossOrganisation: true on the row if that is meant.',
				];
			}
		}

		return $findings;
	}//end crossingFindings()

	/**
	 * Whether a row declares that it reads across organisations.
	 *
	 * A condition binding a field to the caller's organisation is refused on a
	 * row that does not ({@see bindsToOrganisation()}).
	 *
	 * @param array<string, mixed> $row The row, for its `crossOrganisation` flag.
	 *
	 * @return bool True only for a `crossOrganisation` flag that is literally true.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-matrix-row-may-add-conditions-and-an-end
	 */
	public function declaresCrossing(array $row): bool {
		return ($row[self::CROSS_ORGANISATION_KEY] ?? false) === true;
	}//end declaresCrossing()

	/**
	 * Whether a condition binds a field other than `_organisation` to the caller's organisation.
	 *
	 * @param string $key   The field the condition is on.
	 * @param mixed  $value The condition as written.
	 *
	 * @return bool True when the condition reads other organisations' rows.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-matrix-row-may-add-conditions-and-an-end
	 */
	public function bindsToOrganisation(string $key, mixed $value): bool {
		if ($key === '_organisation') {
			return false;
		}

		return is_string($value) === true && in_array($value, ConditionMatcherInterface::ORGANISATION_TOKENS, true) === true;
	}//end bindsToOrganisation()

	/**
	 * One `where` value in the scope vocabulary, or null when it cannot be read.
	 *
	 * A scalar stays a scalar; a list becomes `{$in: list}`; `{$in: list}` stays
	 * as written. Lists must be non-empty and hold scalars only.
	 *
	 * @param mixed $value The value as written.
	 *
	 * @return string|int|float|bool|array{'$in': array<int, string|int|float|bool>}|null The condition.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function condition(mixed $value): string|int|float|bool|array|null {
		if (is_scalar($value) === true) {
			return $value;
		}

		if (is_array($value) === false) {
			return null;
		}

		$list = $this->listOf(value: $value);
		if (self::isScalarList(list: $list) === false) {
			return null;
		}

		return ['$in' => $list];
	}//end condition()

	/**
	 * A where value as a list: a list as it is, an object through its `$in`.
	 *
	 * @param array<int|string, mixed> $value The where value.
	 *
	 * @return array<int|string, mixed>|null The list, or null when there is none.
	 */
	private function listOf(array $value): ?array {
		if (array_is_list($value) === true) {
			return $value;
		}

		return $this->listInsideIn(value: $value);
	}//end listOf()

	/**
	 * Whether a value is a non-empty list of scalars.
	 *
	 * @param array<int|string, mixed>|null $list The value.
	 *
	 * @return bool True for a non-empty list of scalars.
	 *
	 * @phpstan-assert-if-true list<scalar> $list
	 */
	private static function isScalarList(?array $list): bool {
		return $list !== null
			&& $list !== []
			&& array_is_list($list) === true
			&& count(array_filter($list, 'is_scalar')) === count($list);
	}//end isScalarList()

	/**
	 * The list inside `{$in: list}`, or null for any other object.
	 *
	 * @param array<string|int, mixed> $value The object as written.
	 *
	 * @return array<int|string, mixed>|null The list.
	 */
	private function listInsideIn(array $value): ?array {
		if (array_keys($value) !== ['$in'] || is_array($value['$in']) === false) {
			return null;
		}

		return $value['$in'];
	}//end listInsideIn()
}//end class
