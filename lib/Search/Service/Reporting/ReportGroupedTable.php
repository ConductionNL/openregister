<?php

/**
 * The table of a grouped report section that lists several metrics per group.
 *
 * It reads the section's declaration and shapes the aggregation's groups as
 * `{columns, rows}`, the table form every writer already renders (csv, xlsx,
 * ods, html, pdf).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

/**
 * Declaration and table shape of a grouped section that lists several metrics.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportGroupedTable {
	/**
	 * The metrics a section may list.
	 *
	 * @var array<int, string>
	 */
	public const METRICS = ['count', 'sum', 'avg', 'min', 'max', 'count_distinct'];

	/**
	 * The metric name of an entry that carries a calculated `expression`.
	 *
	 * @var string
	 */
	public const EXPRESSION = 'expression';

	/**
	 * Whether the section lists several metrics and so needs a table.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function applies(array $section): bool {
		return isset($section['metrics']) === true;
	}//end applies()

	/**
	 * The metrics of the section in the order configured, each `{metric, field, as, label}`.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, array{metric: string, field: string|null, as: string, label: string, thresholds?: array<int, array<string, mixed>>}>
	 *
	 * @throws InvalidArgumentException When the list is empty, a metric is unknown or lacks its field, or two share a key.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function metrics(array $section): array {
		$listed = ($section['metrics'] ?? [['metric' => ($section['metric'] ?? 'count'), 'field' => ($section['field'] ?? null)]]);
		if (is_array($listed) === false || $listed === [] || array_is_list($listed) === false) {
			throw new InvalidArgumentException('`metrics` MUST be a non-empty list.');
		}

		$metrics = [];
		foreach ($listed as $position => $entry) {
			$metrics[] = self::metric(entry: $entry, position: (int)$position);
		}

		self::assertDistinct(metrics: $metrics);

		return $metrics;
	}//end metrics()

	/**
	 * Refuse two metrics with the same response key, which would show one figure in both columns.
	 *
	 * @param array<int, array{metric: string, field: string|null, as: string, label: string}> $metrics The metrics.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When two metrics share an `as`.
	 */
	private static function assertDistinct(array $metrics): void {
		$keys     = array_column($metrics, 'as');
		$repeated = array_diff_key($keys, array_unique($keys));
		if ($repeated !== []) {
			throw new InvalidArgumentException(sprintf('Two metrics share the key `%s`; give each its own `as`.', reset($repeated)));
		}
	}//end assertDistinct()

	/**
	 * One metric entry, checked and given its response key and label.
	 *
	 * An entry with an `expression` is a calculated column: its `as` names it (`calculated_<position>` when it has none), and `decimals` rounds it.
	 *
	 * @param mixed $entry    The listed entry.
	 * @param int   $position The entry's place in the list.
	 *
	 * @return array{
	 *     metric: string, field: string|null, as: string, label: string,
	 *     expression?: string, decimals?: int, thresholds?: array<int, array<string, mixed>>
	 * }
	 *
	 * @throws InvalidArgumentException When the entry is malformed.
	 */
	private static function metric(mixed $entry, int $position=0): array {
		if (is_array($entry) === true && isset($entry['expression']) === true) {
			return self::calculated(entry: $entry, position: $position);
		}

		$metric = self::metricName(entry: $entry);
		$entry  = (array) $entry;
		$field  = self::metricField(entry: $entry, metric: $metric);
		$alias  = (string)($entry['as'] ?? trim($metric . '_' . (string)$field, '_'));

		return ['metric' => $metric, 'field' => $field, 'as' => $alias, 'label' => (string)($entry['label'] ?? $alias)];
	}//end metric()

	/**
	 * A calculated column: the expression parsed once to refuse a bad one before anything is read.
	 *
	 * @param array<string, mixed> $entry    The listed entry, with its `expression`.
	 * @param int                  $position The entry's place in the list.
	 *
	 * @return array{
	 *     metric: string, field: null, as: string, label: string,
	 *     expression: string, decimals: int, thresholds: array<int, array{level: string, min: float|null}>
	 * }
	 *
	 * @throws InvalidArgumentException When the expression is empty or cannot be parsed, or the thresholds are malformed.
	 */
	private static function calculated(array $entry, int $position): array {
		$expression = self::expression(value: $entry['expression']);
		$alias      = (string)($entry['as'] ?? 'calculated_'.$position);

		return [
			'metric'     => self::EXPRESSION,
			'field'      => null,
			'as'         => $alias,
			'label'      => (string)($entry['label'] ?? $alias),
			'expression' => $expression,
			'decimals'   => max(0, min(6, (int)($entry['decimals'] ?? 1))),
			'thresholds' => self::columnThresholds(thresholds: ($entry['thresholds'] ?? []), alias: $alias),
		];
	}//end calculated()

	/**
	 * A calculated column's thresholds, validated as a metric section's are, the column named in a refusal.
	 *
	 * @param mixed  $thresholds The column's `thresholds`.
	 * @param string $alias      The column's key.
	 *
	 * @return array<int, array{level: string, min: float|null}>
	 *
	 * @throws InvalidArgumentException When an entry has no level or a non-numeric min.
	 *
	 * @spec openspec/changes/report-grouped-column-thresholds/specs/rapportage-bi-export/spec.md#requirement-a-calculated-column-of-a-grouped-section-may-carry-a-threshold-level-per-row
	 */
	private static function columnThresholds(mixed $thresholds, string $alias): array {
		try {
			return ReportMetricLevel::thresholds(thresholds: $thresholds);
		} catch (InvalidArgumentException $error) {
			throw new InvalidArgumentException(sprintf('The calculated column `%s`: %s', $alias, $error->getMessage()), 0, $error);
		}
	}//end columnThresholds()

	/**
	 * A calculated metric's expression, parsed once to refuse a bad one.
	 *
	 * @param mixed $value The listed `expression`.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the expression is empty or cannot be parsed.
	 */
	private static function expression(mixed $value): string {
		if (is_string($value) === false || trim($value) === '') {
			throw new InvalidArgumentException('A calculated metric MUST have an `expression`.');
		}

		new ReportMetricExpression(expression: $value);

		return $value;
	}//end expression()

	/**
	 * The entry's metric, one the engine knows.
	 *
	 * @param mixed $entry The listed entry.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the entry names no known metric.
	 */
	private static function metricName(mixed $entry): string {
		$metric = '';
		if (is_array($entry) === true) {
			$metric = (string)($entry['metric'] ?? '');
		}

		if (in_array(needle: $metric, haystack: self::METRICS, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('A metric MUST be one of: %s', implode(', ', self::METRICS)));
		}

		return $metric;
	}//end metricName()

	/**
	 * The field a metric reads: none for a count, a named field for every other metric.
	 *
	 * @param array<string, mixed> $entry  The listed entry.
	 * @param string               $metric Its metric.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When a metric other than count names no field.
	 */
	private static function metricField(array $entry, string $metric): ?string {
		if ($metric === 'count') {
			return null;
		}

		$field = ($entry['field'] ?? null);
		if (is_string($field) === false || $field === '') {
			throw new InvalidArgumentException(sprintf('The `%s` metric MUST name its `field`.', $metric));
		}

		return $field;
	}//end metricField()

	/**
	 * The table of several metrics per group: a row per group, a column per metric.
	 *
	 * @param array<string, mixed>             $section The section, with its `metrics`.
	 * @param array<int, array<string, mixed>> $groups  The runner's groups, each with `key` and `values` or `value`.
	 *
	 * A calculated column that declares `thresholds` adds, per row, the level its value reaches under `levels`
	 * (by column key) and its thresholds under `thresholds`; a table without such a column is as before.
	 *
	 * @return array<string, mixed> `columns` and `rows`, and `levels` and `thresholds` when a column declares thresholds.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 * @spec openspec/changes/report-grouped-column-thresholds/specs/rapportage-bi-export/spec.md#requirement-a-calculated-column-of-a-grouped-section-may-carry-a-threshold-level-per-row
	 */
	public static function metricsTable(array $section, array $groups): array {
		$metrics = self::metrics(section: $section);
		$columns = [self::rowHeading(section: $section)];
		foreach ($metrics as $metric) {
			$columns[] = $metric['label'];
		}

		$rows = [];
		foreach ($groups as $group) {
			$rows[] = self::row(metrics: $metrics, group: $group);
		}

		return self::withLevels(table: ['columns' => $columns, 'rows' => $rows], metrics: $metrics);
	}//end metricsTable()

	/**
	 * The table with `levels` per row and `thresholds` by column key, when a column declares thresholds.
	 *
	 * @param array{columns: array<int, string>, rows: array<int, array<int, mixed>>} $table   The table.
	 * @param array<int, array<string, mixed>>                                      $metrics The section's checked metrics.
	 *
	 * @return array<string, mixed> The table, unchanged when no column declares thresholds.
	 */
	private static function withLevels(array $table, array $metrics): array {
		$levelled = array_filter($metrics, static fn (array $metric): bool => ($metric['thresholds'] ?? []) !== []);
		if ($levelled === []) {
			return $table;
		}

		$table['levels']       = array_map(static fn (array $row): array => self::levelsOf(levelled: $levelled, row: $row), $table['rows']);
		$table['thresholds']   = array_column($levelled, 'thresholds', 'as');
		$table['levelColumns'] = [];
		foreach ($levelled as $position => $metric) {
			$table['levelColumns'][$metric['as']] = ($position + 1);
		}

		return $table;
	}//end withLevels()

	/**
	 * The table as the tabular writers show it: a level column after each levelled column.
	 *
	 * The level column is headed `<column> level` and holds the row's level, empty when the value has none.
	 * A table without levelled columns is returned as it is.
	 *
	 * @param array<string, mixed> $table A table from `metricsTable()`.
	 *
	 * @return array<string, mixed> The table with `columns` and `rows` widened.
	 *
	 * @spec openspec/changes/report-grouped-column-thresholds/specs/rapportage-bi-export/spec.md#requirement-a-calculated-column-of-a-grouped-section-may-carry-a-threshold-level-per-row
	 */
	public static function withLevelColumns(array $table): array {
		$positions = ($table['levelColumns'] ?? []);
		if (is_array($positions) === false || $positions === []) {
			return $table;
		}

		arsort($positions);
		$columns = array_values((array) ($table['columns'] ?? []));
		$rows    = array_values((array) ($table['rows'] ?? []));
		foreach ($positions as $key => $position) {
			array_splice($columns, ($position + 1), 0, [sprintf('%s level', (string) ($columns[$position] ?? $key))]);
			$levels = array_map(static fn (mixed $row): string => (string) (((array) $row)[$key] ?? ''), (array) ($table['levels'] ?? []));
			$rows   = self::rowsWithLevel(rows: $rows, column: ['position' => $position, 'levels' => array_values($levels)]);
		}

		$table['columns'] = $columns;
		$table['rows']    = $rows;

		return $table;
	}//end withLevelColumns()

	/**
	 * The rows with one column's level inserted after its value.
	 *
	 * @param array<int, mixed>                                $rows   The rows.
	 * @param array{position: int, levels: array<int, string>} $column The column's position in a row and its level per row.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private static function rowsWithLevel(array $rows, array $column): array {
		foreach ($rows as $index => $row) {
			$row = array_values((array) $row);
			array_splice($row, ($column['position'] + 1), 0, [($column['levels'][$index] ?? '')]);
			$rows[$index] = $row;
		}

		return $rows;
	}//end rowsWithLevel()

	/**
	 * One row's level per levelled column, by column key; a null value has no level.
	 *
	 * @param array<int, array<string, mixed>> $levelled The levelled columns, keyed by their place among the metrics.
	 * @param array<int, mixed>                $row      The row: its key, then a value per metric.
	 *
	 * @return array<string, string|null>
	 */
	private static function levelsOf(array $levelled, array $row): array {
		$levels = [];
		foreach ($levelled as $position => $metric) {
			$value = null;
			if (is_numeric($row[($position + 1)] ?? null) === true) {
				$value = (float) $row[($position + 1)];
			}

			$levels[$metric['as']] = ReportMetricLevel::levelOf(value: $value, thresholds: $metric['thresholds']);
		}

		return $levels;
	}//end levelsOf()

	/**
	 * One group as a row: its key, then a value per metric (null when the group has none).
	 *
	 * @param array<int, array<string, mixed>> $metrics The metrics.
	 * @param array<string, mixed>             $group   The runner's group, with `key` and `values` or `value`.
	 *
	 * @return array<int, mixed>
	 */
	private static function row(array $metrics, array $group): array {
		$values = ['' => ($group['value'] ?? null)];
		if (is_array($group['values'] ?? null) === true) {
			$values = $group['values'];
		}

		$row = [self::text(value: ($group['key'] ?? ''))];
		foreach ($metrics as $metric) {
			$row[] = ($values[$metric['as']] ?? $values[''] ?? null);
		}

		return $row;
	}//end row()

	/**
	 * The heading of the rows column: the section's `rowLabel`, else the rows field.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string
	 */
	private static function rowHeading(array $section): string {
		return (string)($section['rowLabel'] ?? $section['groupBy'] ?? '');
	}//end rowHeading()

	/**
	 * A group key as text.
	 *
	 * @param mixed $value The key.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end text()
}//end class
