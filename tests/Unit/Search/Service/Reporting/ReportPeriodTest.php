<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportPeriod directly: only real Y-m-d dates and an end not before the
 * start are accepted; the previous year is the same calendar days a year
 * earlier, with 29 February read as 28 February (before, modify('-1 year')
 * rolled it to 1 March, so the year before February 2024 reached into March
 * 2023); the exclusive end, the label (year, month or range) and narrowing a
 * filter.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
final class ReportPeriodTest extends TestCase {

	public function testThePreviousYearOfALeapFebruaryStaysInFebruary(): void {
		$previous = (new ReportPeriod('2024-02-01', '2024-02-29'))->previousYear();

		$this->assertSame(['2023-02-01', '2023-02-28'], [$previous->from, $previous->to]);
		$this->assertSame('2023-02', $previous->label());
	}

	public function testThePreviousYearOfOrdinaryDays(): void {
		$year = (new ReportPeriod('2026-01-01', '2026-12-31'))->previousYear();
		$this->assertSame(['2025-01-01', '2025-12-31'], [$year->from, $year->to]);

		$leapDay = (new ReportPeriod('2024-02-29', '2024-03-01'))->previousYear();
		$this->assertSame(['2023-02-28', '2023-03-01'], [$leapDay->from, $leapDay->to]);

		$intoLeap = (new ReportPeriod('2025-02-01', '2025-02-28'))->previousYear();
		$this->assertSame(['2024-02-01', '2024-02-28'], [$intoLeap->from, $intoLeap->to]);
	}

