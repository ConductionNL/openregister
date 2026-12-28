<?php

/**
 * PlanFilterCompiler: compiles the condition of a plan Filter to a WHERE clause.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;

/**
 * Compiles a Filter's flat condition, keyed by `alias.column`, to a WHERE clause with
 * positional bindings. Every value is bound, never written into the SQL.
 *
 * The first subset: a scalar is equality, null is IS NULL, a list is IN, and an object of
 * operators (`eq`, `ne`, `gt`, `gte`, `lt`, `lte`) compares. Anything else is refused with
 * InvalidPlan until it is compiled here.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanFilterCompiler {

	/**
	 * The SQL of each comparison operator.
	 */
	private const OPERATORS = ['eq' => '=', 'ne' => '<>', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='];

	/**
	 * An alias or a column name that can be written into SQL without escaping.
	 */
	private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Constructor.
	 *
	 * @param ScanTable $dialect Quotes identifiers for the database platform.
	 */
	public function __construct(
		private readonly ScanTable $dialect,
	) {
	}//end __construct()

	/**
	 * The WHERE clause of a Filter, or an empty clause without one.
	 *
	 * @param Filter|null $filter The filter.
	 *
	 * @return ScanPredicate The clause with its leading space, and its bindings.
	 *
	 * @throws InvalidPlan When a key or a value is outside the compiled subset.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function where(?Filter $filter): ScanPredicate {
		if ($filter === null || $filter->condition === []) {
			return new ScanPredicate(sql: '');
		}

		$predicates = [];
		foreach ($filter->condition as $key => $value) {
			$predicates[] = $this->predicate(column: $this->column(key: (string)$key), value: $value);
		}

		$sql = ' WHERE '.implode(' AND ', array_map(static fn (ScanPredicate $predicate): string => $predicate->sql, $predicates));
		$bindings = array_merge([], ...array_map(static fn (ScanPredicate $predicate): array => $predicate->bindings, $predicates));
		return new ScanPredicate(sql: $sql, bindings: $bindings);
	}//end where()

	/**
	 * The quoted column a condition key names.
	 *
	 * @param string $key The key, `alias.column`.
	 *
	 * @return string The quoted column.
	 *
	 * @throws InvalidPlan When the key is not two plain identifiers joined by a dot.
	 */
	private function column(string $key): string {
		$parts = explode('.', $key);
		if (count($parts) !== 2 || preg_match(self::IDENTIFIER, $parts[0]) !== 1 || preg_match(self::IDENTIFIER, $parts[1]) !== 1) {
			throw new InvalidPlan(message: 'A filter key must be alias.column with plain identifiers: '.$key);
		}

		return $this->dialect->quoted(column: $parts[0]).'.'.$this->dialect->quoted(column: $parts[1]);
	}//end column()

	/**
	 * The predicate for one column and its condition value.
	 *
	 * @param string $column The quoted column.
	 * @param mixed  $value  The condition value.
	 *
	 * @return ScanPredicate The predicate.
	 *
	 * @throws InvalidPlan When the value is outside the compiled subset.
	 */
	private function predicate(string $column, mixed $value): ScanPredicate {
		if ($value === null) {
			return new ScanPredicate(sql: $column.' IS NULL');
		}

		if (self::isList(value: $value) === true) {
			return new ScanPredicate(sql: $column.' IN ('.implode(', ', array_fill(0, count($value), '?')).')', bindings: self::bound(values: $value));
		}

		if (is_array($value) === true && $value !== []) {
			return $this->comparisons(column: $column, operators: $value);
		}

		return new ScanPredicate(sql: $column.' = ?', bindings: self::bound(values: [$value]));
	}//end predicate()

	/**
	 * Whether a condition value is a non-empty list.
	 *
	 * @param mixed $value The condition value.
	 *
	 * @return bool True for a non-empty list.
	 */
	private static function isList(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === true;
	}//end isList()

	/**
	 * The comparisons of an operator object, joined by AND.
	 *
	 * @param string               $column    The quoted column.
	 * @param array<string, mixed> $operators The operators and their operands.
	 *
	 * @return ScanPredicate The predicate.
	 *
	 * @throws InvalidPlan When an operator is not compiled yet.
	 */
	private function comparisons(string $column, array $operators): ScanPredicate {
		$sql = [];
		foreach (array_keys($operators) as $operator) {
			if (array_key_exists((string)$operator, self::OPERATORS) === false) {
				throw new InvalidPlan(message: 'The plan composer does not compile the filter operator '.$operator.' yet');
			}

			$sql[] = $column.' '.self::OPERATORS[$operator].' ?';
		}

		return new ScanPredicate(sql: '('.implode(' AND ', $sql).')', bindings: self::bound(values: array_values($operators)));
	}//end comparisons()

	/**
	 * Scalar values as bindings.
	 *
	 * @param array<int, mixed> $values The values.
	 *
	 * @return array<int, string> The bindings.
	 *
	 * @throws InvalidPlan When a value is not a scalar.
	 */
	private static function bound(array $values): array {
		foreach ($values as $value) {
			if (is_scalar($value) === false) {
				throw new InvalidPlan(message: 'A filter value must be a scalar');
			}
		}

		return array_map(static fn (mixed $value): string => (string)$value, $values);
	}//end bound()
}//end class
