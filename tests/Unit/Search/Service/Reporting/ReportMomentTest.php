<?php

/**
 * Direct test of a report date value read as a moment.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportMoment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins ReportMoment::of and that ReportDateDifference::moment delegates.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMoment::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class)]
final class ReportMomentTest extends TestCase {

	/**
	 * A moment is handed back as is; a date string is read.
	 *
	 * @return void
	 */
	public function testReadsADate(): void {
		$moment = new DateTimeImmutable('2026-05-01T10:00:00+00:00');

		$this->assertSame($moment, ReportMoment::of(value: $moment));
		$this->assertSame('2026-05-01', ReportMoment::of(value: '2026-05-01')?->format('Y-m-d'));
	}//end testReadsADate()

	/**
	 * Blank, unreadable and non-string values are no moment.
	 *
	 * @return void
	 */
	public function testAnythingElseIsNoMoment(): void {
		$this->assertNull(ReportMoment::of(value: ''));
		$this->assertNull(ReportMoment::of(value: '   '));
		$this->assertNull(ReportMoment::of(value: 'not a date'));
		$this->assertNull(ReportMoment::of(value: 1700000000));
		$this->assertNull(ReportMoment::of(value: null));
	}//end testAnythingElseIsNoMoment()

	/**
	 * ReportDateDifference::moment delegates, so old callers get the same moment.
	 *
	 * @return void
	 */
	public function testReportDateDifferenceAnswersTheSame(): void {
		$this->assertEquals(ReportMoment::of(value: '2026-05-01'), ReportDateDifference::moment(value: '2026-05-01'));
		$this->assertNull(ReportDateDifference::moment(value: 'not a date'));
	}//end testReportDateDifferenceAnswersTheSame()

	/**
	 * Now is the current moment, between the instants taken just before and just after.
	 *
	 * @return void
	 */
	public function testNowIsTheCurrentMoment(): void {
		$before = time();
		$now    = ReportMoment::now()->getTimestamp();

		$this->assertGreaterThanOrEqual($before, $now);
		$this->assertLessThanOrEqual(time(), $now);
	}//end testNowIsTheCurrentMoment()
}//end class
