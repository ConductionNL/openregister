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

use Closure;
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
	 * @param array<string, mixed> $request `{source, section, filter}`: the source in its period (ReportSectionSource),
	 *                                      the section with its `expression`, and the source filter narrowed to the period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \InvalidArgumentException When the expression does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportObjectExpression::of is a parser over its argument.
	 */
	public function data(array $request): array {
		$section = $request['section'];
		$request['run'] = $this->runner(expression: ReportObjectExpression::of(expression: (string) ($section['expression'] ?? '')));
		if ((string) ($section['type'] ?? 'grouped') === 'total') {
			return self::total(request: $request);
		}

		if (is_string($section['columnBy'] ?? null) === true) {
			// The pivot builds count queries for its groupings; the runner answers them with the sums.
			$request['section'] = ['metric' => AggregationQuery::METRIC_COUNT] + $section;
			return (new ReportSectionRows())->pivot(request: $request);
		}

		return self::grouped(request: $request);
	}//end data()

	/**
	 * A runner in the shape the pivot calls: `fn (ReportSectionSource, AggregationQuery): array`.
	 *
	 * @param ReportObjectExpression $expression The per-object expression.
	 *
	 * @return Closure
	 */
	private function runner(ReportObjectExpression $expression): Closure {
		return fn (ReportSectionSource $where, AggregationQuery $query): array => $this->sums->grouped(
			source: $where,
			call: ['filter' => $query->filter, 'args' => ['expression' => $expression], 'period' => $where->period, 'groupBy' => $query->getGroupByFields()]
		);
	}//end runner()

	/**
	 * A total section: one row with the sum over every object.
	 *
	 * @param array<string, mixed> $request The request, with its `run`.
	 *
	 * @return array<string, mixed>
	 */
	private static function total(array $request): array {
		$query = AggregationQuery::create(metric: AggregationQuery::METRIC_COUNT, filter: $request['filter']);
		$value = ($request['run'])($request['source'], $query)['value'];

		return ['groups' => [['key' => (string) ($request['section']['title'] ?? 'Total'), 'value' => $value]]];
	}//end total()

	/**
	 * A grouped section: one row per `groupBy` value, with the listed rows kept, then ordered and cut as it asks.
	 *
	 * @param array<string, mixed> $request The request, with its `run`.
	 *
	 * @return array<string, mixed>
	 */
	private static function grouped(array $request): array {
		$groupBy = ['field' => (string) ($request['section']['groupBy'] ?? '')];
		$query   = AggregationQuery::grouped(metric: AggregationQuery::METRIC_COUNT, filter: $request['filter'], groupBy: $groupBy);
		$groups  = ($request['run'])($request['source'], $query)['groups'];

		return ['groups' => (new ReportSectionRows())->shaped(groups: $groups, section: $request['section'])];
	}//end grouped()
}//end class
