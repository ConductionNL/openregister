<?php

/**
 * OpenRegister ReportRelationGroups
 *
 * Counts a grouped section per value of a related object's field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A grouped section whose `groupBy` is a relation path, counted over the rows.
 *
 * The related objects are read once per section (ReportRelationPaths). An
 * object without a readable related value counts under `unknown`.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationAggregates holds the pure row helpers, without state.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportRelationGroups {

	/**
	 * The group an object without a readable related value counts under.
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader     $reader Reads the section's objects with the caller's rights.
	 * @param ReportRelationPaths $paths  Fills the relation path on those objects.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ReportRelationPaths $paths,
	) {
	}//end __construct()

	/**
	 * Whether a section's `groupBy` is a relation path this class counts.
	 *
	 * A dotted field counts as a relation path only when its first segment is a relation
	 * property of the source schema, one with a `$ref`; a nested object property such as
	 * `address.city` is grouped by the aggregation runner.
	 *
	 * @param string $groupBy The field the section groups by.
	 * @param Schema $schema  The section's source schema.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function groupsBy(string $groupBy, Schema $schema): bool {
		$parts = ReportRelationPaths::split(field: $groupBy);
		if ($parts === null) {
			return false;
		}

		$definition = ($schema->getProperties()[$parts['relation']] ?? null);
		$ref = null;
		if (is_array($definition) === true) {
			$ref = ($definition['$ref'] ?? null);
		}

		return is_string($ref) === true && trim($ref) !== '';
	}//end groupsBy()

	/**
	 * Whether a section's `groupBy` is a relation path of the section's own source schema.
	 *
	 * @param ReportSectionSource $source  Where the section counts.
	 * @param string              $groupBy The field the section groups by.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function readsPath(ReportSectionSource $source, string $groupBy): bool {
		if (ReportRelationPaths::split(field: $groupBy) === null) {
			return false;
		}

		[, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);

		return self::groupsBy(groupBy: $groupBy, schema: $schema);
	}//end readsPath()

	/**
	 * The metric per value of the section's relation path, as `[{key, value}]`, keys sorted, `unknown` last.
	 *
	 * A count counts the objects; `sum`, `avg`, `min` and `max` read a plain field of the source objects. A group
	 * without a single numeric value of that field has the value `null` for `avg`, `min` and `max`, and `0` for `sum`.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter}`: the section, whose `groupBy` is a relation path,
	 *                                     and the source filter narrowed to the period.
	 *
	 * @return list<array{key: string, value: int|float|null}>
	 *
	 * @throws InvalidArgumentException When the section asks for a metric other than count, sum, avg, min or max,
	 *                                  or names no plain field for it.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the source schema or relation.
	 *
	 * @spec openspec/changes/report-relation-path-sums/specs/rapportage-bi-export/spec.md
	 */
	public function groups(ReportSectionSource $source, array $call): array {
		$metric = (string)($call['section']['metric'] ?? AggregationQuery::METRIC_COUNT);
		$field = ReportRelationAggregates::metricField(metric: $metric, section: (array)$call['section']);
		$path = (string)$call['section']['groupBy'];
		$values = [];
		$read = ['paths' => [$path], 'field' => $field, 'filter' => $call['filter']] + ReportRelationAggregates::relationFilter(call: $call);
		$rows = $this->filledRows(source: $source, read: $read);
		foreach ($rows as $row) {
			$key = ReportRelationAggregates::groupKey(value: ($row[$path] ?? ReportRowFields::valueOf(row: $row, field: $path)));
			$values[$key] = array_merge(($values[$key] ?? []), ReportRelationAggregates::valueOf(row: $row, field: $field));
		}

		return ReportRelationAggregates::sorted(counts: ReportRelationAggregates::aggregated(metric: $metric, values: $values));
	}//end groups()

	/**
	 * A total section's one value over the relation-kept rows (ReportRelationRowMetrics::total()).
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, rows, period}`.
	 *
	 * @return int|float|null
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function total(ReportSectionSource $source, array $call): int|float|null {
		return (new ReportRelationRowMetrics(groups: $this))->total(source: $source, call: $call);
	}//end total()

	/**
	 * A calculated metric's value over the relation-kept rows (ReportRelationRowMetrics::metricValue()).
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, rows, period}`.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function metricValue(ReportSectionSource $source, array $call): ?float {
		return (new ReportRelationRowMetrics(groups: $this))->metricValue(source: $source, call: $call);
	}//end metricValue()

	/**
	 * A calculated metric per group over the relation-kept rows (ReportRelationRowMetrics::metricGroups()).
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, rows, period}`.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function metricGroups(ReportSectionSource $source, array $call): array {
		return (new ReportRelationRowMetrics(groups: $this))->metricGroups(source: $source, call: $call);
	}//end metricGroups()

	/**
	 * A series' count per bucket label over the relation-kept rows (ReportRelationRowMetrics::seriesCounts()).
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, rows, period, dateField, gap}`.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function seriesCounts(ReportSectionSource $source, array $call): array {
		return (new ReportRelationRowMetrics(groups: $this))->seriesCounts(source: $source, call: $call);
	}//end seriesCounts()

	/**
	 * A series' metric per bucket label, and per column value for a `columnBy` split (ReportRelationRowMetrics::seriesMetric()).
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, rows, period, dateField, gap, metric, field, columnBy}`.
	 *
	 * @return array{
	 *     totals: array<string, int|float|null>,
	 *     cells: list<array{row: string, column: string, value: int|float|null}>,
	 *     columns: array<string, int|float|null>
	 * }
	 *
	 * @spec openspec/changes/report-series-relation-sums/specs/rapportage-bi-export/spec.md
	 */
	public function seriesMetric(ReportSectionSource $source, array $call): array {
		return (new ReportRelationRowMetrics(groups: $this))->seriesMetric(source: $source, call: $call);
	}//end seriesMetric()

	/**
	 * A relation-path section split by `columnBy`: the pivot of ReportPivotSection, with row and column totals.
	 *
	 * The row totals keep the section's listed `rows`; a cell holds the metric over the objects of one row and column
	 * value. `columnBy` may be a plain field or a relation path of its own.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter}`: the section, with a relation path `groupBy` and a `columnBy`,
	 *                                     and the source filter narrowed to the period.
	 *
	 * @return array{rows: list<string>, columns: list<string>, cells: list<array<string, mixed>>,
	 *               rowTotals: list<array<string, mixed>>, columnTotals: list<array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When the section's metric or field is refused (see groups()).
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the source schema or relation.
	 *
	 * @spec openspec/changes/report-relation-path-sums/specs/rapportage-bi-export/spec.md
	 */
	public function pivot(ReportSectionSource $source, array $call): array {
		$section = (array)$call['section'];
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$values = $this->pivotValues(source: $source, call: $call + ['field' => ReportRelationAggregates::metricField(metric: $metric, section: $section)]);
		$rowGroups = ReportRelationAggregates::sorted(counts: ReportRelationAggregates::aggregated(metric: $metric, values: $values['rows']));
		$rowTotals = (new ReportSectionRows())->withListedRows(groups: $rowGroups, rows: ($section['rows'] ?? []));
		$columnTotals = ReportRelationAggregates::sorted(counts: ReportRelationAggregates::aggregated(metric: $metric, values: $values['columns']));

		return [
			'rows' => array_column($rowTotals, 'key'),
			'columns' => array_column($columnTotals, 'key'),
			'cells' => self::cells(metric: $metric, values: $values['cells']),
			'rowTotals' => $rowTotals,
			'columnTotals' => $columnTotals,
		];
	}//end pivot()

	/**
	 * The pivot's cells: the metric per row and column value.
	 *
	 * @param string                                           $metric The metric.
	 * @param array<string, array<string, list<int|float>>> $values The values per row and column key.
	 *
	 * @return list<array{row: string, column: string, value: int|float|null}>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private static function cells(string $metric, array $values): array {
		$cells = [];
		foreach ($values as $rowKey => $byColumn) {
			foreach (ReportRelationAggregates::aggregated(metric: $metric, values: $byColumn) as $columnKey => $value) {
				$cells[] = ['row' => (string)$rowKey, 'column' => (string)$columnKey, 'value' => $value];
			}
		}

		return $cells;
	}//end cells()

	/**
	 * The values of a relation-path pivot per row, per column and per cell.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter, field}`: the section, the filter and the metric's field.
	 *
	 * @return array{rows: array<string, list<int|float>>, columns: array<string, list<int|float>>,
	 *               cells: array<string, array<string, list<int|float>>>}
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function pivotValues(ReportSectionSource $source, array $call): array {
		$fields = ['row' => (string)$call['section']['groupBy'], 'column' => (string)$call['section']['columnBy']];
		$values = ['rows' => [], 'columns' => [], 'cells' => []];
		$read = ['paths' => array_values($fields), 'field' => $call['field'], 'filter' => $call['filter']];
		$read += ReportRelationAggregates::relationFilter(call: $call);
		foreach ($this->filledRows(source: $source, read: $read) as $row) {
			$rowKey = ReportRelationAggregates::groupKey(value: ($row[$fields['row']] ?? null));
			$columnKey = ReportRelationAggregates::groupKey(value: ($row[$fields['column']] ?? null));
			$own = ReportRelationAggregates::valueOf(row: $row, field: $call['field']);
			$values['rows'][$rowKey] = array_merge(($values['rows'][$rowKey] ?? []), $own);
			$values['columns'][$columnKey] = array_merge(($values['columns'][$columnKey] ?? []), $own);
			$values['cells'][$rowKey][$columnKey] = array_merge(($values['cells'][$rowKey][$columnKey] ?? []), $own);
		}

		return $values;
	}//end pivotValues()

	/**
	 * The section's objects with the relation path filled in.
	 *
	 * @param ReportSectionSource                                              $source Where the section counts.
	 * @param array<string, mixed> $read The grouped fields (`paths`), the metric's own `field` and the `filter`; with
	 *                                   `rows` and `period`, the rows are also filtered and dated through their relation paths.
	 *
	 * @psalm-param array{paths: list<string>, field: ?string, filter: array<string, mixed>, rows?: ReportRelationRowFilter, period?: ReportPeriod} $read
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public function filledRows(ReportSectionSource $source, array $read): array {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$paths = $this->pathsToRead(read: $read);
		$fields = $this->paths->sourceFields(fields: array_values(array_filter([...$paths, $read['field']], 'is_string')));
		$rows = iterator_to_array($this->reader->rows(register: $register, schema: $schema, filter: $read['filter'], fields: $fields), false);
		$filled = $this->paths->fill(source: (new ReportRelationSource(register: $register, schema: $schema))->reading(fields: $paths), rows: $rows);

		return $this->keptRows(filled: $filled, read: $read);
	}//end filledRows()

	/**
	 * The relation paths to fill: the grouped fields and the paths the relation filter and date read.
	 *
	 * @param array<string, mixed> $read The read, as filledRows() takes it.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function pathsToRead(array $read): array {
		$rowFilter = ($read['rows'] ?? null);
		$filterPaths = [];
		if ($rowFilter instanceof ReportRelationRowFilter) {
			$filterPaths = $rowFilter->readPaths();
		}

		return array_values(array_unique(array_merge($read['paths'], $filterPaths)));
	}//end pathsToRead()

	/**
	 * The filled rows the read's relation filter and period keep; all of them without a relation filter and period.
	 *
	 * @param list<array<string, mixed>> $filled The rows with their relation paths filled in.
	 * @param array<string, mixed>       $read   The read, as filledRows() takes it.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function keptRows(array $filled, array $read): array {
		$rowFilter = ($read['rows'] ?? null);
		$period = ($read['period'] ?? null);
		if ($rowFilter instanceof ReportRelationRowFilter === false || $period instanceof ReportPeriod === false) {
			return $filled;
		}

		return $rowFilter->kept(rows: $filled, period: $period);
	}//end keptRows()

}//end class
