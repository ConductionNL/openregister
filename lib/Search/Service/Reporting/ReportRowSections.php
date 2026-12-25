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
	 * Parse a section's condition, rules or columns, so a typo is refused before anything is read.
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
	}//end assertConfig()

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
	 * The data of any section: these sections here, every other one by the section query.
	 *
	 * @param ReportSectionSource    $source  Where the section reads.
	 * @param array<string, mixed>   $section The section.
	 * @param ReportPeriod           $period  The period.
	 * @param DateTimeImmutable|null $today   The render date, the same for every section; now when not given.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the section is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function data(ReportSectionSource $source, array $section, ReportPeriod $period, ?DateTimeImmutable $today = null): array {
		if (self::handles(section: $section) === false) {
			return $this->sections->data(source: $source, section: $section, period: $period);
		}

		if ($this->counts === null) {
			throw new InvalidArgumentException('Conditions, classify and rows sections are not available here');
		}

		$filter = $period->narrow(filter: $source->filter, field: $source->dateField);
		$today = ($today ?? $this->today());
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'rows') {
			return $this->rowsData(source: $source, section: $section, filter: $filter, today: $today);
		}

		if ($type === 'classify') {
			return $this->classifyData(source: $source, section: $section, filter: $filter, today: $today);
		}

		return $this->conditionData(source: $source, section: $section, filter: $filter, today: $today);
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
	 * @throws InvalidArgumentException When the condition is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function conditionData(ReportSectionSource $source, array $section, array $filter, DateTimeImmutable $today): array {
		$condition = new ReportCondition(condition: (string)$section['condition']);
		if ((string)$section['type'] === 'metric') {
			$value = $this->counts->count(source: $source, filter: $filter, condition: $condition, today: $today);
			$thresholds = ReportMetricLevel::thresholds(thresholds: ($section['thresholds'] ?? []));
			$metric = [
				'value' => $value,
				'decimals' => 0,
				'unit' => (string)($section['unit'] ?? ''),
				'level' => ReportMetricLevel::levelOf(value: $value, thresholds: $thresholds),
				'thresholds' => $thresholds,
			];

			return ['groups' => [['key' => (string)($section['title'] ?? $section['key'] ?? 'Metric'), 'value' => $value]], 'metric' => $metric];
		}

		$groupBy = (string)($section['groupBy'] ?? '');
		$counts = $this->counts->groupCounts(source: $source, filter: $filter, condition: $condition, groupBy: $groupBy, today: $today);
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
	 * @throws InvalidArgumentException When the rules are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function classifyData(ReportSectionSource $source, array $section, array $filter, DateTimeImmutable $today): array {
		$classifier = new ReportClassifier(section: $section);
		$groupBy = null;
		if (is_string($section['groupBy'] ?? null) === true && $section['groupBy'] !== '') {
			$groupBy = $section['groupBy'];
		}

		$counts = $this->counts->labelCounts(source: $source, filter: $filter, classifier: $classifier, groupBy: $groupBy, today: $today);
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
	 * @throws InvalidArgumentException When the columns are malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function rowsData(ReportSectionSource $source, array $section, array $filter, DateTimeImmutable $today): array {
		$list = new ReportRowList(section: $section);

		return ['table' => $this->counts->rowTable(source: $source, filter: $filter, list: $list, today: $today)];
	}//end rowsData()
}//end class
