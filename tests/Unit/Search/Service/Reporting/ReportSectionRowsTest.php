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

		$this->assertSame(expected: self::GROUPS, actual: $rows->withListedRows(groups: self::GROUPS, rows: null));
		$this->assertSame(expected: self::GROUPS, actual: $rows->withListedRows(groups: self::GROUPS, rows: []));
	}//end testWithoutListedRowsTheGroupsKeepTheirOrder()

	/**
	 * Listed rows come first in their order, a listed row without a group is zero, and the rest follow.
	 *
	 * @return void
	 */
	public function testListedRowsComeFirstAndAreZeroFilled(): void {
		$result = (new ReportSectionRows())->withListedRows(groups: self::GROUPS, rows: ['gesloten', 'nieuw', 'open', 'gesloten']);

		$this->assertSame(
			expected: [
				['key' => 'gesloten', 'value' => 9],
				['key' => 'nieuw', 'value' => 0],
				['key' => 'open', 'value' => 4],
				['key' => 'parked', 'value' => 1],
			],
			actual: $result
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
			expected: [['key' => '2026', 'value' => 3], ['key' => '2027', 'value' => 0], ['value' => 2]],
			actual: (new ReportSectionRows())->withListedRows(groups: $groups, rows: [2026, 2027])
		);
	}//end testRowsAreTextAndMalformedGroupsDropped()
}//end class
