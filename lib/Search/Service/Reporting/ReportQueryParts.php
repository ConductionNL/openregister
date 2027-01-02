<?php

/**
 * Report Query Parts
 *
 * The pure helpers a report section uses to build aggregation queries and read their results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Stateless helpers of ReportSectionQuery.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportQueryParts {

	/**
	 * The rows counted per value of the group field, as groups.
	 *
	 * @param list<array<string, mixed>> $rows    The rows that count.
	 * @param string                     $groupBy The group field.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	public function counted(array $rows, string $groupBy): array {
		$counts = [];
		foreach ($rows as $row) {
			$key = (string)ReportRowFields::valueOf(row: $row, field: $groupBy);
			$counts[$key] = (($counts[$key] ?? 0) + 1);
		}

		$groups = [];
		foreach ($counts as $key => $count) {
			$groups[] = ['key' => (string)$key, 'value' => $count];
		}

		return $groups;
	}//end counted()

	/**
	 * The call a per-object metric reads for one aggregate term.
	 *
	 * @param ReportSectionSource  $source Where the section counts, for its period.
	 * @param array<string, mixed> $filter The source filter, narrowed to the period.
	 * @param array{metric: string, field: ?string, extra: array<string, mixed>, dates: array<int, mixed>, rank: ?int} $term The term.
	 *
	 * @return array<string, mixed> The call.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function termCall(ReportSectionSource $source, array $filter, array $term): array {
		return [
			'metric' => $term['metric'],
			'filter' => $filter,
			'args'   => $term['dates'],
			'value'  => ['field' => $term['field'], 'dates' => $term['dates']],
			'rank'   => $term['rank'],
			'period' => $source->period,
		];
	}//end termCall()

	/**
	 * The validated query of a total or grouped section.
	 *
	 * @param string                 $metric The metric.
	 * @param string|null            $field  The field it reads, null for count.
	 * @param array<string, mixed>   $filter The filter map.
	 * @param array<string, mixed>|null $groupBy The grouping, null for one number.
	 *
	 * @return AggregationQuery
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery::grouped() is the engine's fail-fast static
	 *   factory (mirrors AggregationRunner's own usage); no instance alternative exists.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function query(string $metric, ?string $field, array $filter, ?array $groupBy): AggregationQuery {
		return AggregationQuery::grouped(metric: $metric, field: $field, filter: $filter, groupBy: $groupBy);
	}//end query()

	/**
	 * The field a metric reads; count reads none.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $metric  The metric.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function metricField(array $section, string $metric): ?string {
		if ($metric === AggregationQuery::METRIC_COUNT || is_string($section['field'] ?? null) === false) {
			return null;
		}

		return $section['field'];
	}//end metricField()

	/**
	 * The single value of an ungrouped run.
	 *
	 * @param array<string, mixed> $result The runner's envelope.
	 *
	 * @return int|float
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function scalar(array $result): int|float {
		$value = ($result['value'] ?? $result['count'] ?? 0);
		if (is_int($value) === true || is_float($value) === true) {
			return $value;
		}

		return (float)$value;
	}//end scalar()
}//end class
