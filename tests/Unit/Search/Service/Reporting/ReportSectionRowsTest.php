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
}//end class
