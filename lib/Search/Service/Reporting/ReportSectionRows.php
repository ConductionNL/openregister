<?php

/**
 * The rows of a grouped report section.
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

/**
 * Puts every row a section lists in its groups, 0 included, so a report
 * cannot suggest a listed key does not apply because nothing matched it;
 * then orders and cuts them as the section asks (ReportGroupRanking).
 */
final class ReportSectionRows {
	/**
	 * The groups with every listed row present, in the listed order; keys
	 * the data has but the list does not follow after it.
	 *
	 * @param array<int, mixed> $groups The runner's groups (`key`, `value`).
	 * @param mixed             $rows   The section's listed row keys.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function withListedRows(array $groups, mixed $rows): array {
		$byKey = [];
		foreach ($groups as $group) {
			if (is_array($group) === true) {
				$byKey[(string)($group['key'] ?? '')] = $group;
			}
		}

		$listed = [];
		if (is_array($rows) === true) {
			$listed = array_values(array_unique(array_map(static fn (mixed $row): string => (string)$row, $rows)));
		}

		$result = [];
		foreach ($listed as $key) {
			$result[] = ($byKey[$key] ?? ['key' => $key, 'value' => 0]);
			unset($byKey[$key]);
		}

		return array_merge($result, array_values($byKey));
	}//end withListedRows()

	/**
	 * The section's groups as a report shows them: listed rows in place, then ordered and cut as it asks.
	 *
	 * @param array<int, mixed>    $groups  The runner's groups (`key`, `value`).
	 * @param array<string, mixed> $section The section (`rows`, `orderBy`, `direction`, `limit`, `other`, `metric`).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function shaped(array $groups, array $section): array {
		return $this->ranked(groups: $this->withListedRows(groups: $groups, rows: ($section['rows'] ?? [])), section: $section);
	}//end shaped()

	/**
	 * The groups ordered and cut after `limit` as the section asks, the rest in one row.
	 *
	 * @param array<int, array<string, mixed>> $groups  The groups, listed rows already in place.
	 * @param array<string, mixed>             $section The section (`orderBy`, `direction`, `limit`, `other`, `metric`).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function ranked(array $groups, array $section): array {
		return (new ReportGroupRanking())->ranked(groups: $groups, section: $section);
	}//end ranked()

	/**
	 * Refuse ordering options a grouped section cannot take, before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When an option has a value it cannot take.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertRanking(array $section, int|string $index): void {
		(new ReportGroupRanking())->assertSection(section: $section, index: $index);
	}//end assertRanking()

	/**
	 * A grouped section with a second field, as a cross table (see ReportPivotSection).
	 *
	 * @param array<string, mixed> $request The section's `source`, its `run` closure, the `section` and the period-narrowed `filter`.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, pivot: array<string, mixed>, table: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function pivot(array $request): array {
		return (new ReportPivotSection(source: $request['source'], run: $request['run']))->data(section: $request['section'], filter: $request['filter']);
	}//end pivot()

	/**
	 * The metric block of a calculated metric: value, decimals, unit, level and thresholds.
	 *
	 * @param array<string, mixed> $section  The section, for its unit and thresholds.
	 * @param int|float|null       $value    The rounded value.
	 * @param int                  $decimals The decimals it was rounded to.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportMetricLevel is a stateless validator over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function metricBlock(array $section, int|float|null $value, int $decimals): array {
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
