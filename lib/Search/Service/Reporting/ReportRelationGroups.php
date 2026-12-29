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
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A grouped section whose `groupBy` is a relation path, counted over the rows.
 *
 * The related objects are read once per section (ReportRelationPaths). An
 * object without a readable related value counts under `unknown`.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportRelationGroups {

	/**
	 * The group an object without a readable related value counts under.
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * The metrics that read a field of the source objects.
	 *
	 * @var list<string>
	 */
	private const FIELD_METRICS = [
		AggregationQuery::METRIC_SUM,
		AggregationQuery::METRIC_AVG,
		AggregationQuery::METRIC_MIN,
		AggregationQuery::METRIC_MAX,
	];

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader     $reader Reads the section's objects with the caller's rights.
	 * @param ReportRelationPaths $paths  Fills the relation path on those objects.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ReportRelationPaths $paths,
	) {
	}//end __construct()

	/**
	 * Whether a section's `groupBy` is a relation path this class counts.
	 *
	 * @param string $groupBy The field the section groups by.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function groupsBy(string $groupBy): bool {
		return ReportRelationPaths::split(field: $groupBy) !== null;
	}//end groupsBy()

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
		$field = self::metricField(metric: $metric, section: (array)$call['section']);
		$path = (string)$call['section']['groupBy'];
		$values = [];
		foreach ($this->filledRows(source: $source, read: ['path' => $path, 'field' => $field, 'filter' => $call['filter']]) as $row) {
			$key = self::groupKey(value: ($row[$path] ?? null));
			$values[$key] = ($values[$key] ?? []);
			if ($field === null) {
				$values[$key][] = 1;
			} elseif (is_int($row[$field] ?? null) === true || is_float($row[$field] ?? null) === true) {
				$values[$key][] = $row[$field];
			}
		}

		return self::sorted(counts: array_map(static fn (array $list): int|float|null => self::aggregate(metric: $metric, values: $list), $values));
	}//end groups()

	/**
	 * The plain field a relation-path section's metric reads, or null for a count.
	 *
	 * @param string               $metric  The section's metric.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When the metric is not supported or names no plain field.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/changes/report-relation-path-sums/specs/rapportage-bi-export/spec.md
	 */
	private static function metricField(string $metric, array $section): ?string {
		if ($metric === AggregationQuery::METRIC_COUNT) {
			return null;
		}

		if (in_array($metric, self::FIELD_METRICS, true) === false) {
			throw new InvalidArgumentException('A section grouped by a relation path supports the metrics count, sum, avg, min and max, not "'.$metric.'"');
		}

		$field = ($section['field'] ?? null);
		if (is_string($field) === false || $field === '' || ReportRelationPaths::split(field: $field) !== null) {
			throw new InvalidArgumentException('A section grouped by a relation path with metric "'.$metric.'" needs a plain "field" of its own objects');
		}

		return $field;
	}//end metricField()

	/**
	 * One group's metric over its values: the counted ones (count) or the field's numbers.
	 *
	 * @param string           $metric The metric.
	 * @param list<int|float>  $values The values of the group.
	 *
	 * @return int|float|null
	 */
	private static function aggregate(string $metric, array $values): int|float|null {
		if ($metric === AggregationQuery::METRIC_COUNT || $metric === AggregationQuery::METRIC_SUM) {
			return array_sum($values);
		}

		if ($values === []) {
			return null;
		}

		return match ($metric) {
			AggregationQuery::METRIC_AVG => (array_sum($values) / count($values)),
			AggregationQuery::METRIC_MIN => min($values),
			default => max($values),
		};
	}//end aggregate()

	/**
	 * The section's objects with the relation path filled in.
	 *
	 * @param ReportSectionSource                                              $source Where the section counts.
	 * @param array{path: string, field: ?string, filter: array<string, mixed>} $read   The relation path, the metric's
	 *                                                                                  own field and the filter.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function filledRows(ReportSectionSource $source, array $read): array {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$fields = $this->paths->sourceFields(fields: array_values(array_filter([$read['path'], $read['field']], 'is_string')));
		$rows = iterator_to_array($this->reader->rows(register: $register, schema: $schema, filter: $read['filter'], fields: $fields), false);

		return $this->paths->fill(source: (new ReportRelationSource(register: $register, schema: $schema))->reading(fields: [$read['path']]), rows: $rows);
	}//end filledRows()

	/**
	 * The values as `[{key, value}]`, keys sorted, `unknown` last.
	 *
	 * @param array<string|int, int|float|null> $counts The value per key.
	 *
	 * @return list<array{key: string, value: int|float|null}>
	 */
	private static function sorted(array $counts): array {
		$hasUnknown = array_key_exists(self::UNKNOWN, $counts);
		$unknown = ($counts[self::UNKNOWN] ?? null);
		unset($counts[self::UNKNOWN]);
		ksort($counts, SORT_STRING);
		if ($hasUnknown === true) {
			$counts[self::UNKNOWN] = $unknown;
		}

		return array_map(
			static fn (int|string $key, int|float|null $count): array => ['key' => (string)$key, 'value' => $count],
			array_keys($counts),
			array_values($counts)
		);
	}//end sorted()

	/**
	 * The group a related value counts under; empty and non-scalar values are `unknown`.
	 *
	 * @param mixed $value The related value.
	 *
	 * @return string
	 */
	private static function groupKey(mixed $value): string {
		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		if (is_scalar($value) === false || (string)$value === '') {
			return self::UNKNOWN;
		}

		return (string)$value;
	}//end groupKey()
}//end class
