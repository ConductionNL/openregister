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
use DateTimeImmutable;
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
	 * @param ReportConditionCount|null     $conditions Counts a section's `condition`; without it a condition is refused.
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly ?ReportDateDifference $dates = null,
		private readonly ?ReportConditionCount $conditions = null,
	) {
	}//end __construct()

	/**
	 * A section's data by its type, as `{groups: [{key, value}]}`.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period.
	 * @param DateTimeImmutable|null $today The render date `TODAY` reads, resolved once per render; now when not given.
	 *
	 * @return array{groups: array<int, array<string, mixed>>}
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the section's schema.
	 * @throws \RuntimeException When the section's register or schema does not exist.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(ReportSectionSource $source, array $section, ReportPeriod $period, ?DateTimeImmutable $today = null): array {
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'series') {
			return ['groups' => $this->seriesGroups(source: $source, section: $section, period: $period)];
		}

		$filter = $period->narrow(filter: $source->filter, field: $source->dateField);
		if ($type === 'rows') {
			return $this->rowsData(source: $source, section: $section, filter: $filter, today: ($today ?? new DateTimeImmutable('now')));
		}

		if ($type === 'classify') {
			return $this->classifyData(source: $source, section: $section, filter: $filter, today: ($today ?? new DateTimeImmutable('now')));
		}

		if (is_string($section['condition'] ?? null) === true && ($type === 'metric' || $type === 'grouped')) {
			return $this->conditionData(source: $source, section: $section, filter: $filter, today: ($today ?? new DateTimeImmutable('now')));
		}

		if ($type === 'metric') {
			return $this->metricData(source: $source, section: $section, filter: $filter);
		}

		return ['groups' => $this->aggregateGroups(source: $source, section: $section, filter: $filter)];
	}//end data()

	/**
	 * A metric or grouped section that counts only the objects meeting its `condition`.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param DateTimeImmutable    $today   The render date.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the condition is malformed or cannot be counted here.
	 *
	 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
	 */
	private function conditionData(ReportSectionSource $source, array $section, array $filter, DateTimeImmutable $today): array {
		if ($this->conditions === null) {
			throw new InvalidArgumentException('A section condition is not available here');
		}

		$condition = new ReportCondition(condition: (string)$section['condition']);
		if ((string)$section['type'] === 'metric') {
			$value = $this->conditions->count(source: $source, filter: $filter, condition: $condition, today: $today);
			$metric = self::metricBlock(section: $section, value: $value, decimals: 0);

			return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
		}

		$groupBy = (string)($section['groupBy'] ?? '');
		$counts = $this->conditions->groupCounts(source: $source, filter: $filter, condition: $condition, groupBy: $groupBy, today: $today);
		$groups = [];
		foreach ($counts as $key => $count) {
			$groups[] = ['key' => (string)$key, 'value' => $count];
		}

		return ['groups' => (new ReportSectionRows())->withListedRows(groups: $groups, rows: ($section['rows'] ?? []))];
	}//end conditionData()

	/**
	 * A `classify` section: the label counts, per group when it names a `groupBy`.
	 *
	 * The table carries a count and a percentage per label; `groups` carries the
	 * label totals, for a chart.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param DateTimeImmutable    $today   The render date.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the rules are malformed or cannot be counted here.
	 *
	 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
	 */
	private function classifyData(ReportSectionSource $source, array $section, array $filter, DateTimeImmutable $today): array {
		if ($this->conditions === null) {
			throw new InvalidArgumentException('A classify section is not available here');
		}

		$classifier = new ReportClassifier(section: $section);
		$groupBy = null;
		if (is_string($section['groupBy'] ?? null) === true && $section['groupBy'] !== '') {
			$groupBy = $section['groupBy'];
		}

		$counts = $this->conditions->labelCounts(source: $source, filter: $filter, classifier: $classifier, groupBy: $groupBy, today: $today);
		$groups = [];
		foreach ($classifier->labels() as $label) {
			$groups[] = ['key' => $label, 'value' => array_sum(array_column($counts, $label))];
		}

		return ['groups' => $groups, 'table' => $classifier->table(counts: $counts, groupBy: $groupBy)];
	}//end classifyData()

	/**
	 * A `rows` section: the objects as a table with the chosen columns.
	 *
	 * @param ReportSectionSource  $source  Where the section reads.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param DateTimeImmutable    $today   The render date.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the columns are malformed or cannot be read here.
	 *
	 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
	 */
	private function rowsData(ReportSectionSource $source, array $section, array $filter, DateTimeImmutable $today): array {
		if ($this->conditions === null) {
			throw new InvalidArgumentException('A rows section is not available here');
		}

		$list = new ReportRowList(section: $section);

		return ['table' => $this->conditions->rowTable(source: $source, filter: $filter, list: $list, today: $today)];
	}//end rowsData()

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
		$value = $this->metricValue(source: $source, section: $section, filter: $filter);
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
