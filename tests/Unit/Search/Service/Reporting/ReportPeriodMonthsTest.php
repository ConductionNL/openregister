<?php

/**
 * ReportPeriodMonths: MONTHS_IN_PERIOD counts the months of the period a date range overlaps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit tests; the signature IS the contract.

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriodMonths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportPeriodMonthsTest extends TestCase {
	public static function ranges(): array {
		return [
			'from July, no end' => ['2026-07-01', null, 6],
			'a mid-month start counts that month' => ['2026-07-31', '', 6],
			'the whole year, open both ends' => [null, null, 12],
			'started before, still running' => ['2019-05-01', null, 12],
			'ended mid-February' => ['2025-01-01', '2026-02-14', 2],
			'one day in March' => ['2026-03-10', '2026-03-10', 1],
			'ended before the period' => ['2020-01-01', '2025-12-31', 0],
			'starts after the period' => ['2027-01-01', null, 0],
			'a date with a time' => ['2026-11-15T08:00:00+01:00', null, 2],
			'end before start' => ['2026-06-01', '2026-05-01', 0],
			'a start that is not a date' => ['soon', null, null],
			'an impossible date' => ['2026-02-30', null, null],
		];
	}

	#[DataProvider('ranges')]
	public function testMonthsOfTheYearARangeCovers(mixed $start, mixed $end, ?int $expected): void {
		$year = new ReportPeriod(from: '2026-01-01', to: '2026-12-31');

		$this->assertSame($expected, ReportPeriodMonths::count(start: $start, end: $end, period: $year));
	}

	public function testAPeriodAcrossTwoYearsCountsBoth(): void {
		$period = new ReportPeriod(from: '2025-11-15', to: '2026-02-01');

		$this->assertSame(4, ReportPeriodMonths::count(start: null, end: null, period: $period));
		$this->assertSame(3, ReportPeriodMonths::count(start: new DateTimeImmutable('2025-12-31'), end: null, period: $period));
	}
}
