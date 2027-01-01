<?php

/**
 * Direct test of the search period value object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Service\SearchPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins how a search period renders its bounds and counts its days.
 */
#[CoversClass(\OCA\OpenRegister\Service\SearchPeriod::class)]
final class SearchPeriodTest extends TestCase {

	/**
	 * Both bounds render as database timestamps.
	 *
	 * @return void
	 */
	public function testBoundsRenderBothEndsAsTimestamps(): void {
		$period = new SearchPeriod(from: new DateTime('2026-12-01 08:30:00'), to: new DateTime('2026-12-28 17:05:09'));

		$this->assertSame(['from' => '2026-12-01 08:30:00', 'to' => '2026-12-28 17:05:09'], $period->bounds());
	}//end testBoundsRenderBothEndsAsTimestamps()

	/**
	 * An open end stays null in the bounds, and an open period has no day count.
	 *
	 * @return void
	 */
	public function testAnOpenEndIsNullAndHasNoDayCount(): void {
		$sinceOnly = new SearchPeriod(from: new DateTime('2026-12-01 00:00:00'));
		$untilOnly = new SearchPeriod(to: new DateTime('2026-12-28 00:00:00'));

		$this->assertSame(['from' => '2026-12-01 00:00:00', 'to' => null], $sinceOnly->bounds());
		$this->assertSame(['from' => null, 'to' => '2026-12-28 00:00:00'], $untilOnly->bounds());
		$this->assertSame(['from' => null, 'to' => null], (new SearchPeriod())->bounds());
		$this->assertNull($sinceOnly->days());
		$this->assertNull($untilOnly->days());
		$this->assertNull((new SearchPeriod())->days());
	}//end testAnOpenEndIsNullAndHasNoDayCount()

	/**
	 * The day count includes both ends: one day for a single date, 28 for 1 to 28 December.
	 *
	 * @return void
	 */
	public function testDaysCountBothEnds(): void {
		$sameDay  = new SearchPeriod(from: new DateTime('2026-12-28 00:00:00'), to: new DateTime('2026-12-28 23:59:59'));
		$december = new SearchPeriod(from: new DateTime('2026-12-01 00:00:00'), to: new DateTime('2026-12-28 00:00:00'));

		$this->assertSame(1, $sameDay->days());
		$this->assertSame(28, $december->days());
	}//end testDaysCountBothEnds()

	/**
	 * The count does not depend on the order of the ends: diff() reports whole days either way.
	 *
	 * @return void
	 */
	public function testReversedEndsCountTheSameDays(): void {
		$reversed = new SearchPeriod(from: new DateTime('2026-12-28 00:00:00'), to: new DateTime('2026-12-01 00:00:00'));

		$this->assertSame(28, $reversed->days());
	}//end testReversedEndsCountTheSameDays()
}//end class
