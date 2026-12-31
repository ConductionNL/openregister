<?php

/**
 * Parity of the three report templates that replace launchpad's own report definitions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/grouped-empty-label-and-share/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows;
use PHPUnit\Framework\TestCase;

/**
 * Launchpad's report definitions (ConductionNL/launchpad#4749) now ship as report templates:
 * `dossiq-open-cases-by-handler` and `dossiq-cases-per-area` in Dossiq and
 * `launchpad-dashboards-by-type` in Launchpad. Each test feeds one fixture to the engine's
 * grouped-section shaping, with the section copied from the shipped template, and checks the
 * figures equal the ones launchpad's own engine (ReportLibrary::countBy and AreaAggregation)
 * gives for that fixture. The grouping by value stands in for the database's group-by: it
 * keeps a missing, null and empty value as separate groups, as the query does.
 */
final class LaunchpadTemplateParityTest extends TestCase {

	/**
	 * The case fixture: assignee, district, start date and whether the status is final.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function cases(): array {
		return [
			['assignee' => 'alice', 'district' => 'Noord', 'startDate' => '2026-01-10', 'isFinalStatus' => false],
			['assignee' => 'alice', 'district' => 'Zuid', 'startDate' => '2026-01-20', 'isFinalStatus' => false],
			['assignee' => 'bob', 'district' => 'Noord', 'startDate' => '2026-02-05', 'isFinalStatus' => true],
			['assignee' => null, 'district' => '', 'startDate' => '2026-01-15', 'isFinalStatus' => false],
			['assignee' => '', 'district' => 'Noord', 'startDate' => '2026-03-01', 'isFinalStatus' => false],
			['assignee' => 'bob', 'district' => null, 'startDate' => '2026-02-10', 'isFinalStatus' => false],
		];
	}//end cases()

	/**
	 * The rows grouped by the raw value of one property, as the database's group-by returns them.
	 *
	 * @param list<array<string, mixed>> $rows     The rows.
	 * @param string                     $property The property grouped on.
	 *
	 * @return list<array{key: mixed, value: int}>
	 */
	private static function grouped(array $rows, string $property): array {
		$groups = [];
		foreach ($rows as $row) {
			$key   = ($row[$property] ?? null);
			$found = false;
			foreach ($groups as $index => $group) {
				if ($group['key'] === $key) {
					$groups[$index]['value']++;
					$found = true;
				}
			}

			if ($found === false) {
				$groups[] = ['key' => $key, 'value' => 1];
			}
		}

		return $groups;
	}//end grouped()

	/**
	 * The shaped groups as a map from label to the named field.
	 *
	 * @param list<array<string, mixed>> $groups The shaped groups.
	 * @param string                     $field  `value` or `share`.
	 *
	 * @return array<string, mixed>
	 */
	private static function byLabel(array $groups, string $field): array {
		$map = [];
		foreach ($groups as $group) {
			$map[(string)$group['key']] = $group[$field];
		}

		ksort($map);

		return $map;
	}//end byLabel()

	/**
	 * Open cases by handler: launchpad counted alice 2, bob 1 and 2 without a handler (a null and an empty one).
	 *
	 * @return void
	 */
	public function testOpenCasesByHandlerGivesLaunchpadsFigures(): void {
		$open    = array_values(array_filter(self::cases(), static fn (array $row): bool => $row['isFinalStatus'] === false));
		$section = ['key' => 'openCasesByHandler', 'type' => 'grouped', 'groupBy' => 'assignee', 'metric' => 'count', 'emptyLabel' => 'Unassigned'];

		$shaped = (new ReportSectionRows())->shaped(groups: self::grouped(rows: $open, property: 'assignee'), section: $section);

		$this->assertSame(expected: ['Unassigned' => 2, 'alice' => 2, 'bob' => 1], actual: self::byLabel(groups: $shaped, field: 'value'));
	}//end testOpenCasesByHandlerGivesLaunchpadsFigures()

	/**
	 * Cases per area from 1 January to 1 March: launchpad gave 5 cases, Noord 2 (0.4), Zuid 1 (0.2)
	 * and 2 without a location (0.4), the share taken over all cases in the period.
	 *
	 * @return void
	 */
	public function testCasesPerAreaGivesLaunchpadsCountsAndShares(): void {
		$inPeriod = array_values(
			array_filter(
				self::cases(),
				static fn (array $row): bool => $row['startDate'] >= '2026-01-01' && $row['startDate'] < '2026-03-01'
			)
		);
		$section  = [
			'key'        => 'casesPerArea',
			'type'       => 'grouped',
			'groupBy'    => 'district',
			'metric'     => 'count',
			'emptyLabel' => 'No location',
			'share'      => true,
		];

		$shaped = (new ReportSectionRows())->shaped(groups: self::grouped(rows: $inPeriod, property: 'district'), section: $section);

		$this->assertCount(expectedCount: 5, haystack: $inPeriod, message: 'The total section counts the cases in the period.');
		$this->assertSame(expected: ['No location' => 2, 'Noord' => 2, 'Zuid' => 1], actual: self::byLabel(groups: $shaped, field: 'value'));
		$this->assertSame(expected: ['No location' => 0.4, 'Noord' => 0.4, 'Zuid' => 0.2], actual: self::byLabel(groups: $shaped, field: 'share'));
	}//end testCasesPerAreaGivesLaunchpadsCountsAndShares()

	/**
	 * Dashboards by type: launchpad counted overview 2, operations 1 and 1 under "No type".
	 *
	 * @return void
	 */
	public function testDashboardsByTypeGivesLaunchpadsFigures(): void {
		$dashboards = [['type' => 'overview'], ['type' => 'operations'], ['type' => 'overview'], []];
		$section    = ['key' => 'dashboardsByType', 'type' => 'grouped', 'groupBy' => 'type', 'metric' => 'count', 'emptyLabel' => 'No type'];

		$shaped = (new ReportSectionRows())->shaped(groups: self::grouped(rows: $dashboards, property: 'type'), section: $section);

		$this->assertSame(expected: ['No type' => 1, 'operations' => 1, 'overview' => 2], actual: self::byLabel(groups: $shaped, field: 'value'));
	}//end testDashboardsByTypeGivesLaunchpadsFigures()
}//end class
