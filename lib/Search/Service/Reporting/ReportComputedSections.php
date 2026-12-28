<?php

/**
 * ReportComputedSections
 *
 * The report sections answered by more than one aggregation: a calculated
 * metric, whose expression may run several aggregations and object reads,
 * and a section over a status history. Each needs a reader that is optional;
 * without it such a section is refused.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Search\Service\Reporting
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use Closure;
use InvalidArgumentException;

/**
 * Answers calculated metric and status history sections.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportComputedSections {
	/**
	 * The calculated-metric aggregates answered from the rendered sections' sets.
	 *
	 * @var list<string>
	 */
	private const SET_COUNT_METRICS = [ReportMetricExpression::WITHIN, ReportMetricExpression::GROUPS];

	/**
	 * The calculated-metric aggregates answered by reading the objects themselves.
	 *
	 * @var list<string>
	 */
	private const OBJECT_METRICS = [ReportMetricExpression::DATEDIFF, ReportMetricExpression::SUMPRODUCT];

	/**
	 * Constructor.
	 *
	 * @param ReportObjectMetrics|null $objects Answers DATEDIFF and SUMPRODUCT in a calculated metric; without it both are refused.
	 * @param ReportStatusHistory|null $history Answers a section over a status history; without it such a section is refused.
	 */
	public function __construct(
		private readonly ?ReportObjectMetrics $objects = null,
		private readonly ?ReportStatusHistory $history = null,
	) {
	}//end __construct()

	/**
	 * A section over a status history: transitions and the time spent before each.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportSectionSpan    $span    Where the section counts, with its status field, and the period that narrows the objects on the date field.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @throws InvalidArgumentException When no status history reader is wired or the section cannot be answered.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function statusHistoryGroups(array $section, ReportSectionSpan $span): array {
		if ($this->history === null) {
			throw new InvalidArgumentException('A status history section is not available here');
		}

		return $this->history->groups(source: $span->source, section: $section, filter: $span->narrowedFilter());
	}//end statusHistoryGroups()

	/**
	 * A calculated metric: the expression's value over the period, rounded, with its level.
	 *
	 * Every aggregation in the expression runs with the caller's rights over the
	 * section's source and period, narrowed further by its own condition.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportSectionScope   $scope   Where it counts, the period filter and the rendered sections.
	 * @param Closure              $measure Runs one aggregation with the caller's rights and answers its single value.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, metric: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function metricData(array $section, ReportSectionScope $scope, Closure $measure): array {
		$value = $this->metricValue(section: $section, scope: $scope, measure: $measure);
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		if ($value !== null) {
			$value = round($value, $decimals);
		}

		$metric = self::metricBlock(section: $section, value: $value, decimals: $decimals);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end metricData()

	/**
	 * The unrounded value of a calculated metric's expression.
	 *
	 * @param array<string, mixed> $section The section, for its expression.
	 * @param ReportSectionScope   $scope   Where it counts, the period filter and the rendered sections.
	 * @param Closure              $measure Runs one aggregation with the caller's rights and answers its single value.
	 *
	 * @return float|null The value, or null when the expression has none.
	 */
	private function metricValue(array $section, ReportSectionScope $scope, Closure $measure): ?float {
		return self::expressionOf(section: $section)->evaluate(
			aggregate: function (string $metric, ?string $field, array $extra, array $dates) use ($scope, $measure): int|float|null {
				if (in_array($metric, self::SET_COUNT_METRICS, true) === true) {
					return $scope->setCount(key: (string)$field, metric: $metric);
				}

				if (in_array($metric, self::OBJECT_METRICS, true) === true) {
					return $scope->objectMetric(reader: $this->objects, metric: $metric, args: $dates);
				}

				return $measure(['metric' => $metric, 'field' => $field, 'filter' => $scope->filterWith(extra: $extra)]);
			}
		);
	}//end metricValue()

	/**
	 * The expression of a calculated metric section; a section without one has an empty expression.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return ReportMetricExpression The parsed expression.
	 */
	private static function expressionOf(array $section): ReportMetricExpression {
		return new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
	}//end expressionOf()

	/**
	 * The metric block of a calculated metric: value, decimals, unit, level and thresholds.
	 *
	 * @param array<string, mixed> $section  The section, for its unit and thresholds.
	 * @param int|float|null       $value    The rounded value.
	 * @param int                  $decimals The decimals it was rounded to.
	 *
	 * @return array<string, mixed> The block.
	 */
	private static function metricBlock(array $section, int|float|null $value, int $decimals): array {
		$thresholds = ReportMetricLevel::thresholds(thresholds: ($section['thresholds'] ?? []));
		return [
			'value' => $value,
			'decimals' => $decimals,
			'unit' => (string)($section['unit'] ?? ''),
			'level' => ReportMetricLevel::levelOf(value: $value, thresholds: $thresholds),
			'thresholds' => $thresholds,
		];
	}//end metricBlock()
}//end class
