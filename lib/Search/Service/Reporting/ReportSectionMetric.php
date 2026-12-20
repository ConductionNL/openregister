<?php

/**
 * The calculated metric of a report section: an expression over aggregations, rounded, with its level.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use Closure;
use InvalidArgumentException;

/**
 * Evaluates a metric section's expression; the aggregations it names run through the caller's closure.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportSectionMetric {
	/**
	 * Constructor.
	 *
	 * @param ReportDateDifference|null $dates Answers DATEDIFF in a calculated metric; without it DATEDIFF is refused.
	 */
	public function __construct(
		private readonly ?ReportDateDifference $dates = null,
	) {
	}//end __construct()

	/**
	 * A calculated metric: the expression's value over the period, rounded, with its level.
	 *
	 * Every aggregation in the expression runs with the caller's rights over the
	 * section's source and period, narrowed further by its own condition.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param Closure              $aggregate Runs one aggregation (metric, field, filter) with the caller's rights and answers its number.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, metric: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function data(ReportSectionSource $source, array $section, array $filter, Closure $aggregate): array {
		$value = $this->metricValue(source: $source, section: $section, filter: $filter, aggregate: $aggregate);
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		if ($value !== null) {
			$value = round($value, $decimals);
		}

		$metric = $this->metricBlock(section: $section, value: $value, decimals: $decimals);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end data()

	/**
	 * The unrounded value of a calculated metric's expression.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section, for its expression.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param Closure              $aggregate Runs one aggregation with the caller's rights.
	 *
	 * @return float|null The value, or null when the expression has none.
	 */
	private function metricValue(ReportSectionSource $source, array $section, array $filter, Closure $aggregate): ?float {
		$expression = new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
		return $expression->evaluate(
			aggregate: function (string $metric, ?string $field, array $extra, array $dates) use ($source, $filter, $aggregate): int|float|null {
				if ($metric === ReportMetricExpression::DATEDIFF) {
					return $this->dateDifference(source: $source, filter: $filter, dates: $dates);
				}

				return $aggregate($metric, $field, array_merge($filter, $extra));
			}
		);
	}//end metricValue()

	/**
	 * The metric block of a calculated metric: value, decimals, unit, level and thresholds.
	 *
	 * @param array<string, mixed> $section  The section, for its unit and thresholds.
	 * @param int|float|null       $value    The rounded value.
	 * @param int                  $decimals The decimals it was rounded to.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function metricBlock(array $section, int|float|null $value, int $decimals): array {
		$thresholds = ReportMetricLevel::thresholds(thresholds: ($section['thresholds'] ?? []));
		return [
			'value' => $value,
			'decimals' => $decimals,
			'unit' => (string)($section['unit'] ?? ''),
			'level' => ReportMetricLevel::levelOf(value: $value, thresholds: $thresholds),
			'thresholds' => $thresholds,
		];
	}//end metricBlock()

	/**
	 * The DATEDIFF of a calculated metric, with the caller's rights.
	 *
	 * @param ReportSectionSource                                 $source Where the section counts.
	 * @param array<string, mixed>                                $filter The source filter, narrowed to the period.
	 * @param array{later: string, earlier: string, unit: string} $dates  The two fields and the unit.
	 *
	 * @return float|null
	 *
	 * @throws \InvalidArgumentException When no date reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function dateDifference(ReportSectionSource $source, array $filter, array $dates): ?float {
		if ($this->dates === null) {
			throw new InvalidArgumentException('DATEDIFF is not available here');
		}

		return $this->dates->average(source: $source, filter: $filter, dates: $dates);
	}//end dateDifference()
}//end class
