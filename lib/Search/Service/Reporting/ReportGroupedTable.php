<?php

/**
 * The table of a grouped report section that groups by two fields (a pivot)
 * or lists several metrics per group.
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
 * Declaration and table shape of a pivot or multi-metric grouped section.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportGroupedTable {
	/**
	 * The metrics a section may list.
	 *
	 * @var array<int, string>
	 */
	public const METRICS = ['count', 'sum', 'avg', 'min', 'max'];

	/**
	 * Whether the section needs a table: two grouping fields or a list of metrics.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @throws InvalidArgumentException When the grouping or the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function applies(array $section): bool {
		return count(self::fields(section: $section)) > 1 || isset($section['metrics']) === true;
	}//end applies()

	/**
	 * The grouping fields: the rows field first, the columns field second.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, string> One or two field names.
	 *
	 * @throws InvalidArgumentException When `groupBy` is not a name or a list of one or two names.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function fields(array $section): array {
		$groupBy = ($section['groupBy'] ?? null);
		if (is_string($groupBy) === true && $groupBy !== '') {
			return [$groupBy];
		}

		if (is_array($groupBy) === false || array_is_list($groupBy) === false || count($groupBy) < 1 || count($groupBy) > 2) {
			throw new InvalidArgumentException('`groupBy` MUST be a field name or a list of one or two field names.');
		}

		foreach ($groupBy as $name) {
			self::assertFieldName(name: $name);
		}

		return $groupBy;
	}//end fields()

	/**
	 * Refuse a grouping field that is not a non-empty name.
	 *
	 * @param mixed $name The listed field.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not a name.
	 */
	private static function assertFieldName(mixed $name): void {
		if (is_string($name) === false || $name === '') {
			throw new InvalidArgumentException('`groupBy` MUST be a field name or a list of one or two field names.');
		}
	}//end assertFieldName()

	/**
	 * The metrics of the section in the order configured, each `{metric, field, as, label}`.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, array{metric: string, field: string|null, as: string, label: string}>
	 *
	 * @throws InvalidArgumentException When a metric is unknown, lacks its field, or a pivot lists more than one.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function metrics(array $section): array {
		$listed = ($section['metrics'] ?? [['metric' => ($section['metric'] ?? 'count'), 'field' => ($section['field'] ?? null)]]);
		if (is_array($listed) === false || $listed === [] || array_is_list($listed) === false) {
			throw new InvalidArgumentException('`metrics` MUST be a non-empty list.');
		}

		$metrics = [];
		foreach ($listed as $entry) {
			$metrics[] = self::metric(entry: $entry);
		}

		if (count(self::fields(section: $section)) > 1 && count($metrics) > 1) {
			throw new InvalidArgumentException('A section grouped by two fields MUST list one metric.');
		}

		return $metrics;
	}//end metrics()

	/**
	 * One metric entry, checked and given its response key and label.
	 *
	 * @param mixed $entry The listed entry.
	 *
	 * @return array{metric: string, field: string|null, as: string, label: string}
	 *
	 * @throws InvalidArgumentException When the entry is malformed.
	 */
	private static function metric(mixed $entry): array {
		$metric = '';
		$field  = null;
		if (is_array($entry) === true) {
			$metric = (string)($entry['metric'] ?? '');
			$field  = ($entry['field'] ?? null);
		}

		if (in_array(needle: $metric, haystack: self::METRICS, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('A metric MUST be one of: %s', implode(', ', self::METRICS)));
		}

		if ($metric !== 'count' && (is_string($field) === false || $field === '')) {
			throw new InvalidArgumentException(sprintf('The `%s` metric MUST name its `field`.', $metric));
		}

		if ($metric === 'count') {
			$field = null;
		}

		$alias = (string)($entry['as'] ?? trim($metric . '_' . (string)$field, '_'));

		return ['metric' => $metric, 'field' => $field, 'as' => $alias, 'label' => (string)($entry['label'] ?? $alias)];
	}//end metric()

	/**
	 * The table of several metrics per group: a row per group, a column per metric.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $metrics The metrics, each `metric`, `field`, `as` and `label`.
	 * @param array<int, array<string, mixed>> $groups  The runner's groups, each with `key` and `values` or `value`.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function metricsTable(array $section, array $metrics, array $groups): array {
		$columns = [self::rowHeading(section: $section)];
		foreach ($metrics as $metric) {
			$columns[] = $metric['label'];
		}

		$rows = [];
		foreach ($groups as $group) {
			$values = ['' => ($group['value'] ?? null)];
			if (is_array($group['values'] ?? null) === true) {
				$values = $group['values'];
			}

			$row    = [self::text(value: ($group['key'] ?? ''))];
			foreach ($metrics as $metric) {
				$row[] = ($values[$metric['as']] ?? $values[''] ?? self::empty(metric: $metric['metric']));
			}

			$rows[] = $row;
		}

		return ['columns' => $columns, 'rows' => $rows];
	}//end metricsTable()

	/**
	 * The pivot table: a row per rows-field value, a column per columns-field value, with totals.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param string                           $metric  The metric, for what an empty cell holds.
	 * @param array<int, array<string, mixed>> $cells   The groups by both fields, each `keys` and `value`.
	 * @param array<string, mixed>             $totals  The groups by one field (`rows`, `columns`) and the whole (`all`).
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function pivotTable(array $section, string $metric, array $cells, array $totals): array {
		[$rowField, $columnField] = self::fields(section: $section);
		$rowKeys    = [];
		$columnKeys = [];
		$grid       = [];
		foreach ($cells as $cell) {
			$rowKey    = self::text(value: ($cell['keys'][$rowField] ?? ''));
			$columnKey = self::text(value: ($cell['keys'][$columnField] ?? ''));
			$rowKeys[$rowKey]       = true;
			$columnKeys[$columnKey] = true;
			$grid[$rowKey][$columnKey] = ($cell['value'] ?? null);
		}

		$rowTotals    = self::byKey(groups: ($totals['rows'] ?? []));
		$columnTotals = self::byKey(groups: ($totals['columns'] ?? []));
		$empty        = self::empty(metric: $metric);

		$columns = [self::rowHeading(section: $section)];
		foreach (array_keys($columnKeys) as $columnKey) {
			$columns[] = (string)$columnKey;
		}

		$columns[] = 'Total';

		$rows = [];
		foreach (array_keys($rowKeys) as $rowKey) {
			$row = [(string)$rowKey];
			foreach (array_keys($columnKeys) as $columnKey) {
				$row[] = ($grid[$rowKey][$columnKey] ?? $empty);
			}

			$row[] = ($rowTotals[(string)$rowKey] ?? $empty);
			$rows[] = $row;
		}

		$footer = ['Total'];
		foreach (array_keys($columnKeys) as $columnKey) {
			$footer[] = ($columnTotals[(string)$columnKey] ?? $empty);
		}

		$footer[] = ($totals['all'] ?? $empty);
		$rows[]   = $footer;

		return ['columns' => $columns, 'rows' => $rows];
	}//end pivotTable()

	/**
	 * The groups' values by their key text.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups, each `key` and `value`.
	 *
	 * @return array<string, mixed>
	 */
	private static function byKey(array $groups): array {
		$byKey = [];
		foreach ($groups as $group) {
			$byKey[self::text(value: ($group['key'] ?? ''))] = ($group['value'] ?? null);
		}

		return $byKey;
	}//end byKey()

	/**
	 * What a cell holds when no object falls in it: 0 for counts and sums, nothing for the rest.
	 *
	 * @param string $metric The metric.
	 *
	 * @return int|null
	 */
	private static function empty(string $metric): ?int {
		if ($metric === 'count' || $metric === 'sum') {
			return 0;
		}

		return null;
	}//end empty()

	/**
	 * The heading of the rows column: the section's `rowLabel`, else the rows field.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string
	 */
	private static function rowHeading(array $section): string {
		return (string)($section['rowLabel'] ?? self::fields(section: $section)[0]);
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
