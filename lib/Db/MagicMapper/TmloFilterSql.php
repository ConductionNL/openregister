<?php

/**
 * TmloFilterSql
 *
 * The raw-SQL conditions of the `tmlo.` query filters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Builds the WHERE conditions for TMLO metadata JSON field filters on one connection.
 *
 * Supports dot-notation filters like:
 * - tmlo.archiefstatus=semi_statisch (exact match on JSON sub-field)
 * - tmlo.archiefnominatie=vernietigen (exact match)
 * - tmlo.archiefactiedatum[from]=2025-01-01 (range filter)
 * - tmlo.archiefactiedatum[to]=2025-12-31 (range filter)
 * - tmlo.vernietigingsCategorie=cat1 (exact match)
 *
 * Reads the sub-field with PostgreSQL's ->> operator, JSON_EXTRACT on MySQL and MariaDB.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class TmloFilterSql {

	/**
	 * The SQL comparison of each archiefactiedatum range bound among the `tmlo.` filters.
	 */
	private const ARCHIEFACTIE_RANGE = ['archiefactiedatum[from]' => '>=', 'archiefactiedatum[to]' => '<='];

	/**
	 * Constructor.
	 *
	 * @param object $connection The database connection, for quoting.
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		private readonly object $connection,
		private readonly bool $isPostgres,
	) {
	}//end __construct()

	/**
	 * The conditions of a query's `tmlo.` filters: exact matches in query order, then the range.
	 *
	 * @param array $query The full query array.
	 *
	 * @return string[] Array of SQL conditions
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function conditions(array $query): array {
		$conditions = [];
		$range      = [];
		foreach (self::subFilters(query: $query) as [$subField, $value]) {
			// Handle date range filters for archiefactiedatum.
			if (isset(self::ARCHIEFACTIE_RANGE[$subField]) === true) {
				$range[self::ARCHIEFACTIE_RANGE[$subField]] = $value;
				continue;
			}

			$conditions[] = $this->exactCondition(subField: (string) $subField, value: $value);
		}

		return array_merge($conditions, $this->rangeConditions(range: $range));
	}//end conditions()

	/**
	 * The exact match condition on a TMLO JSON sub-field.
	 *
	 * @param string $subField The TMLO sub-field.
	 * @param mixed  $value    The value to match.
	 *
	 * @return string The condition.
	 */
	private function exactCondition(string $subField, mixed $value): string {
		$quotedValue = $this->connection->quote((string)$value);

		return $this->subFieldSql(subField: $subField) . " = {$quotedValue}";
	}//end exactCondition()

	/**
	 * The `tmlo.` filters of a query, as sub-field and value pairs in query order
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return list<array{0: string, 1: mixed}> The sub-field (the key without `tmlo.`) and its value
	 */
	private static function subFilters(array $query): array {
		$subFilters = [];
		foreach ($query as $key => $value) {
			if (str_starts_with($key, 'tmlo.') === true) {
				$subFilters[] = [substr($key, 5), $value];
			}
		}

		return $subFilters;
	}//end subFilters()

	/**
	 * The archiefactiedatum range conditions, lower bound first
	 *
	 * @param array<string, mixed> $range The bound per SQL comparison operator.
	 *
	 * @return string[] The conditions
	 */
	private function rangeConditions(array $range): array {
		$conditions = [];
		$column     = $this->subFieldSql(subField: 'archiefactiedatum');
		foreach (['>=', '<='] as $sqlOperator) {
			if (($range[$sqlOperator] ?? null) !== null) {
				$conditions[] = "{$column} {$sqlOperator} " . $this->connection->quote($range[$sqlOperator]);
			}
		}

		return $conditions;
	}//end rangeConditions()

	/**
	 * One `_tmlo` sub-field as SQL text: PostgreSQL's ->> operator, JSON_EXTRACT on MySQL and MariaDB.
	 *
	 * @param string $subField The sub-field name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function subFieldSql(string $subField): string {
		if ($this->isPostgres === true) {
			return '_tmlo::jsonb ->> ' . $this->connection->quote($subField);
		}

		$path = '$."' . str_replace(['\\', '"'], ['\\\\', '\\"'], $subField) . '"';
		return 'JSON_UNQUOTE(JSON_EXTRACT(_tmlo, ' . $this->connection->quote($path) . '))';
	}//end subFieldSql()
}//end class
