<?php

/**
 * A report section's rows: listed rows first in their order, zero-filled, then the rest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ReportSectionRows.
 */
class ReportSectionRowsTest extends TestCase {

	/**
	 * The groups as counted.
	 *
	 * @var array<int, array{key: string, value: int}>
	 */
	private const GROUPS = [
		['key' => 'open', 'value' => 4],
		['key' => 'gesloten', 'value' => 9],
		['key' => 'parked', 'value' => 1],
	];

	/**
	 * Without listed rows the groups keep their order.
	 *
	 * @return void
	 */
	public function testWithoutListedRowsTheGroupsKeepTheirOrder(): void {
		$rows = new ReportSectionRows();

		$this->assertSame(self::GROUPS, $rows->withListedRows(groups: self::GROUPS, rows: null));
		$this->assertSame(self::GROUPS, $rows->withListedRows(groups: self::GROUPS, rows: []));
	}//end testWithoutListedRowsTheGroupsKeepTheirOrder()

	/**
	 * Listed rows come first in their order, a listed row without a group is zero, and the rest follow.
	 *
	 * @return void
	 */
	public function testListedRowsComeFirstAndAreZeroFilled(): void {
		$result = (new ReportSectionRows())->withListedRows(groups: self::GROUPS, rows: ['gesloten', 'nieuw', 'open', 'gesloten']);

		$this->assertSame(
			[
				['key' => 'gesloten', 'value' => 9],
				['key' => 'nieuw', 'value' => 0],
				['key' => 'open', 'value' => 4],
				['key' => 'parked', 'value' => 1],
			],
			$result
		);
	}//end testListedRowsComeFirstAndAreZeroFilled()

	/**
	 * Listed rows are compared as text, and groups that are not objects are dropped.
	 *
	 * @return void
	 */
	public function testRowsAreTextAndMalformedGroupsDropped(): void {
		$groups = [['key' => '2026', 'value' => 3], 'not a group', ['value' => 2]];

		$this->assertSame(
			[['key' => '2026', 'value' => 3], ['key' => '2027', 'value' => 0], ['value' => 2]],
			(new ReportSectionRows())->withListedRows(groups: $groups, rows: [2026, 2027])
		);
	}//end testRowsAreTextAndMalformedGroupsDropped()

	/**
	 * A section with minGroupSize hides small groups; one without leaves the groups alone.
	 *
	 * @return void
	 */
	public function testSmallGroupsAreHiddenOnlyWhenTheSectionAsksForIt(): void {
		$rows   = new ReportSectionRows();
		$groups = [['key' => 'a', 'value' => 2], ['key' => 'b', 'value' => 30], ['key' => 'c', 'value' => 9]];

		$this->assertSame(expected: $groups, actual: $rows->withSmallGroupsHidden(groups: $groups, section: ['groupBy' => 'x']));

		$hidden = $rows->withSmallGroupsHidden(groups: $groups, section: ['groupBy' => 'x', 'minGroupSize' => 5]);
		$this->assertSame(expected: '< 5', actual: $hidden[0]['value']);
		$this->assertSame(expected: '< 5', actual: $hidden[2]['value']);
		$this->assertSame(expected: 30, actual: $hidden[1]['value']);
	}//end testSmallGroupsAreHiddenOnlyWhenTheSectionAsksForIt()

