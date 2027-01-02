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

		$counted = (is_string($section['condition'] ?? null) === true || isset($section['difference']) === true);

		return $counted === true && ($type === 'metric' || $type === 'grouped');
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

		$this->assertConditionalShare(section: $section);
		$this->assertDifference(section: $section);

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
	 * Refuse `conditionalShare` on a section that cannot give each group its own counts.
	 *
	 * It needs a grouped section with a `condition`, and no `emptyLabel` or `limit`, which
	 * merge groups into rows that have no count of their own.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the option is set on a section that cannot take it.
	 *
	 * @spec openspec/changes/report-conditional-share/specs/rapportage-bi-export/spec.md
	 */
	private function assertConditionalShare(array $section): void {
		if (($section['conditionalShare'] ?? false) === false && isset($section['conditionalShare']) === false) {
			return;
		}

		$name = (string)($section['key'] ?? '');
		if (is_bool($section['conditionalShare']) === false) {
			throw new InvalidArgumentException(sprintf('Section "%s": conditionalShare is true or false', $name));
		}

		if ($section['conditionalShare'] === true) {
			self::assertShareable(section: $section, name: $name);
		}
	}//end assertConditionalShare()

	/**
	 * Refuse a section a conditional share cannot be given on.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $name    The section's key, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section is not grouped with a condition, or merges groups.
	 */
	private static function assertShareable(array $section, string $name): void {
		$grouped = ((string)($section['type'] ?? 'grouped') === 'grouped' && is_string($section['condition'] ?? null) === true);
		if ($grouped === false) {
			throw new InvalidArgumentException(sprintf('Section "%s": conditionalShare needs a grouped section with a condition', $name));
		}

		if (isset($section['emptyLabel']) === true || isset($section['limit']) === true) {
			throw new InvalidArgumentException(sprintf('Section "%s": conditionalShare cannot be combined with emptyLabel or limit', $name));
		}
	}//end assertShareable()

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
			default => $this->countedData(section: $section, scope: $scope),
		};
	}//end data()

	/**
	 * A metric or grouped section: a difference between two sources, or a condition count.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportReadScope      $scope   Where and when to read.
	 *
	 * @return array<string, mixed> The section data.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	private function countedData(array $section, ReportReadScope $scope): array {
		if (isset($section['difference']) === false) {
			return $this->conditionData(section: $section, scope: $scope);
		}

		$difference = new ReportDifference(declaration: $section['difference']);
		$condition  = null;
		if (is_string($section['condition'] ?? null) === true) {
			$condition = new ReportCondition(condition: $section['condition']);
		}

		if ((string)($section['type'] ?? 'grouped') === 'metric') {
			$missing = $this->counts->missingCounts(scope: $scope->groupedBy(groupBy: null), difference: $difference, condition: $condition);
			return self::metricData(section: $section, value: array_sum($missing));
		}

		$grouped = $scope->groupedBy(groupBy: (string)($section['groupBy'] ?? ''));
		$groups  = [];
		foreach ($this->counts->missingCounts(scope: $grouped, difference: $difference, condition: $condition) as $key => $count) {
			$groups[] = ['key' => (string)$key, 'value' => $count];
		}

		return ['groups' => (new ReportSectionRows())->countsShaped(groups: $groups, section: $section)];
	}//end countedData()

	/**
	 * Refuse a malformed `difference`, or one on a section that does not count.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the option cannot be used.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	private function assertDifference(array $section): void {
		if (isset($section['difference']) === false) {
			return;
		}

		$name = (string)($section['key'] ?? '');
		$type = (string)($section['type'] ?? 'grouped');
		if ($type !== 'metric' && $type !== 'grouped') {
			throw new InvalidArgumentException(sprintf('Section "%s": difference needs a metric or grouped section', $name));
		}

		if (($section['metric'] ?? 'count') !== 'count' || ($section['conditionalShare'] ?? false) === true) {
			throw new InvalidArgumentException(sprintf('Section "%s": difference counts members, so it takes no metric or conditionalShare', $name));
		}

		try {
			new ReportDifference(declaration: $section['difference']);
		} catch (InvalidArgumentException $error) {
			throw new InvalidArgumentException(sprintf('Section "%s": %s', $name, $error->getMessage()), 0, $error);
		}
	}//end assertDifference()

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

		return ['groups' => $this->groupedConditionData(section: $section, scope: $scope)];
	}//end conditionData()

	/**
	 * The groups of a grouped section with a condition, with the conditional share when asked.
	 *
	 * @param array<string, mixed> $section   The section.
	 * @param ReportReadScope      $scope     Where and when the section counts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function groupedConditionData(array $section, ReportReadScope $scope): array {
		$condition = new ReportCondition(condition: (string)$section['condition']);
		$grouped = $scope->groupedBy(groupBy: (string)($section['groupBy'] ?? ''));
		$groups  = [];
		foreach ($this->counts->groupCounts(scope: $grouped, condition: $condition) as $key => $count) {
			$groups[] = ['key' => (string)$key, 'value' => $count];
		}

		$shaped = (new ReportSectionRows())->countsShaped(groups: $groups, section: $section);
		if (($section['conditionalShare'] ?? false) !== true) {
			return $shaped;
		}

		return self::withConditionalShares(groups: $shaped, totals: $this->counts->groupTotals(scope: $grouped, condition: $condition));
	}//end groupedConditionData()

	/**
	 * Each group with the readable objects it holds, those meeting the condition and their share.
	 *
	 * @param array<int, array<string, mixed>>              $groups The shaped groups, `value` being the objects meeting the condition.
	 * @param array<string, array{count: int, matching: int}> $totals The readable and matching objects per group key.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/report-conditional-share/specs/rapportage-bi-export/spec.md
	 */
	private static function withConditionalShares(array $groups, array $totals): array {
		return array_map(
			static function (array $group) use ($totals): array {
				$count    = (int)($totals[(string)($group['key'] ?? '')]['count'] ?? 0);
				$matching = (int)($totals[(string)($group['key'] ?? '')]['matching'] ?? 0);
				$share    = 0.0;
				if ($count > 0) {
					$share = round(($matching / $count), 4);
				}

				return $group + ['count' => $count, 'conditionalCount' => $matching, 'conditionalShare' => $share];
			},
			$groups
		);
	}//end withConditionalShares()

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
