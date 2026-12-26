<?php

/**
 * One section of a report template, counted over a period.
 *
 * `total` is one number, `grouped` a metric per value of `groupBy` with every
 * listed row present (0 included), `series` a count per bucket of the date
 * property with every bucket present. Each runs with the caller's rights.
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

use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use InvalidArgumentException;

/**
 * Runs one template section with the caller's rights and shapes its groups.
 */
class ReportSectionQuery {
	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation runner (the caller's rights) and the series validator.
	 * @param ReportDateDifference|null     $dates    Answers DATEDIFF in a calculated metric; without it DATEDIFF is refused.
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly ?ReportDateDifference $dates = null,
	) {
	}//end __construct()

	/**
	 * A section's data by its type, as `{groups: [{key, value}]}`.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>}
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the section's schema.
	 * @throws \RuntimeException When the section's register or schema does not exist.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(ReportSectionSource $source, array $section, ReportPeriod $period): array {
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'series') {
			return ['groups' => $this->seriesGroups(source: $source, section: $section, period: $period)];
		}

		$filter = $period->narrow(filter: $source->filter, field: $source->dateField);
		if ($type === 'metric') {
			return $this->metricData(source: $source, section: $section, filter: $filter);
		}

		return ['groups' => $this->aggregateGroups(source: $source, section: $section, filter: $filter)];
	}//end data()

	/**
	 * A total or grouped section: one total row, or a row per group with the listed rows kept.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 */
	private function aggregateGroups(ReportSectionSource $source, array $section, array $filter): array {
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$field = $this->metricField(section: $section, metric: $metric);
		if ((string)($section['type'] ?? 'grouped') === 'total') {
			$result = $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: $filter, layout: null));
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => $this->scalar(result: $result)]];
		}

		$layout = new AggregationLayout(groupBy: ['field' => (string)$section['groupBy']]);
		$groups = ($this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: $filter, layout: $layout))['groups'] ?? []);

		return (new ReportSectionRows())->withListedRows(groups: $groups, rows: ($section['rows'] ?? []));
	}//end aggregateGroups()

	/**
	 * A calculated metric: the expression's value over the period, rounded, with its level.
	 *
	 * Every aggregation in the expression runs with the caller's rights over the
	 * section's source and period, narrowed further by its own condition.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, metric: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function metricData(ReportSectionSource $source, array $section, array $filter): array {
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		if (is_string($section['groupBy'] ?? null) === true) {
			return $this->metricGroups(source: $source, section: $section, filter: $filter, decimals: $decimals);
		}

		$value = $this->metricValue(source: $source, section: $section, filter: $filter);
		if ($value !== null) {
			$value = round($value, $decimals);
		}

		$metric = self::metricBlock(section: $section, value: $value, decimals: $decimals);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end metricData()

	/**
	 * A calculated metric per group: the expression evaluated once for every
	 * value of `groupBy`, each aggregation in it grouped on that field.
	 *
	 * Every aggregation runs once, grouped; a group an aggregation has no row
	 * for counts as 0 there, so `COUNT(status='won') / COUNT(*)` is 0 for a
	 * group without wins and empty (null) for a group with no rows at all.
	 * DATEDIFF has no grouped form and is refused here.
	 *
	 * @param ReportSectionSource  $source   Where the section counts.
	 * @param array<string, mixed> $section  The section, for its expression and `groupBy`.
	 * @param array<string, mixed> $filter   The source filter, narrowed to the period.
	 * @param int                  $decimals The decimals to round to.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, metric: array<string, mixed>}
	 *
	 * @throws InvalidArgumentException When the expression uses DATEDIFF.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function metricGroups(ReportSectionSource $source, array $section, array $filter, int $decimals): array {
		$expression = new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
		$layout = new AggregationLayout(groupBy: ['field' => (string)$section['groupBy']]);
		$answers = [];
		$keys = [];
		$collect = function (string $metric, ?string $field, array $extra) use ($source, $filter, $layout, &$answers, &$keys): int {
			if ($metric === ReportMetricExpression::DATEDIFF) {
				throw new InvalidArgumentException('DATEDIFF cannot be grouped; leave out groupBy');
			}

			$signature = json_encode([$metric, $field, $extra]);
			if (array_key_exists($signature, $answers) === false) {
				$run = $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: array_merge($filter, $extra), layout: $layout));
				$answers[$signature] = self::byKey(groups: ($run['groups'] ?? []));
				$keys = array_merge($keys, array_keys($answers[$signature]));
			}

			return 0;
		};
		$expression->evaluate(aggregate: $collect);

		$groups = [];
		foreach (array_values(array_unique(array_map('strval', $keys))) as $key) {
			$value = $expression->evaluate(
				aggregate: static function (string $metric, ?string $field, array $extra) use ($answers, $key): int|float {
					return ($answers[json_encode([$metric, $field, $extra])][$key] ?? 0);
				}
			);
			if ($value !== null) {
				$value = round($value, $decimals);
			}

			$groups[] = ['key' => $key, 'value' => $value];
		}

		return ['groups' => $groups, 'metric' => self::metricBlock(section: $section, value: null, decimals: $decimals)];
	}//end metricGroups()

	/**
	 * The values of a grouped run by their group key.
	 *
	 * @param mixed $groups The run's groups, `[{key, value|count}]`.
	 *
	 * @return array<string, int|float>
	 */
	private static function byKey(mixed $groups): array {
		$byKey = [];
		if (is_array($groups) === false) {
			return $byKey;
		}

		foreach ($groups as $group) {
			if (is_array($group) === false) {
				continue;
			}

			$value = ($group['value'] ?? $group['count'] ?? 0);
			if (is_int($value) === false) {
				$value = (float)$value;
			}

			$byKey[(string)($group['key'] ?? '')] = $value;
		}

		return $byKey;
	}//end byKey()

	/**
	 * The unrounded value of a calculated metric's expression.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section, for its expression.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return float|null The value, or null when the expression has none.
	 */
	private function metricValue(ReportSectionSource $source, array $section, array $filter): ?float {
		$expression = new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
		return $expression->evaluate(
			aggregate: function (string $metric, ?string $field, array $extra, array $dates) use ($source, $filter): int|float|null {
				if ($metric === ReportMetricExpression::DATEDIFF) {
					return $this->dateDifference(source: $source, filter: $filter, dates: $dates);
				}

				return $this->scalar(
					result: $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: array_merge($filter, $extra), layout: null))
				);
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

	/**
	 * A series section: one labelled bucket per interval of the period, none missing.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seriesGroups(ReportSectionSource $source, array $section, ReportPeriod $period): array {
		$gap = strtolower((string)($section['interval'] ?? 'month'));
		$range = ['from' => $period->from, 'to' => $period->exclusiveEnd()];
		$query = $this->seriesQuery(source: $source, gap: $gap, range: $range);

		return $period->labelledSeries(groups: ($this->run(source: $source, query: $query)['groups'] ?? []), gap: $gap);
	}//end seriesGroups()

	/**
	 * The validated count-per-interval query of a series section.
	 *
	 * @param ReportSectionSource               $source Where the section counts.
	 * @param string                            $gap    The interval.
	 * @param array{from: mixed, to: mixed}     $range  The period, its end exclusive.
	 *
	 * @return AggregationQuery The query.
	 */
	private function seriesQuery(ReportSectionSource $source, string $gap, array $range): AggregationQuery {
		return $this->services->validator->validate(
			input: [
				'field' => $source->dateField,
				'interval' => $gap,
				'from' => $range['from'],
				'to' => $range['to'],
				'metric' => AggregationQuery::METRIC_COUNT,
				'metricField' => null,
				'filter' => $source->filter,
				'cumulative' => false,
			],
			schema: $this->services->runner->findSchema(schemaRef: $source->schema, registerRef: $source->register)
		);
	}//end seriesQuery()

	/**
	 * The validated query of a total or grouped section.
	 *
	 * @param string                 $metric The metric.
	 * @param string|null            $field  The field it reads, null for count.
	 * @param array<string, mixed>   $filter The filter map.
	 * @param AggregationLayout|null $layout The grouping, null for one number.
	 *
	 * @return AggregationQuery
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery::create() is the engine's fail-fast static
	 *   factory (mirrors AggregationRunner's own usage); no instance alternative exists.
	 */
	private function query(string $metric, ?string $field, array $filter, ?AggregationLayout $layout): AggregationQuery {
		return AggregationQuery::create(metric: $metric, field: $field, filter: $filter, layout: $layout);
	}//end query()

	/**
	 * The field a metric reads; count reads none.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $metric  The metric.
	 *
	 * @return string|null
	 */
	private function metricField(array $section, string $metric): ?string {
		if ($metric === AggregationQuery::METRIC_COUNT || is_string($section['field'] ?? null) === false) {
			return null;
		}

		return $section['field'];
	}//end metricField()

	/**
	 * Run a section's query with the caller's rights.
	 *
	 * @param ReportSectionSource $source Where the section counts.
	 * @param AggregationQuery    $query  The query.
	 *
	 * @return array<string, mixed> The runner's envelope.
	 */
	private function run(ReportSectionSource $source, AggregationQuery $query): array {
		return $this->services->runner->runAdhocByRef(registerRef: $source->register, schemaRef: $source->schema, query: $query);
	}//end run()

	/**
	 * The single value of an ungrouped run.
	 *
	 * @param array<string, mixed> $result The runner's envelope.
	 *
	 * @return int|float
	 */
	private function scalar(array $result): int|float {
		$value = ($result['value'] ?? $result['count'] ?? 0);
		if (is_int($value) === true || is_float($value) === true) {
			return $value;
		}

		return (float)$value;
	}//end scalar()
}//end class
