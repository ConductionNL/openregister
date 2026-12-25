<?php

/**
 * Small groups of a grouped report section are hidden, and not recoverable by subtraction.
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

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupSuppression;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ReportGroupSuppression.
 */
class ReportGroupSuppressionTest extends TestCase {

	/**
	 * A group below the threshold is shown as suppressed, and a second one goes with it.
	 *
	 * @return void
	 */
	public function testSmallGroupIsHiddenWithASecondOne(): void {
		$groups = [
			['key' => 'a', 'value' => 3],
			['key' => 'b', 'value' => 12],
			['key' => 'c', 'value' => 7],
		];

		$result = (new ReportGroupSuppression())->apply(groups: $groups, min: 5);

		$this->assertSame('< 5', $result[0]['value']);
		$this->assertTrue($result[0]['suppressed']);
		$this->assertSame('< 5', $result[2]['value']);
		$this->assertSame(12, $result[1]['value']);
		$this->assertArrayNotHasKey('suppressed', $result[1]);
	}//end testSmallGroupIsHiddenWithASecondOne()

	/**
	 * Two small groups hide each other, so nothing more is hidden.
	 *
	 * @return void
	 */
	public function testTwoSmallGroupsNeedNoSecondaryHiding(): void {
		$groups = [
			['key' => 'a', 'value' => 1],
			['key' => 'b', 'value' => 4],
			['key' => 'c', 'value' => 9],
		];

		$result = (new ReportGroupSuppression())->apply(groups: $groups, min: 5);

		$this->assertSame('< 5', $result[0]['value']);
		$this->assertSame('< 5', $result[1]['value']);
		$this->assertSame(9, $result[2]['value']);
	}//end testTwoSmallGroupsNeedNoSecondaryHiding()

	/**
	 * Without a threshold, or with every group large enough, nothing changes.
	 *
	 * @return void
	 */
	public function testNothingHiddenWithoutSmallGroups(): void {
		$groups = [['key' => 'a', 'value' => 0], ['key' => 'b', 'value' => 8]];

		$this->assertSame($groups, (new ReportGroupSuppression())->apply(groups: $groups, min: 0));
		$this->assertSame($groups, (new ReportGroupSuppression())->apply(groups: $groups, min: 5));
	}//end testNothingHiddenWithoutSmallGroups()

	/**
	 * A lone small group with no other counted group is still hidden.
	 *
	 * @return void
	 */
	public function testLoneSmallGroupIsHidden(): void {
		$result = (new ReportGroupSuppression())->apply(groups: [['key' => 'a', 'value' => 2], ['key' => 'b', 'value' => 0]], min: 5);

		$this->assertSame('< 5', $result[0]['value']);
		$this->assertSame(0, $result[1]['value']);
	}//end testLoneSmallGroupIsHidden()

	/**
	 * The threshold is read from the section and refused when malformed or on a non-count section.
	 *
	 * @return void
	 */
	public function testThresholdIsValidated(): void {
		$this->assertSame(0, ReportGroupSuppression::threshold(section: ['type' => 'grouped']));
		$this->assertSame(5, ReportGroupSuppression::threshold(section: ['type' => 'grouped', 'minGroupSize' => 5]));

		foreach ([0, '5', -1] as $bad) {
			try {
				ReportGroupSuppression::threshold(section: ['type' => 'grouped', 'minGroupSize' => $bad]);
				$this->fail('Expected a refusal for ' . var_export($bad, true));
			} catch (InvalidArgumentException) {
				$this->addToAssertionCount(1);
			}
		}

		$this->expectException(InvalidArgumentException::class);
		ReportGroupSuppression::threshold(section: ['type' => 'grouped', 'metric' => 'sum', 'minGroupSize' => 5]);
	}//end testThresholdIsValidated()
}//end class
