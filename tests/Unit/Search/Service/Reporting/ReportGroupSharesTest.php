<?php

/**
 * Tests for ReportGroupShares: the empty group's label and the share per group.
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

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupShares;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows;
use PHPUnit\Framework\TestCase;

/**
 * The empty group and the share per group of a grouped section.
 */
final class ReportGroupSharesTest extends TestCase {
	/**
	 * Groups without a value (missing, null or empty) count in one group under the label.
	 *
	 * @return void
	 */
	public function testTheGroupsWithoutAValueCountUnderTheEmptyLabel(): void {
		$groups = [
			['key' => 'Noord', 'value' => 3],
			['key' => null, 'value' => 2],
			['key' => '', 'value' => 1],
			['value' => 1],
			['key' => 'Zuid', 'value' => 4],
		];

		$result = (new ReportGroupShares())->apply(groups: $groups, section: ['emptyLabel' => 'Unassigned']);

		$expected = [['key' => 'Noord', 'value' => 3], ['key' => 'Zuid', 'value' => 4], ['key' => 'Unassigned', 'value' => 4]];
		$this->assertSame(expected: $expected, actual: $result);
	}//end testTheGroupsWithoutAValueCountUnderTheEmptyLabel()

	/**
	 * Without an empty label the groups stay as the runner gave them.
	 *
	 * @return void
	 */
	public function testWithoutAnEmptyLabelTheGroupsStay(): void {
		$groups = [['key' => 'Noord', 'value' => 3], ['key' => null, 'value' => 2]];

		$this->assertSame(expected: $groups, actual: (new ReportGroupShares())->apply(groups: $groups, section: []));
	}//end testWithoutAnEmptyLabelTheGroupsStay()

	/**
	 * Every group, the empty one included, carries its count over the section's total.
	 *
	 * @return void
	 */
	public function testEveryGroupCarriesItsShareOfTheSection(): void {
		$groups = [['key' => 'Noord', 'value' => 1], ['key' => 'Zuid', 'value' => 1], ['key' => null, 'value' => 1]];
		$section = ['metric' => 'count', 'share' => true, 'emptyLabel' => 'No location'];

		$result = (new ReportGroupShares())->apply(groups: $groups, section: $section);

		$this->assertSame(expected: ['Noord', 'Zuid', 'No location'], actual: array_column(array: $result, column_key: 'key'));
		$this->assertSame(expected: [0.3333, 0.3333, 0.3333], actual: array_column(array: $result, column_key: 'share'));
	}//end testEveryGroupCarriesItsShareOfTheSection()

	/**
	 * A section without objects gives a share of 0 to every group.
	 *
	 * @return void
	 */
	public function testASectionWithoutObjectsGivesNoShare(): void {
		$result = (new ReportGroupShares())->apply(groups: [['key' => 'Noord', 'value' => 0]], section: ['share' => true]);

		$this->assertSame(expected: [['key' => 'Noord', 'value' => 0, 'share' => 0.0]], actual: $result);
	}//end testASectionWithoutObjectsGivesNoShare()

	/**
	 * A share is refused for a metric other than count, naming the section.
	 *
	 * @return void
	 */
	public function testAShareOfAnotherMetricIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Section "revenue": share is only given for a count');

		(new ReportGroupShares())->apply(groups: [], section: ['key' => 'revenue', 'metric' => 'sum', 'share' => true]);
	}//end testAShareOfAnotherMetricIsRefused()

	/**
	 * The shaped rows of a grouped section carry the label and the shares.
	 *
	 * @return void
	 */
	public function testTheShapedRowsCarryTheLabelAndTheShares(): void {
		$groups = [['key' => 'a', 'value' => 3], ['key' => '', 'value' => 1]];
		$section = ['type' => 'grouped', 'metric' => 'count', 'share' => true, 'emptyLabel' => 'Unassigned'];

		$result = (new ReportSectionRows())->shaped(groups: $groups, section: $section);

		$expected = [['key' => 'a', 'value' => 3, 'share' => 0.75], ['key' => 'Unassigned', 'value' => 1, 'share' => 0.25]];
		$this->assertSame(expected: $expected, actual: $result);
	}//end testTheShapedRowsCarryTheLabelAndTheShares()
}//end class
