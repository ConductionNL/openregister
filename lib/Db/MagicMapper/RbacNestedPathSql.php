<?php

/**
 * RbacNestedPathSql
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Rbac\NestedMatchPath;
use OCA\OpenRegister\Service\Rbac\RuleColumns;

/**
 * Compiles a condition on a nested `match` key (`permissions.viewers`) into SQL.
 *
 * The value is extracted from the property's JSON column: as text for the
 * string comparisons and `$exists`, as JSON for `$contains`. A malformed key,
 * an unsupported condition or a dynamic value that resolves to nothing or to
 * a non-string compiles to the impossible predicate (openregister#1472).
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class RbacNestedPathSql {

	/**
	 * Constructor.
	 *
	 * @param ConditionMatcher $matcher The matcher that resolves dynamic values.
	 * @param RbacSqlDialect   $dialect The dialect values and columns are quoted in.
	 */
	public function __construct(
		private readonly ConditionMatcher $matcher,
		private readonly RbacSqlDialect $dialect,
	) {
	}//end __construct()

	/**
	 * The predicate one nested condition puts on a row.
	 *
	 * @param string $columnPrefix A table alias with its dot, or ''.
	 * @param string $key          The nested `match` key.
	 * @param mixed  $value        The condition as written in the rule.
	 *
	 * @return string The predicate.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function condition(string $columnPrefix, string $key, mixed $value): string {
		$path = self::supportedPath(key: $key, value: $value);
		if ($path === null) {
			return RbacMatchSql::IMPOSSIBLE;
		}

		$column = $columnPrefix . $this->dialect->quotedColumn(columnName: (new RuleColumns())->columnOf(key: $path->root));
		if ($value === null) {
			return 'NOT '.$this->present(path: $path, column: $column);
		}

		if (is_string($value) === true) {
			return $this->equality(path: $path, column: $column, operator: '$eq', operand: $value);
		}

		$terms = [];
		foreach ($value as $operator => $operand) {
			$terms[] = $this->operator(path: $path, column: $column, operator: (string)$operator, operand: $operand);
		}

		return (string)RbacMatchSql::joined(terms: $terms, glue: ' AND ');
	}//end condition()

	/**
	 * One supported operator, mirroring {@see \OCA\OpenRegister\Service\OperatorEvaluator} on find.
	 *
	 * Every term is two-valued (never SQL NULL), so a denial's `NOT (...)` cannot
	 * turn an unknown into a pass.
	 *
	 * @param NestedMatchPath $path     The path.
	 * @param string          $column   The qualified, quoted column.
	 * @param string          $operator The operator.
	 * @param mixed           $operand  Its operand as written.
	 *
	 * @return string The predicate.
	 */
	private function operator(NestedMatchPath $path, string $column, string $operator, mixed $operand): string {
		return match ($operator) {
			'$eq', '$ne' => $this->equality(path: $path, column: $column, operator: $operator, operand: $operand),
			'$in', '$nin' => $this->listMembership(path: $path, column: $column, operator: $operator, operand: $operand),
			'$contains' => $this->contains(path: $path, column: $column, operand: $operand),
			'$exists' => $this->exists(path: $path, column: $column, operand: $operand),
			default => RbacMatchSql::IMPOSSIBLE,
		};
	}//end operator()

	/**
	 * `$eq` or `$ne` against a string that may be a dynamic variable.
	 *
	 * `$eq` holds for the same string only; `$ne` for any present value but that string.
	 *
	 * @param NestedMatchPath $path     The path.
	 * @param string          $column   The qualified, quoted column.
	 * @param string          $operator `$eq` or `$ne`.
	 * @param mixed           $operand  The operand as written.
	 *
	 * @return string The predicate.
	 */
	private function equality(NestedMatchPath $path, string $column, string $operator, mixed $operand): string {
		$resolved = $this->matcher->resolveDynamicValue(value: $operand);
		if (is_string($resolved) === false) {
			return RbacMatchSql::IMPOSSIBLE;
		}

		$string = $this->string(path: $path, column: $column);
		$quoted = $this->dialect->quote(value: $resolved);
		if ($operator === '$ne') {
			return '('.$this->present(path: $path, column: $column)." AND COALESCE({$string} != {$quoted}, TRUE))";
		}

		return "COALESCE({$string} = {$quoted}, FALSE)";
	}//end equality()

	/**
	 * `$in` or `$nin` over a list of strings.
	 *
	 * @param NestedMatchPath $path     The path.
	 * @param string          $column   The qualified, quoted column.
	 * @param string          $operator `$in` or `$nin`.
	 * @param mixed           $operand  The list.
	 *
	 * @return string The predicate.
	 */
	private function listMembership(NestedMatchPath $path, string $column, string $operator, mixed $operand): string {
		$present = $this->present(path: $path, column: $column);
		if ($operand === [] && $operator === '$in') {
			return RbacMatchSql::IMPOSSIBLE;
		}

		if ($operand === []) {
			return $present;
		}

		$string = $this->string(path: $path, column: $column);
		$list = '('.implode(', ', array_map(fn ($val): string => $this->dialect->quote(value: (string)$val), (array)$operand)).')';
		if ($operator === '$nin') {
			return "({$present} AND COALESCE({$string} NOT IN {$list}, TRUE))";
		}

		return "COALESCE({$string} IN {$list}, FALSE)";
	}//end listMembership()

	/**
	 * `$contains`: the value at the path is an array holding the resolved value, or any of a resolved list.
	 *
	 * @param NestedMatchPath $path    The path.
	 * @param string          $column  The qualified, quoted column.
	 * @param mixed           $operand The operand as written.
	 *
	 * @return string The predicate.
	 */
	private function contains(NestedMatchPath $path, string $column, mixed $operand): string {
		$candidates = $this->containsCandidates(operand: $operand);
		if ($candidates === null) {
			return RbacMatchSql::IMPOSSIBLE;
		}

		$json = $this->json(path: $path, column: $column);
		if ($this->dialect->isPostgres() === true) {
			$parts = array_map(fn (string $val): string => "{$json} @> to_jsonb(".$this->dialect->quote(value: $val).'::text)', $candidates);
			return "COALESCE(jsonb_typeof({$json}) = 'array' AND ".RbacMatchSql::joined(terms: $parts, glue: ' OR ').', FALSE)';
		}

		$parts = array_map(fn (string $val): string => "JSON_CONTAINS({$json}, JSON_QUOTE(".$this->dialect->quote(value: $val).'))', $candidates);
		return "COALESCE(JSON_TYPE({$json}) = 'ARRAY' AND ".RbacMatchSql::joined(terms: $parts, glue: ' OR ').', FALSE)';
	}//end contains()

	/**
	 * The strings a `$contains` operand resolves to.
	 *
	 * @param mixed $operand The operand as written.
	 *
	 * @return list<string>|null The candidates, or null when it resolves to nothing usable.
	 */
	private function containsCandidates(mixed $operand): ?array {
		$resolved = $this->matcher->resolveDynamicValue(value: $operand);
		if ($resolved === null) {
			return null;
		}

		$candidates = self::withoutNulls(resolved: $resolved);
		if ($candidates === [] || array_filter($candidates, 'is_string') !== $candidates) {
			return null;
		}

		return $candidates;
	}//end containsCandidates()

	/**
	 * A resolved value as a list without nulls: a list stays a list, a scalar becomes one.
	 *
	 * @param mixed $resolved The resolved value, not null.
	 *
	 * @return list<mixed> The values.
	 */
	private static function withoutNulls(mixed $resolved): array {
		if (is_array($resolved) === false) {
			return [$resolved];
		}

		return array_values(array_filter($resolved, static fn ($val): bool => $val !== null));
	}//end withoutNulls()

	/**
	 * The parsed path of a nested condition this can express.
	 *
	 * @param string $key   The nested `match` key.
	 * @param mixed  $value The condition as written in the rule.
	 *
	 * @return NestedMatchPath|null The path, or null when the key or the value is not supported.
	 */
	private static function supportedPath(string $key, mixed $value): ?NestedMatchPath {
		$path = NestedMatchPath::parse(key: $key);
		if ($path === null || NestedMatchPath::supports(value: $value) === false) {
			return null;
		}

		return $path;
	}//end supportedPath()

	/**
	 * `$exists`: the path holds a value other than JSON null, or (false) it does not.
	 *
	 * @param NestedMatchPath $path    The path.
	 * @param string          $column  The qualified, quoted column.
	 * @param mixed           $operand True for "is set".
	 *
	 * @return string The predicate.
	 */
	private function exists(NestedMatchPath $path, string $column, mixed $operand): string {
		if ($operand === true) {
			return $this->present(path: $path, column: $column);
		}

		return 'NOT '.$this->present(path: $path, column: $column);
	}//end exists()

	/**
	 * Whether the path holds a value other than JSON null; never SQL NULL.
	 *
	 * @param NestedMatchPath $path   The path.
	 * @param string          $column The qualified, quoted column.
	 *
	 * @return string The predicate.
	 */
	private function present(NestedMatchPath $path, string $column): string {
		return 'COALESCE('.$this->type(path: $path, column: $column)." <> 'null', FALSE)";
	}//end present()

	/**
	 * The value at the path as text when it is a JSON string; SQL NULL otherwise.
	 *
	 * @param NestedMatchPath $path   The path.
	 * @param string          $column The qualified, quoted column.
	 *
	 * @return string The expression.
	 */
	private function string(NestedMatchPath $path, string $column): string {
		$json = $this->json(path: $path, column: $column);
		$text = "JSON_UNQUOTE({$json})";
		if ($this->dialect->isPostgres() === true) {
			$text = "(({$column})::jsonb #>> '{".implode(',', $path->segments)."}')";
		}

		return 'CASE WHEN '.$this->type(path: $path, column: $column)." = 'string' THEN {$text} END";
	}//end string()

	/**
	 * The JSON type at the path, lowercase; SQL NULL when the path is missing.
	 *
	 * @param NestedMatchPath $path   The path.
	 * @param string          $column The qualified, quoted column.
	 *
	 * @return string The expression.
	 */
	private function type(NestedMatchPath $path, string $column): string {
		$json = $this->json(path: $path, column: $column);
		if ($this->dialect->isPostgres() === true) {
			return "jsonb_typeof({$json})";
		}

		return "LOWER(JSON_TYPE({$json}))";
	}//end type()

	/**
	 * The value at the path as JSON.
	 *
	 * @param NestedMatchPath $path   The path.
	 * @param string          $column The qualified, quoted column.
	 *
	 * @return string The expression.
	 */
	private function json(NestedMatchPath $path, string $column): string {
		if ($this->dialect->isPostgres() === true) {
			return "(({$column})::jsonb #> '{".implode(',', $path->segments)."}')";
		}

		return "JSON_EXTRACT({$column}, '$".$this->mysqlPath(path: $path)."')";
	}//end json()

	/**
	 * The segments as a MySQL JSON path after `$`, each key quoted.
	 *
	 * @param NestedMatchPath $path The path.
	 *
	 * @return string The path.
	 */
	private function mysqlPath(NestedMatchPath $path): string {
		return implode('', array_map(static fn (string $segment): string => '."' . $segment . '"', $path->segments));
	}//end mysqlPath()
}//end class
