<?php

/**
 * OpenRegister ReportRowSections
 *
 * The report sections that read objects row by row.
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

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The report sections that read objects row by row: a metric or grouped section
 * with a `condition`, a `classify` section and a `rows` section.
 *
 * A condition can compare two fields or a field with `TODAY`, which the
 * aggregation query cannot express, so these sections read the objects through
 * the row reader, which applies the reading user's rights.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportRowSections {

	/**
	 * Constructor.
	 *
	 * @param ReportSectionQuery        $sections Answers every other section.
	 * @param ReportConditionCount|null $counts   Counts, labels and lists the objects with the caller's rights; without it these sections are refused.
	 */
	public function __construct(
		private readonly ReportSectionQuery $sections,
		private readonly ?ReportConditionCount $counts = null,
	) {
	}//end __construct()

	/**
	 * Whether a section is one of these: classify, rows, or a metric or grouped section with a condition.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function handles(array $section): bool {
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'classify' || $type === 'rows') {
			return true;
		}

		return is_string($section['condition'] ?? null) === true && ($type === 'metric' || $type === 'grouped');
	}//end handles()

	/**
	 * Parse a section's condition, rules, columns or metric expression, so a typo is refused before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When one of them is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertConfig(array $section): void {
		if (is_string($section['condition'] ?? null) === true) {
			new ReportCondition(condition: $section['condition']);
		}

		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'classify') {
			new ReportClassifier(section: $section);
		}

		if ($type === 'rows') {
			new ReportRowList(section: $section);
		}

		ReportMetricLevel::assertMetricSection(section: $section);
	}//end assertConfig()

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
		$this->sections->assertGrouped(section: $section, index: $index);
	}//end assertGrouped()

	/**
	 * The render date `TODAY` reads, in the instance time zone; now in UTC without a counter.
	 *
	 * @return DateTimeImmutable
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function today(): DateTimeImmutable {
		if ($this->counts === null) {
			return new DateTimeImmutable('now');
		}

		return $this->counts->today();
	}//end today()

	/**
	 * The read scope of one section over a period, on the render date.
	 *
	 * @param ReportSectionSource $source The section's data source.
	 * @param ReportPeriod        $period The period.
	 *
	 * @return ReportReadScope
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function scopeFor(ReportSectionSource $source, ReportPeriod $period): ReportReadScope {
		return $period->readWindow(today: $this->today())->scopeFor(source: $source);
	}//end scopeFor()

	/**
	 * The data of any section: these sections here, every other one by the section query.
	 *
	 * @param ReportReadScope      $scope   Where the section reads, its period and the render date.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the section is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(ReportReadScope $scope, array $section): array {
		if (self::handles(section: $section) === false) {
			return $this->sections->data(source: $scope->source, section: $section, period: $scope->period(), sets: $scope->sets());
		}

		if ($this->counts === null) {
			throw new InvalidArgumentException('Conditions, classify and rows sections are not available here');
		}

		return match ((string)($section['type'] ?? 'grouped')) {
			'rows' => $this->rowsData(section: $section, scope: $scope),
			'classify' => $this->classifyData(section: $section, scope: $scope),
			default => $this->conditionOrMetricsData(section: $section, scope: $scope),
		};
	}//end data()

	/**
	 * A metric or grouped section with a condition: its metrics table when it lists metrics, else its counts.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportReadScope      $scope   Where and when the section reads.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the condition or the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function conditionOrMetricsData(array $section, ReportReadScope $scope): array {
		if (self::isGroupedWithMetrics(section: $section) === true) {
			return $this->metricsData(section: $section, scope: $scope);
		}

		return $this->conditionData(section: $section, scope: $scope);
	}//end conditionOrMetricsData()

	/**
	 * Whether a section is grouped, has a condition and lists its `metrics`.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return boolean
	 */
	private static function isGroupedWithMetrics(array $section): bool {
		$hasCondition = is_string($section['condition'] ?? null) === true;

		return (string)($section['type'] ?? 'grouped') === 'grouped' && isset($section['metrics']) === true && $hasCondition === true;
	}//end isGroupedWithMetrics()

	/**
	 * A grouped section with a condition and a metrics list: the metrics over the objects that meet the condition.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportReadScope      $scope   Where and when the section reads.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the condition or the metrics are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function metricsData(array $section, ReportReadScope $scope): array {
		$condition = new ReportCondition(condition: (string)$section['condition']);
		$ids       = $this->counts->matchingIds(scope: $scope, condition: $condition);
		unset($section['condition']);

		$source = $scope->source->onlyObjects(uuids: $ids);

		return $this->sections->data(source: $source, section: $section, period: $scope->period(), sets: $scope->sets());
	}//end metricsData()

	/**
	 * A metric or grouped section that counts only the objects meeting its `condition`.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportReadScope      $scope   Where and when the section counts.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the condition is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function conditionData(array $section, ReportReadScope $scope): array {
		$condition = new ReportCondition(condition: (string)$section['condition']);
		if ((string)$section['type'] === 'metric') {
			return self::metricData(section: $section, value: $this->counts->count(scope: $scope, condition: $condition));
		}

		$groupBy = (string)($section['groupBy'] ?? '');
		$counts = $this->counts->groupCounts(scope: $scope->groupedBy(groupBy: $groupBy), condition: $condition);
		$groups = [];
		foreach ($counts as $key => $count) {
			$groups[] = ['key' => (string)$key, 'value' => $count];
		}

		return ['groups' => (new ReportSectionRows())->countsShaped(groups: $groups, section: $section)];
	}//end conditionData()

	/**
	 * A metric section's data for a counted value: one group, and the metric with its level.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param integer              $value   The number of objects meeting the condition.
	 *
	 * @return array<string, mixed>
	 */
	private static function metricData(array $section, int $value): array {
		$metric = (new ReportSectionRows())->metricBlock(section: $section, value: $value, decimals: 0);

		return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
	}//end metricData()

	/**
	 * A `classify` section: the label counts, per group when it names a `groupBy`.
	 *
	 * The table carries a count and a percentage per label; `groups` carries the
	 * label totals, for a chart.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportReadScope      $scope   Where and when the section counts.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the rules are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function classifyData(array $section, ReportReadScope $scope): array {
		$classifier = new ReportClassifier(section: $section);
		$groupBy = null;
		if (is_string($section['groupBy'] ?? null) === true && $section['groupBy'] !== '') {
			$groupBy = $section['groupBy'];
		}

		$counts = $this->counts->labelCounts(scope: $scope->groupedBy(groupBy: $groupBy), classifier: $classifier);
		$groups = [];
		foreach ($classifier->labels() as $label) {
			$groups[] = ['key' => $label, 'value' => array_sum(array_column($counts, $label))];
		}

		return ['groups' => $groups, 'table' => $classifier->table(counts: $counts, groupBy: $groupBy)];
	}//end classifyData()

	/**
	 * A `rows` section: the objects as a table with the chosen columns.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportReadScope      $scope   Where and when the section reads.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the columns are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function rowsData(array $section, ReportReadScope $scope): array {
		$list = new ReportRowList(section: $section);

		return ['table' => $this->counts->rowTable(scope: $scope, list: $list)];
	}//end rowsData()
}//end class