	/**
	 * `minGroupSize` is refused on every section kind that cannot hide small groups, and allowed on a plain grouped count.
	 *
	 * @return void
	 */
	public function testMinGroupSizeIsRefusedWhereItCannotWork(): void {
		$rows = new ReportSectionRows();
		$rows->refuseUnsupportedMinGroupSize(section: ['type' => 'grouped', 'groupBy' => 'x', 'minGroupSize' => 5], statusField: null);
		$rows->refuseUnsupportedMinGroupSize(section: ['type' => 'series'], statusField: null);
		$this->addToAssertionCount(count: 2);

		$refused = [
			['section' => ['type' => 'grouped', 'groupBy' => 'x', 'columnBy' => 'y', 'minGroupSize' => 5], 'status' => null],
			['section' => ['type' => 'grouped', 'groupBy' => 'x', 'minGroupSize' => 5], 'status' => 'status'],
			['section' => ['type' => 'series', 'minGroupSize' => 5], 'status' => null],
			['section' => ['type' => 'total', 'minGroupSize' => 5], 'status' => null],
			['section' => ['type' => 'metric', 'minGroupSize' => 5], 'status' => null],
			['section' => ['type' => 'grouped', 'groupBy' => 'x', 'metric' => 'sum', 'minGroupSize' => 5], 'status' => null],
			['section' => ['type' => 'grouped', 'groupBy' => 'x', 'share' => true, 'minGroupSize' => 5], 'status' => null],
			['section' => ['type' => 'grouped', 'groupBy' => 'x', 'limit' => 3, 'other' => true, 'minGroupSize' => 5], 'status' => null],
			['section' => ['type' => 'grouped', 'groupBy' => 'x', 'currentValue' => ['field' => 'status'], 'minGroupSize' => 5], 'status' => null],
		];
		foreach ($refused as $case) {
			try {
				$rows->refuseUnsupportedMinGroupSize(section: $case['section'], statusField: $case['status']);
				$this->fail(message: 'Expected a refusal for ' . json_encode($case));
			} catch (\InvalidArgumentException $e) {
				$this->assertStringContainsString(needle: 'minGroupSize', haystack: $e->getMessage());
			}
		}
	}//end testMinGroupSizeIsRefusedWhereItCannotWork()

	/**
	 * A metric block carries the value, its decimals and unit, the sorted thresholds and the level the value reaches.
	 *
	 * @return void
	 */
	public function testTheMetricBlockCarriesTheLevelTheValueReaches(): void {
		$section = [
			'unit' => '%',
			'thresholds' => [['level' => 'red'], ['min' => 90, 'level' => 'green'], ['min' => 75, 'level' => 'amber']],
		];

		$block = (new ReportSectionRows())->metricBlock(section: $section, value: 80.5, decimals: 1);

		$this->assertSame(80.5, $block['value']);
		$this->assertSame(1, $block['decimals']);
		$this->assertSame('%', $block['unit']);
		$this->assertSame('amber', $block['level']);
		$this->assertSame(['green', 'amber', 'red'], array_column($block['thresholds'], 'level'));
	}//end testTheMetricBlockCarriesTheLevelTheValueReaches()

	/**
	 * Without a value or thresholds the block has no level, and no unit reads as empty.
	 *
	 * @return void
	 */
	public function testAMetricBlockWithoutAValueHasNoLevel(): void {
		$rows = new ReportSectionRows();

		$this->assertSame(
			['value' => null, 'decimals' => 0, 'unit' => '', 'level' => null, 'thresholds' => []],
			$rows->metricBlock(section: [], value: null, decimals: 0)
		);
		$this->assertNull($rows->metricBlock(section: ['thresholds' => [['min' => 10, 'level' => 'ok']]], value: 3, decimals: 0)['level']);
	}//end testAMetricBlockWithoutAValueHasNoLevel()

	/**
	 * The shaped groups carry the listed rows first and hide small groups.
	 *
	 * @return void
	 */
	public function testShapedGroupsListRowsAndHideSmallOnes(): void {
		$shaped = (new ReportSectionRows())->shaped(
			groups: [['key' => 'a', 'value' => 2], ['key' => 'b', 'value' => 30], ['key' => 'd', 'value' => 9]],
			section: ['groupBy' => 'x', 'rows' => ['b', 'c'], 'minGroupSize' => 5]
		);

		$this->assertSame(expected: ['b', 'c', 'a', 'd'], actual: array_column($shaped, 'key'));
		$this->assertSame(expected: [30, 0, '< 5', '< 5'], actual: array_column($shaped, 'value'));
	}//end testShapedGroupsListRowsAndHideSmallOnes()

	/**
	 * Small groups are hidden after the groups are ordered, so the order does not move a hidden group's place.
	 *
	 * @return void
	 */
	public function testSmallGroupsAreHiddenAfterOrdering(): void {
		$shaped = (new ReportSectionRows())->shaped(
			groups: [['key' => 'a', 'value' => 2], ['key' => 'b', 'value' => 30], ['key' => 'c', 'value' => 9]],
			section: ['groupBy' => 'x', 'orderBy' => 'value', 'direction' => 'desc', 'minGroupSize' => 5]
		);

		$this->assertSame(expected: ['b', 'c', 'a'], actual: array_column($shaped, 'key'));
		$this->assertSame(expected: [30, '< 5', '< 5'], actual: array_column($shaped, 'value'));
	}//end testSmallGroupsAreHiddenAfterOrdering()
}//end class
