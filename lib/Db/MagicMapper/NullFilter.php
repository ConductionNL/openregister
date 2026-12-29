<?php

/**
 * OpenRegister NullFilter.
 *
 * The list endpoint's spelling of "this field is empty" and "this field is
 * filled", read in one place for every query path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\OpenRegister\Support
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

/**
 * Reads `IS NULL`, `IS NOT NULL` and `{isnull: bool}` filter criteria.
 *
 * The list search, nested-path filters and the aggregation runner all read
 * emptiness through this class, so the endpoints that count a list and the
 * one that lists it cannot disagree about what "empty" means.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
final class NullFilter {

	/**
	 * The scalar filter value that asks for an empty field (`assignee=IS NULL`).
	 */
	public const IS_NULL = 'IS NULL';

	/**
	 * The scalar filter value that asks for a filled field (`assignee=IS NOT NULL`).
	 */
	public const IS_NOT_NULL = 'IS NOT NULL';

	/**
	 * The operator that asks the same with a boolean (`assignee[isnull]=true`).
	 */
	public const ISNULL_OPERATOR = 'isnull';

	/**
	 * The modifier that also admits an empty field (`flag[ne]=true&flag[orNull]=true`).
	 */
	public const OR_NULL_MODIFIER = 'orNull';

	/**
	 * The operator that matches one of its values, or no value at all: null,
	 * missing, an empty string or an empty array.
	 */
	public const IN_OR_EMPTY = 'inOrEmpty';

	/**
	 * Whether an `isnull` operator value asks for IS NULL rather than IS NOT NULL.
	 *
	 * A query string only delivers strings, so a strict `=== true` can never
	 * match and raw truthiness would read "false" as true.
	 * `FILTER_VALIDATE_BOOLEAN` reads true/"true"/"1"/"on"/"yes" as true and
	 * everything else, "false"/"0"/"" included, as false.
	 *
	 * @param mixed $value The raw operator value.
	 *
	 * @return bool True when the caller asked for IS NULL.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public static function isNullOperatorAsksForNull(mixed $value): bool {
		return filter_var($value, FILTER_VALIDATE_BOOLEAN) === true;
	}//end isNullOperatorAsksForNull()

	/**
	 * What a filter criterion says about emptiness, in the list endpoint's syntax.
	 *
	 * `IS NULL` and `{isnull: true}` ask for an empty field, `IS NOT NULL` and
	 * `{isnull: false}` for a filled one. Any other criterion says nothing about
	 * emptiness. An operator bag that carries `isnull` beside other operators
	 * is not read here; its other operators still apply.
	 *
	 * @param mixed $criterion A filter value: a scalar or an operator bag.
	 *
	 * @return bool|null True for "must be empty", false for "must be filled", null otherwise.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public static function nullCheck(mixed $criterion): bool|null {
		if ($criterion === self::IS_NULL) {
			return true;
		}

		if ($criterion === self::IS_NOT_NULL) {
			return false;
		}

		if (is_array($criterion) === true
			&& array_keys($criterion) === [self::ISNULL_OPERATOR]
		) {
			return self::isNullOperatorAsksForNull(value: $criterion[self::ISNULL_OPERATOR]);
		}

		return null;
	}//end nullCheck()

	/**
	 * Take the `orNull` modifier off an operator bag.
	 *
	 * Every comparison SQL offers (`=`, `<>`, `IN`, `NOT IN`, `<`, ...) is
	 * unknown for a NULL column, so a row whose field was never written drops
	 * out of `{ne: true}` as well as `{eq: false}`. `orNull: true` asks for
	 * those rows back: the bag's own operators still AND together, and the
	 * result is OR-ed with `IS NULL`. The value is read like `isnull`'s.
	 *
	 * @param mixed $criterion A filter value: a scalar or an operator bag.
	 *
	 * @return array{0: mixed, 1: bool} The criterion without the modifier, and whether NULL is admitted.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function splitOrNull(mixed $criterion): array {
		if (is_array($criterion) === false || array_key_exists(self::OR_NULL_MODIFIER, $criterion) === false) {
			return [$criterion, false];
		}

		$orNull = self::isNullOperatorAsksForNull(value: $criterion[self::OR_NULL_MODIFIER]);
		unset($criterion[self::OR_NULL_MODIFIER]);

		return [$criterion, $orNull];
	}//end splitOrNull()

	/**
	 * Build one field's conditions, honouring an `orNull` modifier in its criterion.
	 *
	 * `$build` receives the criterion without the modifier and returns the
	 * field's conditions. A bag that held nothing but `orNull` adds no condition.
	 *
	 * An `inOrEmpty` operator is read here too, so every path that reads `orNull`
	 * reads it: its values go through the path's own `in` builder, ORed with
	 * "no value". It ANDs with the bag's other operators, like any operator.
	 *
	 * @param mixed    $criterion A filter value: a scalar or an operator bag.
	 * @param string   $column    The column reference the conditions test.
	 * @param callable $build     fn(mixed $criterion): list<string|\Stringable>.
	 * @param \Closure|null $postgres fn(): bool, whether the column is on PostgreSQL; asked only for `inOrEmpty`.
	 *
	 * @return list<string|\Stringable> The conditions to AND into the query.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-list-filter-can-match-a-value-or-no-value-in-one-query
	 */
	public static function conditionsFor(mixed $criterion, string $column, callable $build, ?\Closure $postgres = null): array {
		[$criterion, $inOrEmpty] = self::splitInOrEmpty(criterion: $criterion);
		[$criterion, $orNull]    = self::splitOrNull(criterion: $criterion);
		$own = ['criterion' => $criterion, 'column' => $column, 'orNull' => $orNull, 'buildEmpty' => ($inOrEmpty === null && $orNull === false)];
		$conditions = self::ownConditions(own: $own, build: $build);
		if ($inOrEmpty === null) {
			return $conditions;
		}

		$conditions[] = self::valueOrEmpty(
			matches: self::listMatches(values: $inOrEmpty, build: $build),
			empty: self::emptyTest(column: $column, postgres: ($postgres !== null && $postgres() === true))
		);

		return $conditions;
	}//end conditionsFor()

	/**
	 * The conditions that match one of the listed values, none for an empty list.
	 *
	 * A plain list is the form every path reads as "one of these": IN on a
	 * scalar column, any-of containment on an array column.
	 *
	 * @param list<mixed> $values The `inOrEmpty` values.
	 * @param callable    $build  fn(mixed $criterion): list<string|\Stringable>.
	 *
	 * @return list<string|\Stringable> The conditions.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-list-filter-can-match-a-value-or-no-value-in-one-query
	 */
	private static function listMatches(array $values, callable $build): array {
		if ($values === []) {
			return [];
		}

		return $build($values);
	}//end listMatches()

	/**
	 * The conditions of the criterion's own operators, admitting NULL when `orNull` was asked.
	 *
	 * An empty criterion builds nothing, except when it is the whole filter and
	 * nothing was asked for: then the path's builder answers for it, as before.
	 *
	 * @param array{criterion: mixed, column: string, orNull: bool, buildEmpty: bool} $own The criterion without its modifiers and what to do with it.
	 * @param callable $build fn(mixed $criterion): list<string|\Stringable>.
	 *
	 * @return list<string|\Stringable> The conditions.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function ownConditions(array $own, callable $build): array {
		if ($own['criterion'] === [] && $own['buildEmpty'] === false) {
			return [];
		}

		$conditions = $build($own['criterion']);
		if ($own['orNull'] === true) {
			$conditions = self::admitNull(conditions: $conditions, column: $own['column']);
		}

		return $conditions;
	}//end ownConditions()

	/**
	 * Take an `inOrEmpty` operator out of a criterion.
	 *
	 * @param mixed $criterion A filter value.
	 *
	 * @return array{0: mixed, 1: list<mixed>|null} The criterion without it, and its values (null when absent).
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-list-filter-can-match-a-value-or-no-value-in-one-query
	 */
	public static function splitInOrEmpty(mixed $criterion): array {
		if (is_array($criterion) === false || array_key_exists(self::IN_OR_EMPTY, $criterion) === false) {
			return [$criterion, null];
		}

		$values = $criterion[self::IN_OR_EMPTY];
		unset($criterion[self::IN_OR_EMPTY]);
		if (is_array($values) === false) {
			$values = [$values];
		}

		return [$criterion, array_values(array_filter($values, static fn (mixed $v): bool => $v !== null && $v !== ''))];
	}//end splitInOrEmpty()

	/**
	 * The test for "no value": null (which a missing property is in a magic table),
	 * an empty string, or an empty array.
	 *
	 * The test casts the column to text, so it holds for a text and a JSON column
	 * alike on both platforms.
	 *
	 * @param string $column   The column reference.
	 * @param bool   $postgres Whether the column is on PostgreSQL.
	 *
	 * @return string The predicate.
	 */
	private static function emptyTest(string $column, bool $postgres): string {
		$text = "CAST({$column} AS CHAR)";
		if ($postgres === true) {
			$text = "CAST({$column} AS TEXT)";
		}

		return "{$column} IS NULL OR {$text} IN ('', '[]')";
	}//end emptyTest()

	/**
	 * One parenthesised group: one of the values (through the path's own builder), or no value.
	 *
	 * An empty value list leaves only the "no value" half: the literal meaning.
	 *
	 * @param list<string|\Stringable> $matches The path's conditions for the listed values (none for an empty list).
	 * @param string                   $empty   The "no value" predicate.
	 *
	 * @return string The group.
	 */
	private static function valueOrEmpty(array $matches, string $empty): string {
		if ($matches === []) {
			return '(' . $empty . ')';
		}

		return '(' . self::andGroup(conditions: $matches) . ' OR ' . $empty . ')';
	}//end valueOrEmpty()

	/**
	 * Join one field's conditions into `(a AND b) OR column IS NULL`.
	 *
	 * Called only when the caller asked for NULL rows too. Without any
	 * condition to widen, the list is returned as it came: no condition at
	 * all already admits NULL.
	 *
	 * @param list<T> $conditions The field's conditions, each a SQL predicate.
	 * @param string  $column     The column reference the conditions test.
	 *
	 * @return list<T|string> The conditions to AND into the query.
	 *
	 * @template T of string|\Stringable
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function admitNull(array $conditions, string $column): array {
		if ($conditions === []) {
			return $conditions;
		}

		return ['(' . self::andGroup(conditions: $conditions) . " OR {$column} IS NULL)"];
	}//end admitNull()

	/**
	 * AND a non-empty list of conditions into one parenthesised group.
	 *
	 * A single condition keeps its one pair of parentheses; two or more are
	 * wrapped once more so the OR beside them binds to the whole group.
	 *
	 * @param non-empty-list<string|\Stringable> $conditions The conditions.
	 *
	 * @return string The grouped predicate.
	 */
	private static function andGroup(array $conditions): string {
		$group = implode(' AND ', array_map(static fn (string|\Stringable $condition): string => '(' . (string) $condition . ')', $conditions));
		if (count($conditions) > 1) {
			$group = '(' . $group . ')';
		}

		return $group;
	}//end andGroup()
}//end class
