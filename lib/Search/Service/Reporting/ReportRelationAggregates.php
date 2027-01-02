<?php

/**
 * OpenRegister ReportRelationAggregates
 *
 * The pure row helpers of the relation reader: a row's value, a group's key, a metric over values.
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
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Pure helpers shared by ReportRelationGroups and ReportRelationRowMetrics; they hold no state.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() and ReportRowFields::valueOf() are pure.
 *
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
 */
final class ReportRelationAggregates {

	/**
	 * The metrics that read a field of the source objects.
	 *
	 * @var list<string>
	 */
	public const FIELD_METRICS = [
		AggregationQuery::METRIC_SUM,
		AggregationQuery::METRIC_AVG,
		AggregationQuery::METRIC_MIN,
		AggregationQuery::METRIC_MAX,
	];

	/**
	 * What one object adds to its group: `1` for a count, its field's number, or nothing when the field holds none.
	 *
	 * @param array<string, mixed> $row   The object, with its relation paths filled.
	 * @param string|null          $field The metric's field, or null for a count.
	 *
	 * @return list<int|float>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function valueOf(array $row, ?string $field): array {
		if ($field === null) {
			return [1];
		}

		$value = ($row[$field] ?? null);
		if (is_int($value) === true || is_float($value) === true) {
			return [$value];
		}

		return [];
	}//end valueOf()

	/**
	 * The metric of every group over its values.
	 *
	 * @param string                                $metric The metric.
	 * @param array<int|string, list<int|float>>    $values The values per group key.
	 *
	 * @return array<int|string, int|float|null>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function aggregated(string $metric, array $values): array {
		return array_map(static fn (array $list): int|float|null => self::aggregate(metric: $metric, values: $list), $values);
	}//end aggregated()

	/**
	 * One group's metric over its values: the counted ones (count) or the field's numbers.
	 *
	 * @param string           $metric The metric.
	 * @param list<int|float>  $values The values of the group.
	 *
	 * @return int|float|null
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function aggregate(string $metric, array $values): int|float|null {
		if ($metric === AggregationQuery::METRIC_COUNT || $metric === AggregationQuery::METRIC_SUM) {
			return array_sum($values);
		}

		if ($values === []) {
			return null;
		}

		return match ($metric) {
			AggregationQuery::METRIC_AVG => ((float)array_sum($values) / (float)count($values)),
			AggregationQuery::METRIC_MIN => min($values),
			AggregationQuery::METRIC_MAX => max($values),
			default => throw new InvalidArgumentException('A section grouped by a relation path does not support the metric "'.$metric.'"'),
		};
	}//end aggregate()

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
	public static function metricField(string $metric, array $section): ?string {
		if ($metric === AggregationQuery::METRIC_COUNT) {
			return null;
		}

		if (in_array($metric, self::FIELD_METRICS, true) === false) {
			throw new InvalidArgumentException('A section grouped by a relation path supports the metrics count, sum, avg, min and max, not "'.$metric.'"');
		}

		$field = ($section['field'] ?? null);
		if (self::isPlainField(field: $field) === false) {
			throw new InvalidArgumentException('A section grouped by a relation path with metric "'.$metric.'" needs a plain "field" of its own objects');
		}

		return $field;
	}//end metricField()

	/**
	 * Whether a section's `field` names a plain, non-empty field of its own objects.
	 *
	 * @param mixed $field The section's `field`.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true non-empty-string $field
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function isPlainField(mixed $field): bool {
		return is_string($field) === true && $field !== '' && ReportRelationPaths::split(field: $field) === null;
	}//end isPlainField()

	/**
	 * The values as `[{key, value}]`, keys sorted, `unknown` last.
	 *
	 * @param array<string|int, int|float|null> $counts The value per key.
	 *
	 * @return list<array{key: string, value: int|float|null}>
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function sorted(array $counts): array {
		$hasUnknown = array_key_exists(ReportRelationGroups::UNKNOWN, $counts);
		$unknown = ($counts[ReportRelationGroups::UNKNOWN] ?? null);
		unset($counts[ReportRelationGroups::UNKNOWN]);
		ksort($counts, SORT_STRING);
		if ($hasUnknown === true) {
			$counts[ReportRelationGroups::UNKNOWN] = $unknown;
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
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function groupKey(mixed $value): string {
		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		if (is_scalar($value) === false || (string)$value === '') {
			return ReportRelationGroups::UNKNOWN;
		}

		return (string)$value;
	}//end groupKey()

	/**
	 * The relation-path filter and period of a call, when the section filters or dates through a relation.
	 *
	 * @param array<string, mixed> $call The section call.
	 *
	 * @return array{rows?: ReportRelationRowFilter, period?: ReportPeriod}
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	public static function relationFilter(array $call): array {
		if (($call['rows'] ?? null) instanceof ReportRelationRowFilter && ($call['period'] ?? null) instanceof ReportPeriod) {
			return ['rows' => $call['rows'], 'period' => $call['period']];
		}

		return [];
	}//end relationFilter()
}//end class