	/**
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function testThePreviousPeriodOfWholeMonthsStepsBackByWholeMonths(): void {
		$quarter = (new ReportPeriod('2026-04-01', '2026-06-30'))->previousPeriod();
		$this->assertSame(['2026-01-01', '2026-03-31'], [$quarter->from, $quarter->to]);

		$firstQuarter = (new ReportPeriod('2026-01-01', '2026-03-31'))->previousPeriod();
		$this->assertSame(['2025-10-01', '2025-12-31'], [$firstQuarter->from, $firstQuarter->to]);

		$march = (new ReportPeriod('2024-03-01', '2024-03-31'))->previousPeriod();
		$this->assertSame(['2024-02-01', '2024-02-29'], [$march->from, $march->to]);

		$year = (new ReportPeriod('2026-01-01', '2026-12-31'))->previousPeriod();
		$this->assertSame(['2025-01-01', '2025-12-31'], [$year->from, $year->to]);
	}

	/**
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function testThePreviousPeriodOfOtherDaysStepsBackByTheSameNumberOfDays(): void {
		$week = (new ReportPeriod('2026-03-09', '2026-03-15'))->previousPeriod();
		$this->assertSame(['2026-03-02', '2026-03-08'], [$week->from, $week->to]);

		$day = (new ReportPeriod('2026-03-01', '2026-03-01'))->previousPeriod();
		$this->assertSame(['2026-02-28', '2026-02-28'], [$day->from, $day->to]);
	}

	/**
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function testYearsListsThePeriodAndTheYearsBeforeItOldestFirst(): void {
		$labels = array_map(
			static fn (ReportPeriod $period): string => $period->label(),
			(new ReportPeriod('2026-01-01', '2026-12-31'))->years(5)
		);
		$this->assertSame(['2022', '2023', '2024', '2025', '2026'], $labels);
		$this->assertCount(1, (new ReportPeriod('2026-01-01', '2026-12-31'))->years(1));

		$this->expectException(InvalidArgumentException::class);
		(new ReportPeriod('2026-01-01', '2026-12-31'))->years(0);
	}

	public function testExclusiveEndAndLabel(): void {
		$this->assertSame('2027-01-01', (new ReportPeriod('2026-01-01', '2026-12-31'))->exclusiveEnd());
		$this->assertSame('2026', (new ReportPeriod('2026-01-01', '2026-12-31'))->label());
		$this->assertSame('2024-02', (new ReportPeriod('2024-02-01', '2024-02-29'))->label());
		$this->assertSame('2024-02-01/2024-02-28', (new ReportPeriod('2024-02-01', '2024-02-28'))->label());
		$this->assertSame('2026-01-02/2026-12-31', (new ReportPeriod('2026-01-02', '2026-12-31'))->label());
		$this->assertSame('2026-03-05/2026-03-05', (new ReportPeriod('2026-03-05', '2026-03-05'))->label());
	}

	public function testNarrowKeepsAnExistingCondition(): void {
		$period = new ReportPeriod('2026-01-01', '2026-01-31');

		$this->assertSame(
			['status' => 'open', 'created' => ['gte' => '2026-01-01', 'lt' => '2026-02-01']],
			$period->narrow(['status' => 'open'], 'created')
		);
		$this->assertSame(
			['created' => ['eq' => '2026-01-15', 'gte' => '2026-01-01', 'lt' => '2026-02-01']],
			$period->narrow(['created' => '2026-01-15'], 'created')
		);
		$this->assertSame(
			['created' => ['ne' => null, 'gte' => '2026-01-01', 'lt' => '2026-02-01']],
			$period->narrow(['created' => ['ne' => null, 'gte' => '2020-01-01']], 'created')
		);
	}

	public function testACumulativeNarrowCapsOnlyTheUpperEnd(): void {
		$period = new ReportPeriod('2026-01-01', '2026-09-30');

		$this->assertSame(
			['postingDate' => ['lt' => '2026-10-01']],
			$period->cap(filter: [], field: 'postingDate')
		);
		$this->assertSame(
			['postingDate' => ['gte' => '2025-01-01', 'lte' => '2026-09-30', 'lt' => '2026-10-01']],
			$period->cap(filter: ['postingDate' => ['gte' => '2025-01-01', 'lte' => '2026-09-30']], field: 'postingDate')
		);
		$this->assertSame(
			['postingDate' => ['gte' => '2026-01-01', 'lt' => '2026-10-01']],
			$period->narrow(filter: ['postingDate' => ['gte' => '2025-01-01']], field: 'postingDate')
		);
	}

	public function testACumulativeCapKeepsAnEarlierOwnEnd(): void {
		$period = new ReportPeriod('2026-01-01', '2026-09-30');

		$this->assertSame(
			['postingDate' => ['lt' => '2026-06-01']],
			$period->cap(filter: ['postingDate' => ['lt' => '2026-06-01']], field: 'postingDate')
		);
		$this->assertSame(
			['postingDate' => ['gte' => '2026-01-01', 'lt' => '2026-10-01']],
			$period->cap(filter: ['postingDate' => ['gte' => '2026-01-01', 'lt' => '2027-01-01']], field: 'postingDate')
		);
	}

	public function testACumulativeCapRefusesAnOwnEndThatIsNotADate(): void {
		$this->expectException(\InvalidArgumentException::class);

		(new ReportPeriod('2026-01-01', '2026-09-30'))->cap(filter: ['postingDate' => ['lt' => ['$param' => 'asOf']]], field: 'postingDate');
	}

	public function testOnlyRealDatesInOrderAreAccepted(): void {
		$cases = [
			['2026-02-30', '2026-03-01', '`dateRange.from` MUST be a date (Y-m-d)'],
			['2026-1-01', '2026-03-01', '`dateRange.from` MUST be a date (Y-m-d)'],
			['2026-01-01', '2026-13-01', '`dateRange.to` MUST be a date (Y-m-d)'],
			['2026-01-01', 'today', '`dateRange.to` MUST be a date (Y-m-d)'],
			['2026-01-02', '2026-01-01', '`dateRange.to` MUST NOT precede `dateRange.from`'],
		];
		foreach ($cases as [$from, $to, $message]) {
			try {
				new ReportPeriod($from, $to);
				$this->fail($from.'..'.$to.' should be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame($message, $e->getMessage());
			}
		}
	}

	public function testALabelledSeriesHasEveryMonthOfThePeriodWithTheCountsKept(): void {
		$series = (new ReportPeriod('2026-01-01', '2026-03-31'))->labelledSeries(
			[['key' => '2026-02-01T00:00:00Z', 'value' => 4]],
			'month'
		);

		$this->assertSame(['2026-01', '2026-02', '2026-03'], array_column($series, 'key'));
		$this->assertSame(4, $series[1]['value']);
	}
	/**
	 * The last 24 hours before 07:00 run from 07:00 the day before, and the date filter uses the moments.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	public function testTheLastHoursEndAtTheRunAndFilterOnMoments(): void {
		$period = ReportPeriod::lastHours(end: new \DateTimeImmutable('2026-11-13T07:00:00+00:00'), hours: 24);

		$this->assertTrue($period->isHours());
		$this->assertSame('2026-11-12', $period->from);
		$this->assertSame('2026-11-13', $period->to);
		$this->assertSame(
			['startedAt' => ['gte' => '2026-11-12T07:00:00Z', 'lt' => '2026-11-13T07:00:00Z']],
			$period->narrow(filter: [], field: 'startedAt')
		);
	}

	/**
	 * The period before a period of hours is the same number of hours just before it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	public function testThePreviousPeriodOfHoursIsTheHoursBefore(): void {
		$previous = ReportPeriod::lastHours(end: new \DateTimeImmutable('2026-11-13T09:00:00+02:00'), hours: 6)->previousPeriod();

		$this->assertSame('2026-11-12T19:00:00Z', $previous->fromMoment);
		$this->assertSame('2026-11-13T01:00:00Z', $previous->toMoment);
	}

	/**
	 * A period of whole days keeps filtering on days and has no moments.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	public function testAPeriodOfDaysHasNoMoments(): void {
		$period = new ReportPeriod(from: '2026-11-12', to: '2026-11-12');

		$this->assertFalse($period->isHours());
		$this->assertNull($period->fromMoment);
		$this->assertSame(['d' => ['gte' => '2026-11-12', 'lt' => '2026-11-13']], $period->narrow(filter: [], field: 'd'));
	}

	/**
	 * Hours outside 1 to 168 are refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	public function testHoursOutsideTheRangeAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		ReportPeriod::lastHours(end: new \DateTimeImmutable('2026-11-13T07:00:00Z'), hours: 169);
	}
}
