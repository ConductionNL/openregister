<?php

/**
 * ReportExpressionSection — a total, grouped or pivot section whose metric is SUMEXPR.
 *
 * A section with `metric: "sumexpr"` and an `expression` such as
 * `distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60`
 * shows, per group or per cell, the sum of that expression over the group's
 * objects. The objects are read once per grouping with the caller's rights by
 * ReportExpressionSum; the grouped and pivot shapes are the ones every other
 * metric gets, so the writers need nothing new.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Answers a SUMEXPR section through the per-object reader, in the runner's shapes.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportExpressionSection {
	/**
	 * The section metric that sums a per-object expression.
	 *
	 * @var string
	 */
	public const METRIC = ReportMetricExpression::SUMEXPR;

	/**
	 * Constructor.
	 *
	 * @param ReportExpressionSum $sums Sums the expression with the caller's rights.
	 */
	public function __construct(
		private readonly ReportExpressionSum $sums,
	) {
	}//end __construct()

	/**
	 * The section's data, as a total, grouped or pivot section of any other metric.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section, with its `expression`.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param ReportPeriod|null    $period  The period, for MONTHS_IN_PERIOD.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \InvalidArgumentException When the expression does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportObjectExpression::of is a parser over its argument.
	 */
	public function data(ReportSectionSource $source, array $section, array $filter, ?ReportPeriod $period): array {
		$expression = ReportObjectExpression::of(expression: (string) ($section['expression'] ?? ''));
		$run        = fn (ReportSectionSource $where, AggregationQuery $query): array => $this->sums->grouped(
			source: $where,
			call: ['filter' => $query->filter, 'args' => ['expression' => $expression], 'period' => $period, 'groupBy' => $query->getGroupByFields()]
		);

		// The pivot builds count queries for its groupings; the run above answers them with the sums.
		$counted = ['metric' => AggregationQuery::METRIC_COUNT] + $section;
		$type    = (string) ($section['type'] ?? 'grouped');
		if ($type === 'total') {
			$value = $run($source, AggregationQuery::create(metric: AggregationQuery::METRIC_COUNT, filter: $filter))['value'];
			return ['groups' => [['key' => (string) ($section['title'] ?? 'Total'), 'value' => $value]]];
		}

		if (is_string($section['columnBy'] ?? null) === true) {
			return (new ReportSectionRows())->pivot(request: ['source' => $source, 'run' => $run, 'section' => $counted, 'filter' => $filter]);
		}

		$groupBy = ['field' => (string) ($section['groupBy'] ?? '')];
		$query   = AggregationQuery::grouped(metric: AggregationQuery::METRIC_COUNT, filter: $filter, groupBy: $groupBy);
		$groups = $run($source, $query)['groups'];

		return ['groups' => (new ReportSectionRows())->withListedRows(groups: $groups, rows: ($section['rows'] ?? []))];
	}//end data()
}//end class
