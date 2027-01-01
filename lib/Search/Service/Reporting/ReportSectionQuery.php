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
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use InvalidArgumentException;

/**
 * Runs one template section with the caller's rights and shapes its groups.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The dispatcher over every section type; each type brings
 *   its own collaborator (dates, current-value match, relation groups) and its work lives in that class.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportSectionQuery {
	/**
	 * The calculated-metric calls answered per object rather than by the aggregation runner.
	 *
	 * @var array<int, string>
	 */
	private const OBJECT_METRICS = [
		ReportMetricExpression::DATEDIFF,
		ReportMetricExpression::SUMPRODUCT,
		ReportMetricExpression::SUMEXPR,
		ReportMetricExpression::PERCENTILE,
	];

	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation runner (the caller's rights) and the series validator.
	 * @param ReportObjectMetrics|null      $objects  Answers DATEDIFF, SUMPRODUCT, SUMEXPR and status history sections; without it they are refused.
	 * @param ReportSectionReaders|null     $readers  Counts through a related object (`currentValue`, a relation path) or across
	 *                                                the whole instance (`scope: instance`); a reader left out refuses its sections.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly ?ReportObjectMetrics $objects = null,
		private readonly ?ReportSectionReaders $readers = null,
	) {
	}//end __construct()

	/**
	 * A section's data by its type, as `{groups: [{key, value}]}`.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period.
	 * @param array<string, array{within: int, groups: int}> $sets The rendered sections a calculated metric may name with WITHIN and GROUPS, by key.
	 *
	 * @return array{groups: array<int, array<string, mixed>>}
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the section's schema.
	 * @throws \RuntimeException When the section's register or schema does not exist.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationRowFilter::split() is a pure parse of the filter keys.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(ReportSectionSource $source, array $section, ReportPeriod $period, array $sets=[]): array {
		(new ReportInstanceRoute())->runner(instance: $this->readers?->instance, source: $source)?->assertCountable(source: $source, section: $section);
		$this->assertConditionFields(source: $source, section: $section);
		$answered = $this->answeredByReader(source: $source, call: ['section' => $section, 'period' => $period]);
		if ($answered !== null) {
			return $answered;
		}

		$filter = $period->narrow(filter: $source->filter, field: $source->dateField);
		$source = $source->inPeriod(period: $period);
		if (($section['metric'] ?? null) === ReportMetricExpression::SUMEXPR) {
			return $this->objectSection(request: ['source' => $source, 'section' => $section, 'filter' => $filter]);
		}

		return $this->periodData(source: $source, section: $section, filter: $filter, sets: $sets);
	}//end data()

	/**
	 * The data of a section answered by its own reader: status history, a relation-path filter or date, or a series.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, period}`: the section and the period.
	 *
	 * @return array<string, mixed>|null The data, or null when the section is counted through the period-narrowed filter.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationRowFilter::split() is a pure parse of the filter keys.
	 *
	 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md#requirement-a-section-filters-and-dates-its-rows-through-a-relation-path
	 */
	private function answeredByReader(ReportSectionSource $source, array $call): ?array {
		if ($source->statusField !== null) {
			return ['groups' => $this->statusHistoryGroups(source: $source, section: $call['section'], period: $call['period'])];
		}

		$rows = ReportRelationRowFilter::split(filter: $source->filter, dateField: $source->dateField);
		if ($rows->readsRelations() === true) {
			$filtered = new ReportRelationFilteredSection(groups: ($this->readers ?? new ReportSectionReaders())->related()->groups());
			return $filtered->data(source: $source, call: $call + ['rows' => $rows]);
		}

		if ((string)($call['section']['type'] ?? 'grouped') === 'series') {
			$series = new ReportSeriesSection(services: $this->services, run: $this->run(...));
			return ['groups' => $series->groups(source: $source, call: $call)];
		}

		return null;
	}//end answeredByReader()

	/**
	 * A metric, pivot, total or grouped section over the period-narrowed filter.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param array<string, array{within: int, groups: int}> $sets The rendered sections, by key.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function periodData(ReportSectionSource $source, array $section, array $filter, array $sets): array {
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'metric') {
			return $this->metricData(source: $source, section: $section, filter: $filter, sets: $sets);
		}

		if ($type === 'grouped' && is_string($section['columnBy'] ?? null) === true) {
			return $this->pivotData(request: ['source' => $source, 'section' => $section, 'filter' => $filter]);
		}

		$listed = $this->metricListData(request: ['source' => $source, 'section' => $section, 'filter' => $filter]);
		if ($listed !== null) {
			return $listed;
		}

		return ['groups' => $this->aggregateGroups(source: $source, section: $section, filter: $filter)];
	}//end periodData()

	/**
	 * The grouped-section reader of a source, run and read with the caller's rights.
	 *
	 * Its calculated columns read the SUMPRODUCT per group through the per-object reader;
	 * without one wired, they have no products.
	 *
	 * @param ReportSectionSource $source Where the section counts.
	 *
	 * @return ReportGroupedSection
	 */
	private function groupedSection(ReportSectionSource $source): ReportGroupedSection {
		$objects  = $this->objects;
		$products = null;
		if ($objects !== null) {
			$products = static fn (array $factors, array $filter, string $groupBy): array => $objects->productsByGroup(
				source: $source,
				call: ['filter' => $filter, 'args' => ['factors' => $factors], 'groupBy' => $groupBy]
			);
		}

		return new ReportGroupedSection(
			run: fn (AggregationQuery $query): array => $this->run(source: $source, query: $query),
			products: $products
		);
	}//end groupedSection()

	/**
	 * A grouped or total section that lists metrics, with its table; null for any other section.
	 *
	 * @param array{source: ReportSectionSource, section: array<string, mixed>, filter: array<string, mixed>} $request Where it counts, the
	 *                                                                                                                 section and the source
	 *                                                                                                                 filter, narrowed to the period.
	 *
	 * @return array<string, mixed>|null
	 */
	private function metricListData(array $request): ?array {
		$grouped = $this->groupedSection(source: $request['source']);
		if ($grouped->applies(section: $request['section']) === true) {
			return $grouped->data(section: $request['section'], filter: $request['filter']);
		}

		$total = $this->totalSection(source: $request['source']);
		if ($total->applies(section: $request['section']) === true) {
			return $total->data(section: $request['section'], filter: $request['filter']);
		}

		return null;
	}//end metricListData()

	/**
	 * The total-section reader of a source, run with the caller's rights.
	 *
	 * @param ReportSectionSource $source Where the section counts.
	 *
	 * @return ReportTotalSection
	 */
	private function totalSection(ReportSectionSource $source): ReportTotalSection {
		return new ReportTotalSection(run: fn (AggregationQuery $query): array => $this->run(source: $source, query: $query));
	}//end totalSection()

	/**
	 * A pivot section: through the relation reader when its rows group by a relation path, else through the runner.
	 *
	 * @param array<string, mixed> $request `{source, section, filter}`: where it counts, the section with a `columnBy`,
	 *                                      and the filter.
	 *
	 * @return array<string, mixed> `{groups, pivot, table}`, as ReportPivotSection gives it.
	 *
	 * @throws InvalidArgumentException When the section's metric is refused.
	 *
	 * @spec openspec/changes/report-relation-path-sums/specs/rapportage-bi-export/spec.md
	 */
	private function pivotData(array $request): array {
		$section = $request['section'];
		$related = ($this->readers ?? new ReportSectionReaders())->related();
		if ($related->groupsRelation(source: $request['source'], groupBy: (string)($section['groupBy'] ?? '')) === false) {
			return (new ReportSectionRows())->pivot(request: $request + ['run' => $this->run(...)]);
		}

		$pivot = $related->groups()->pivot(source: $request['source'], call: ['section' => $section, 'filter' => $request['filter']]);

		return ['groups' => $pivot['rowTotals'], 'pivot' => $pivot, 'table' => (new ReportPivotTable())->table(section: $section, pivot: $pivot)];
	}//end pivotData()

	/**
	 * A section over a status history: transitions and the time spent before each.
	 *
	 * @param ReportSectionSource  $source  Where the section counts, with its status field.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period, which narrows the objects on the date field.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @throws InvalidArgumentException When no status history reader is wired or the section cannot be answered.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function statusHistoryGroups(ReportSectionSource $source, array $section, ReportPeriod $period): array {
		if ($this->objects === null) {
			throw new InvalidArgumentException('A status history section is not available here');
		}

		return $this->objects->statusHistory(span: new ReportSectionSpan(source: $source, period: $period), section: $section);
	}//end statusHistoryGroups()

	/**
	 * Refuse an expression whose condition reads a field the section's schema does not have, before any object is read.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a condition names a field the schema lacks.
	 *
	 * @spec openspec/changes/report-grouped-calculated-columns/specs/rapportage-bi-export/spec.md
	 */
	private function assertConditionFields(ReportSectionSource $source, array $section): void {
		$fields = self::conditionFieldsOf(section: $section);
		if ($fields === [] || $source->schema === '') {
			return;
		}

		$properties = $this->services->runner->findSchema(schemaRef: $source->schema, registerRef: $source->register)->getProperties();
		foreach ($fields as $field) {
			self::assertKnownField(field: $field, properties: $properties);
		}
	}//end assertConditionFields()

	/**
	 * The fields the conditions of a section's expression and calculated columns read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, string>
	 */
	private static function conditionFieldsOf(array $section): array {
		$fields = [];
		foreach (array_merge([(string)($section['expression'] ?? '')], self::columnExpressions(section: $section)) as $text) {
			$fields = array_merge($fields, self::fieldsOfText(text: $text));
		}

		return array_values(array_unique($fields));
	}//end conditionFieldsOf()

	/**
	 * The condition fields of one expression text; none for an empty text or another grammar.
	 *
	 * @param string $text The expression.
	 *
	 * @return array<int, string>
	 */
	private static function fieldsOfText(string $text): array {
		if ($text === '') {
			return [];
		}

		try {
			return (new ReportMetricExpression(expression: $text))->conditionFields();
		} catch (InvalidArgumentException) {
			// Not this grammar (a per-object SUMEXPR expression); its own reader refuses it when malformed.
			return [];
		}
	}//end fieldsOfText()

	/**
	 * Refuse a condition field whose first segment is not a schema property; `@self.` metadata is never refused.
	 *
	 * @param string               $field      The condition field, possibly a dotted path.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the property is missing.
	 */
	private static function assertKnownField(string $field, array $properties): void {
		$name = explode('.', $field)[0];
		if ($name !== '@self' && isset($properties[$name]) === false) {
			throw new InvalidArgumentException(sprintf('A condition reads "%s", which the schema does not have', $field));
		}
	}//end assertKnownField()

	/**
	 * The expressions of a grouped section's calculated columns.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, string>
	 */
	private static function columnExpressions(array $section): array {
		$texts = [];
		foreach ((array)($section['metrics'] ?? []) as $entry) {
			if (is_array($entry) === true && is_string($entry['expression'] ?? null) === true) {
				$texts[] = $entry['expression'];
			}
		}

		return $texts;
	}//end columnExpressions()

	/**
	 * Refuse a grouped section whose grouping, metric list or ordering options are malformed, before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the grouping, the metrics or an ordering option is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertGrouped(array $section, int|string $index): void {
		$grouped = new ReportGroupedSection(run: static fn (): array => []);
		if ($grouped->applies(section: $section) === true) {
			$grouped->assertValid(section: $section);
		}

		(new ReportSectionRows())->assertRanking(section: $section, index: $index);
	}//end assertGrouped()

	/**
	 * A total, grouped or histogram section: one total row, a row per group with the listed rows kept
	 * and then ordered and cut after `limit` as the section asks, or a row per bucket.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function aggregateGroups(ReportSectionSource $source, array $section, array $filter): array {
		if ((string)($section['type'] ?? 'grouped') === 'histogram') {
			return $this->rowReader()->histogram(source: $source, read: ['filter' => $filter, 'value' => $section]);
		}

		if (isset($section['currentValue']) === true) {
			$rule = new ReportCurrentValueRule(declaration: $section['currentValue'], context: ['section' => $section, 'filter' => $filter]);
			return $this->currentValueGroups(source: $source, rule: $rule);
		}

		return $this->runnerGroups(source: $source, read: ['section' => $section, 'filter' => $filter]);
	}//end aggregateGroups()

	/**
	 * A total or grouped section from the aggregation runner: one total row, or a row per group with the listed rows kept,
	 * then ordered and cut after `limit` as the section asks.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{section, filter}`: the section, and the source filter narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function runnerGroups(ReportSectionSource $source, array $read): array {
		$section = (array)($read['section'] ?? []);
		$filter = (array)($read['filter'] ?? []);
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		$field = $this->metricField(section: $section, metric: $metric);
		if ((string)($section['type'] ?? 'grouped') === 'total') {
			$result = $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: $filter, groupBy: null));
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => $this->scalar(result: $result)]];
		}

		$groups = $this->groupedBy(source: $source, call: ['section' => $section, 'metric' => $metric, 'field' => $field, 'filter' => $filter]);

		return (new ReportSectionRows())->shaped(groups: $groups, section: $section);
	}//end runnerGroups()

	/**
	 * The groups of a grouped section: per value of its field, or of its relation path.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, metric, field, filter}`, the filter narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function groupedBy(ReportSectionSource $source, array $call): array {
		$groupBy = (string)$call['section']['groupBy'];
		$related = ($this->readers ?? new ReportSectionReaders())->related();
		if ($related->groupsRelation(source: $source, groupBy: $groupBy) === true) {
			return $related->groups()->groups(source: $source, call: ['section' => $call['section'], 'filter' => $call['filter']]);
		}

		$query = $this->query(metric: $call['metric'], field: $call['field'], filter: $call['filter'], groupBy: ['field' => $groupBy]);

		return ($this->run(source: $source, query: $query)['groups'] ?? []);
	}//end groupedBy()

	/**
	 * A total or grouped count over the rows that meet a related object's current value.
	 *
	 * Always a count of rows: a `metric` or `field` on the section is not read.
	 *
	 * @param ReportSectionSource    $source Where the section counts.
	 * @param ReportCurrentValueRule $rule   The section's `currentValue`, with the section and its filter.
	 *
	 * @return array<int, array<string, mixed>> The groups.
	 *
	 * @throws InvalidArgumentException When no reader is wired.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private function currentValueGroups(ReportSectionSource $source, ReportCurrentValueRule $rule): array {
		$related = ($this->readers ?? new ReportSectionReaders())->related();
		$rows = $related->current()->rows(source: $source, rule: $rule);
		$section = $rule->section();
		if ((string)($section['type'] ?? 'grouped') === 'total') {
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => count($rows)]];
		}

		$groups = self::counted(rows: $rows, groupBy: (string)$section['groupBy']);

		// The groups are counts whatever metric the section names, so the rest row sums them.
		return (new ReportSectionRows())->shaped(groups: $groups, section: ['metric' => AggregationQuery::METRIC_COUNT] + $section);
	}//end currentValueGroups()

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
	private static function counted(array $rows, string $groupBy): array {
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
	 * A calculated metric: the expression's value over the period, rounded, with its level.
	 *
	 * Every aggregation in the expression runs with the caller's rights over the
	 * section's source and period, narrowed further by its own condition.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param array<string, array{within: int, groups: int}> $sets The rendered sections, by key.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, metric: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function metricData(ReportSectionSource $source, array $section, array $filter, array $sets=[]): array {
		if (is_string($section['groupBy'] ?? null) === true) {
			return $this->metricGroups(source: $source, read: ['filter' => $filter, 'section' => $section]);
		}

		$value = $this->metricValue(source: $source, section: $section, filter: $filter, sets: $sets);
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		if ($value !== null) {
			$value = round($value, $decimals);
		}

		$metric = (new ReportSectionRows())->metricBlock(section: $section, value: $value, decimals: $decimals);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end metricData()

	/**
	 * A calculated metric per value of `groupBy`, each aggregation run once, grouped, with the caller's rights.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{filter, section}`: the filter narrowed to the period, and the section.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, metric: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function metricGroups(ReportSectionSource $source, array $read): array {
		$section = (array)($read['section'] ?? []);
		$run = fn (string $metric, ?string $field, array $extra, string $groupBy): array => (array)($this->run(
			source: $source,
			query: $this->query(
				metric: $metric,
				field: $field,
				filter: array_merge((array)($read['filter'] ?? []), $extra),
				groupBy: ['field' => $groupBy]
			)
		)['groups'] ?? []);
		$decimals = max(0, min(6, (int)($section['decimals'] ?? 1)));
		$groups = (new ReportMetricExpression(expression: (string)($section['expression'] ?? '')))->groupedValues(run: $run, section: $section);

		return ['groups' => $groups, 'metric' => (new ReportSectionRows())->metricBlock(section: $section, value: null, decimals: $decimals)];
	}//end metricGroups()

	/**
	 * The unrounded value of a calculated metric's expression.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section, for its expression.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 * @param array<string, array{within: int, groups: int}> $sets The rendered sections, by key.
	 *
	 * @return float|null The value, or null when the expression has none.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function metricValue(ReportSectionSource $source, array $section, array $filter, array $sets=[]): ?float {
		$expression = new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
		return $expression->evaluate(
			aggregate: function (string $metric, ?string $field, array $extra, array $dates, ?int $rank = null) use ($source, $filter, $sets): int|float|null {
				$value = ['field' => $field, 'dates' => $dates];
				$call = ['metric' => $metric, 'filter' => $filter, 'args' => $dates, 'value' => $value, 'rank' => $rank, 'period' => $source->period];
				return match (true) {
					in_array($metric, [ReportMetricExpression::WITHIN, ReportMetricExpression::GROUPS], true) => ($sets[(string)$field][$metric] ?? null),
					in_array($metric, self::OBJECT_METRICS, true) => $this->objectMetric(source: $source, call: $call),
					default => $this->scalar(
						result: $this->run(source: $source, query: $this->query(metric: $metric, field: $field, filter: array_merge($filter, $extra), groupBy: null))
					),
				};
			}
		);
	}//end metricValue()

	/**
	 * The per-object reader for histograms.
	 *
	 * @return ReportObjectMetrics
	 *
	 * @throws InvalidArgumentException When no per-object reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function rowReader(): ReportObjectMetrics {
		if ($this->objects === null) {
			throw new InvalidArgumentException('Per-object values are not available here');
		}

		return $this->objects;
	}//end rowReader()

	/**
	 * The DATEDIFF, SUMPRODUCT or SUMEXPR of a calculated metric, with the caller's rights.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{metric, filter, args}`: the call, the source filter narrowed to the period, and its arguments.
	 *
	 * @return float|null
	 *
	 * @throws \InvalidArgumentException When no per-object reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function objectMetric(ReportSectionSource $source, array $call): ?float {
		if ($this->objects === null) {
			throw new InvalidArgumentException(strtoupper($call['metric']).' is not available here');
		}

		return $this->objects->answer(source: $source, call: $call);
	}//end objectMetric()

	/**
	 * A total, grouped or pivot section whose metric is SUMEXPR, with the caller's rights.
	 *
	 * @param array<string, mixed> $request `{source, section, filter}`: the source in its period, the section and the period filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \InvalidArgumentException When no per-object reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function objectSection(array $request): array {
		$objects = ($this->objects ?? throw new InvalidArgumentException('SUMEXPR is not available here'));

		return $objects->section(request: $request);
	}//end objectSection()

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
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function query(string $metric, ?string $field, array $filter, ?array $groupBy): AggregationQuery {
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
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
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
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function run(ReportSectionSource $source, AggregationQuery $query): array {
		$instance = (new ReportInstanceRoute())->runner(instance: $this->readers?->instance, source: $source);

		return $instance?->run(query: $query)
			?? $this->services->runner->runAdhocByRef(registerRef: $source->register, schemaRef: $source->schema, query: $query);
	}//end run()

	/**
	 * The single value of an ungrouped run.
	 *
	 * @param array<string, mixed> $result The runner's envelope.
	 *
	 * @return int|float
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportTotalSection::scalarOf() is the one stateless reading of a runner's single value.
	 */
	private function scalar(array $result): int|float {
		return ReportTotalSection::scalarOf(result: $result);
	}//end scalar()
}//end class
