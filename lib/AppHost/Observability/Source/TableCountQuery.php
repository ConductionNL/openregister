<?php

/**
 * OpenRegister AppHost — Table Count Query
 *
 * Runs the COUNT (optionally GROUP BY, filtered by column operators) of a
 * `tableCount` metric over an allowlisted table through the QueryBuilder:
 * the query half of TableMetricSource. Column names are checked against
 * [a-zA-Z0-9_] before they reach the builder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Observability\Source;

use OCA\OpenRegister\AppHost\Observability\MetricDescriptor;
use OCA\OpenRegister\AppHost\Observability\ObservabilityValidationException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The counting queries of a tableCount metric. Built and used by
 * {@see TableMetricSource} only, after it checked the table name and that
 * the table exists.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.3
 */
final class TableCountQuery {
	/**
	 * The filter operators, each the name of the expression builder method it becomes.
	 *
	 * @var string[]
	 */
	private const COMPARISONS = ['eq', 'neq', 'lt', 'lte', 'gt', 'gte', 'like'];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Count the table, as one sample or one per group.
	 *
	 * @param MetricDescriptor $descriptor The metric descriptor.
	 * @param string[]         $groupBy    Columns to group by; none for one total.
	 *
	 * @return array<int, array{labels: array<string, string>, value: int}>
	 *
	 * @throws \OCP\DB\Exception On DB error.
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-declarative-metrics-execution
	 */
	public function samples(MetricDescriptor $descriptor, array $groupBy): array {
		$source = $descriptor->source;
		$count  = new TableCount(table: (string)($source['table'] ?? ''), filter: ($source['filter'] ?? []));
		if ($groupBy === []) {
			return [['labels' => [], 'value' => $this->countAll(count: $count)]];
		}

		$labels = new TableLabels(columns: $groupBy, map: ($source['labelMap'] ?? []), defaults: ($source['labelDefaults'] ?? []));
		return $this->groupedSamples(count: $count, labels: $labels);
	}//end samplesOf()

	/**
	 * One sample per group of the table.
	 *
	 * @param TableCount  $count  The allowlisted table and its column filters.
	 * @param TableLabels $labels The columns grouped by and how they become labels.
	 *
	 * @return array<int, array{labels: array<string, string>, value: int}>
	 *
	 * @throws \OCP\DB\Exception On DB error.
	 */
	private function groupedSamples(TableCount $count, TableLabels $labels): array {
		$samples = [];
		foreach ($this->countGrouped(count: $count, columns: $labels->columns) as $row) {
			$samples[] = [
				'labels' => $this->labelsOf(row: $row, labels: $labels),
				'value' => (int)($row['cnt'] ?? 0),
			];
		}

		return $samples;
	}//end groupedSamples()

	/**
	 * COUNT(*) of the table with optional filters.
	 *
	 * @param TableCount $count The allowlisted table and its column filters.
	 *
	 * @return int
	 *
	 * @throws \OCP\DB\Exception On DB error.
	 */
	private function countAll(TableCount $count): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))->from($count->table);
		$this->applyFilters(qb: $qb, filter: $count->filter);

		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}//end countAll()

	/**
	 * COUNT(*) GROUP BY the given columns, with optional filters.
	 *
	 * @param TableCount $count   The allowlisted table and its column filters.
	 * @param string[]   $columns Columns to group by.
	 *
	 * @return array<int, array<string, mixed>> The grouped rows, each with its `cnt`.
	 *
	 * @throws \OCP\DB\Exception On DB error.
	 */
	private function countGrouped(TableCount $count, array $columns): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'));

		foreach ($columns as $column) {
			$this->assertColumn(column: (string)$column);
			$qb->addSelect((string)$column)->addGroupBy((string)$column);
		}

		$qb->from($count->table);
		$this->applyFilters(qb: $qb, filter: $count->filter);

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}//end countGrouped()

	/**
	 * The sample labels of one grouped row.
	 *
	 * @param array<string, mixed> $row One grouped row.
	 * @param TableLabels $labels The columns grouped by, the column → label rename and the defaults for NULL/empty columns.
	 *
	 * @return array<string, string>
	 */
	private function labelsOf(array $row, TableLabels $labels): array {
		$out = [];
		foreach ($labels->columns as $column) {
			$column = (string)$column;
			$labelKey = $this->labelKey(column: $column, labels: $labels);
			$out[$labelKey] = $this->labelValue(raw: ($row[$column] ?? null), default: ($labels->defaults[$column] ?? ''));
		}

		return $out;
	}//end labelsOf()

	/**
	 * The label a grouped column becomes: its labelMap rename, or the column itself.
	 *
	 * @param string      $column The column grouped by.
	 * @param TableLabels $labels The columns grouped by and how they become labels.
	 *
	 * @return string
	 */
	private function labelKey(string $column, TableLabels $labels): string {
		if (isset($labels->map[$column]) === true) {
			return (string)$labels->map[$column];
		}

		return $column;
	}//end labelKey()

	/**
	 * The label value of a grouped column: its default when NULL or empty.
	 *
	 * @param mixed $raw     The column's value in the grouped row.
	 * @param mixed $default The labelDefaults entry for the column; '' when none.
	 *
	 * @return string
	 */
	private function labelValue(mixed $raw, mixed $default): string {
		if ($raw === null || $raw === '') {
			return (string)$default;
		}

		return (string)$raw;
	}//end labelValue()

	/**
	 * Apply column filters (eq/neq/lt/lte/gt/gte/like) to the query builder.
	 *
	 * @param IQueryBuilder $qb Query builder (by reference via object).
	 * @param array<string, mixed> $filter Column filters.
	 *
	 * @return void
	 */
	private function applyFilters(IQueryBuilder $qb, array $filter): void {
		foreach ($filter as $column => $ops) {
			$this->assertColumn(column: (string)$column);
			foreach ($ops as $operator => $value) {
				$param = $qb->createNamedParameter($value);
				if (in_array($operator, self::COMPARISONS, true) === true) {
					$qb->andWhere($qb->expr()->{$operator}((string)$column, $param));
				}
			}//end foreach
		}//end foreach
	}//end applyFilters()

	/**
	 * Refuse a table name outside [a-z0-9_].
	 *
	 * SECURITY BOUNDARY (re-enforced): only [a-z0-9_] table names reach the
	 * QueryBuilder. The descriptor validator already rejects others; this is
	 * defence in depth so the source can never be misused in isolation.
	 *
	 * @param string $table The descriptor's table.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When the table is not allowlisted.
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-declarative-metrics-execution
	 */
	public function assertTableAllowed(string $table): void {
		if (preg_match(MetricDescriptor::TABLE_REGEX, $table) !== 1) {
			$errorMessage = sprintf('tableCount table "%s" is not allowlisted.', $table);
			throw new ObservabilityValidationException(message: $errorMessage);
		}
	}//end assertTableAllowed()

	/**
	 * Assert a column name is a safe identifier before it touches the builder.
	 *
	 * @param string $column Column name.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When the column name is unsafe.
	 */
	private function assertColumn(string $column): void {
		if (preg_match('/^[a-zA-Z0-9_]+$/D', $column) !== 1) {
			$errorMessage = sprintf('Unsafe column identifier "%s".', $column);
			throw new ObservabilityValidationException(message: $errorMessage);
		}
	}//end assertColumn()
}//end class
