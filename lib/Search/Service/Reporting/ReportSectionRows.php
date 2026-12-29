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
	 * The metrics of which a group without objects has no figure: there is nothing to average or rank.
	 */
	private const VALUELESS_METRICS = ['avg', 'min', 'max'];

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
		return $this->listedBy(groups: $groups, section: ['rows' => $rows]);
	}//end withListedRows()

	/**
	 * The groups with every row the section lists present, a row nothing matched
	 * showing 0, or no value for the avg, min and max metrics.
	 *
	 * @param array<int, mixed>    $groups  The runner's groups (`key`, `value`).
	 * @param array<string, mixed> $section The section (`rows`, `metric`).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function listedBy(array $groups, array $section): array {
		$byKey  = self::byKey(groups: $groups);
		$empty  = 0;
		if (in_array(strtolower((string)($section['metric'] ?? '')), self::VALUELESS_METRICS, true) === true) {
			$empty = null;
		}

		$result = [];
		foreach (self::listedKeys(rows: ($section['rows'] ?? [])) as $key) {
			$result[] = ($byKey[$key] ?? ['key' => $key, 'value' => $empty]);
			unset($byKey[$key]);
		}

		return array_merge($result, array_values($byKey));
	}//end listedBy()

	/**
	 * The groups by their key; a group that is not an array is left out.
	 *
	 * @param array<int, mixed> $groups The section's groups.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function byKey(array $groups): array {
		$byKey = [];
		foreach ($groups as $group) {
			if (is_array($group) === true) {
				$byKey[(string)($group['key'] ?? '')] = $group;
			}
		}

		return $byKey;
	}//end byKey()

	/**
	 * The listed row keys, as text, each once and in the order listed; none when the rows are not a list.
	 *
	 * @param mixed $rows The section's listed rows.
	 *
	 * @return array<int, string>
	 */
	private static function listedKeys(mixed $rows): array {
		if (is_array($rows) === false) {
			return [];
		}

		return array_values(array_unique(array_map(static fn (mixed $row): string => (string)$row, $rows)));
	}//end listedKeys()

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
		$listed = $this->listedBy(groups: $groups, section: $section);

		return $this->ranked(groups: $listed, section: $section);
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
