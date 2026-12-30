<?php

/**
 * OpenRegister ReportClassifier
 *
 * Labels each object of a `classify` section by the first rule it meets.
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
 * Labels each object by the first rule it meets, or by the `otherwise` label.
 *
 * A section configures it as `rules: [{label, condition}, ...]` and `otherwise`.
 * Every object gets exactly one label, so the counts per label add up to the
 * number of objects.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportClassifier {

	/**
	 * The rules, in order.
	 *
	 * @var array<int, array{label: string, condition: ReportCondition}>
	 */
	private array $rules = [];

	/**
	 * The label of an object that meets no rule.
	 *
	 * @var string
	 */
	public readonly string $otherwise;

	/**
	 * Read the rules of a `classify` section.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @throws InvalidArgumentException When a rule has no label or no condition, or a label repeats.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(array $section) {
		$rules = ($section['rules'] ?? null);
		if (is_array($rules) === false || $rules === []) {
			throw new InvalidArgumentException('A classify section needs `rules`');
		}

		$values = ($section[ReportParameters::SECTION_VALUES] ?? null);
		foreach (array_values($rules) as $index => $rule) {
			$checked = self::rule(rule: $rule, index: $index);
			if (is_array($values) === true) {
				$checked['condition'] = $checked['condition']->withParameters(values: $values);
			}

			$this->rules[] = $checked;
		}

		$this->otherwise = (string)($section['otherwise'] ?? 'Other');
		if (count(array_unique($this->labels())) !== count($this->labels())) {
			throw new InvalidArgumentException('The labels of a classify section must differ');
		}
	}//end __construct()

	/**
	 * One rule, checked.
	 *
	 * @param mixed   $rule  The rule.
	 * @param integer $index Its position, for the refusal.
	 *
	 * @return array{label: string, condition: ReportCondition}
	 *
	 * @throws InvalidArgumentException When it has no label or no condition.
	 */
	private static function rule(mixed $rule, int $index): array {
		if (is_array($rule) === false || is_string($rule['label'] ?? null) === false || is_string($rule['condition'] ?? null) === false) {
			throw new InvalidArgumentException(sprintf('Classify rule %d needs a `label` and a `condition`', ($index + 1)));
		}

		return ['label' => $rule['label'], 'condition' => new ReportCondition(condition: $rule['condition'])];
	}//end rule()

	/**
	 * Every label, the rules' in order and then `otherwise`.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function labels(): array {
		return array_merge(array_column($this->rules, 'label'), [$this->otherwise]);
	}//end labels()

	/**
	 * The fields the rules read, for the read guard.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function fields(): array {
		$fields = [];
		foreach ($this->rules as $rule) {
			$fields = array_merge($fields, $rule['condition']->fields());
		}

		return array_values(array_unique($fields));
	}//end fields()

	/**
	 * The label of one object.
	 *
	 * @param array<string, mixed> $row   The object.
	 * @param DateTimeImmutable    $today The render date.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function labelOf(array $row, DateTimeImmutable $today): string {
		foreach ($this->rules as $rule) {
			if ($rule['condition']->matches(row: $row, today: $today) === true) {
				return $rule['label'];
			}
		}

		return $this->otherwise;
	}//end labelOf()

	/**
	 * The label counts as a table: one row per label, or one row per group with a
	 * count and a percentage column per label.
	 *
	 * @param array<string, array<string, int>> $counts  Counts by group key, then by label.
	 * @param string|null                       $groupBy The group field, or null for one total.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function table(array $counts, ?string $groupBy): array {
		if ($groupBy === null) {
			return $this->totalTable(counts: ($counts[''] ?? []));
		}

		$columns = [$groupBy];
		foreach ($this->labels() as $label) {
			$columns[] = $label;
			$columns[] = $label.' (%)';
		}

		$rows = [];
		foreach ($counts as $group => $byLabel) {
			$rows[] = [(string)$group, ...$this->labelCells(byLabel: $byLabel)];
		}

		return ['columns' => array_merge($columns, ['Total']), 'rows' => self::withTotals(rows: $rows, counts: $counts)];
	}//end table()

	/**
	 * The ungrouped table: one row per label with its count and percentage.
	 *
	 * @param array<string, int> $counts Counts by label.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 */
	private function totalTable(array $counts): array {
		$total = array_sum($counts);
		$rows = [];
		foreach ($this->labels() as $label) {
			$count = ($counts[$label] ?? 0);
			$rows[] = [$label, $count, self::percentage(count: $count, total: $total)];
		}

		return ['columns' => ['Label', 'Count', '%'], 'rows' => $rows];
	}//end totalTable()

	/**
	 * One group's cells: a count and a percentage per label.
	 *
	 * @param array<string, int> $byLabel The group's counts by label.
	 *
	 * @return array<int, int|float|null>
	 */
	private function labelCells(array $byLabel): array {
		$total = array_sum($byLabel);
		$cells = [];
		foreach ($this->labels() as $label) {
			$cells[] = ($byLabel[$label] ?? 0);
			$cells[] = self::percentage(count: ($byLabel[$label] ?? 0), total: $total);
		}

		return $cells;
	}//end labelCells()

	/**
	 * Add each group's total as its last cell.
	 *
	 * @param array<int, array<int, mixed>>     $rows   The group rows.
	 * @param array<string, array<string, int>> $counts Counts by group key, then by label.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private static function withTotals(array $rows, array $counts): array {
		$totals = array_values(array_map('array_sum', $counts));
		foreach (array_keys($rows) as $index) {
			$rows[$index][] = $totals[$index];
		}

		return $rows;
	}//end withTotals()

	/**
	 * A share as a percentage with one decimal, or null when there is nothing to share.
	 *
	 * @param integer $count The part.
	 * @param integer $total The whole.
	 *
	 * @return float|null
	 */
	private static function percentage(int $count, int $total): ?float {
		if ($total === 0) {
			return null;
		}

		return round(((float) $count * 100.0 / (float) $total), 1);
	}//end percentage()
}//end class
