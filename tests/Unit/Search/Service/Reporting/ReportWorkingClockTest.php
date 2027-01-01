<?php

/**
 * Tests for ReportWorkingClock and the working clock on a status history.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-status-history-working-clock/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportStatusHistory;
use OCA\OpenRegister\Search\Service\Reporting\ReportWorkingClock;
use PHPUnit\Framework\TestCase;

final class ReportWorkingClockTest extends TestCase {
	private static function clock(): ReportWorkingClock {
		return ReportWorkingClock::fromDeclaration(value: ['days' => [1, 2, 3, 4, 5], 'from' => '09:00', 'to' => '17:00']);
	}

	private static function at(string $moment): int {
		return (int)strtotime($moment.' UTC');
	}

	public function testAWeekendDoesNotCountOnAWorkingClock(): void {
		// Friday 2026-03-06 16:00 to Monday 2026-03-09 10:00: one hour on Friday, one on Monday.
		self::assertSame(7200, self::clock()->secondsBetween(start: self::at('2026-03-06 16:00'), end: self::at('2026-03-09 10:00')));
	}

	public function testAVisitOutsideWorkingHoursCountsNothing(): void {
		self::assertSame(0, self::clock()->secondsBetween(start: self::at('2026-03-06 18:00'), end: self::at('2026-03-09 08:00')));
		self::assertSame(0, self::clock()->secondsBetween(start: self::at('2026-03-09 12:00'), end: self::at('2026-03-09 12:00')));
		self::assertSame(0, self::clock()->secondsBetween(start: self::at('2026-03-09 12:00'), end: self::at('2026-03-09 11:00')));
	}

	public function testAVisitThatStartsAndEndsOutsideCountsTheWholeWorkingDaysBetween(): void {
		// Tuesday 07:00 to Thursday 20:00 covers Tue, Wed and Thu: three working days of 8 hours.
		self::assertSame(3 * 8 * 3600, self::clock()->secondsBetween(start: self::at('2026-03-10 07:00'), end: self::at('2026-03-12 20:00')));
	}

	public function testTheHoursAreReadInTheDeclaredTimeZone(): void {
		$clock = ReportWorkingClock::fromDeclaration(value: ['from' => '09:00', 'to' => '17:00', 'timezone' => 'Europe/Amsterdam']);
		// 08:00 to 09:00 UTC on a winter Monday is 09:00 to 10:00 in Amsterdam.
		self::assertSame(3600, $clock->secondsBetween(start: self::at('2026-03-09 08:00'), end: self::at('2026-03-09 09:00')));
	}

	public function testNoDeclarationMeansCalendarTime(): void {
		self::assertNull(ReportWorkingClock::fromDeclaration(value: null));
		$changes = [['value' => 'a', 'at' => self::at('2026-03-06 16:00')], ['value' => 'b', 'at' => self::at('2026-03-09 10:00')]];
		self::assertSame(66 * 3600, ReportStatusHistory::transitions(changes: $changes)[0]['duration']);
		self::assertSame(7200, ReportStatusHistory::transitions(changes: $changes, clock: self::clock())[0]['duration']);
	}

	public static function badDeclarations(): array {
		return [
			'not a map' => ['weekdays'],
			'no days' => [['days' => []]],
			'day out of range' => [['days' => [0]]],
			'bad hour' => [['from' => '9am']],
			'end before start' => [['from' => '17:00', 'to' => '09:00']],
			'unknown zone' => [['timezone' => 'Mars/Olympus']],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('badDeclarations')]
	public function testAnUnusableClockIsRefused(mixed $value): void {
		$this->expectException(InvalidArgumentException::class);
		ReportWorkingClock::fromDeclaration(value: $value);
	}

	public function testTheSourceReadsTheClockFromTheSectionOrTheTemplate(): void {
		$template = ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen', 'statusHistory' => 'status', 'workingClock' => ['from' => '08:00', 'to' => '12:00']]];

		self::assertNotNull((new ReportSectionSource(template: $template, section: []))->workingClock);
		self::assertSame(3600, (new ReportSectionSource(template: $template, section: []))->workingClock->secondsBetween(start: self::at('2026-03-09 07:00'), end: self::at('2026-03-09 09:00')));
		self::assertNull((new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']], section: []))->workingClock);
	}
}
