<?php

/**
 * The instant, and optional working calendar, a relative-time rule is judged at.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use DateTimeImmutable;
use Error;
use OCA\OpenRegister\Service\Rules\RelativeTimeMoment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * RelativeTimeMoment carries the instant a rule is judged at and never changes it.
 */
#[CoversClass(RelativeTimeMoment::class)]
final class RelativeTimeMomentTest extends TestCase {

	/**
	 * The instant is the very object given, and no calendar means calendar days.
	 *
	 * @return void
	 */
	public function testItCarriesTheInstantAndNoCalendar(): void {
		$now = new DateTimeImmutable(datetime: '2026-12-30 06:00:00');

		$moment = new RelativeTimeMoment(now: $now, calendar: null);

		$this->assertSame(expected: $now, actual: $moment->now);
		$this->assertNull(actual: $moment->calendar);
	}//end testItCarriesTheInstantAndNoCalendar()

	/**
	 * The instant cannot be moved once the moment is made, so one sweep judges every rule at the same time.
	 *
	 * @return void
	 */
	public function testTheInstantCannotBeMoved(): void {
		$moment = new RelativeTimeMoment(now: new DateTimeImmutable(datetime: '2026-12-30 06:00:00'), calendar: null);

		$this->expectException(exception: Error::class);
		$moment->now = new DateTimeImmutable(datetime: '2027-01-01 00:00:00');
	}//end testTheInstantCannotBeMoved()
}//end class
