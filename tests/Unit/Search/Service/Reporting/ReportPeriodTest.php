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
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportPeriod
 */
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
}
