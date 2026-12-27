<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportFiscalYear: a fiscal year is named after the year it ends in, a
 * January start is the calendar year, and a start month outside 1 to 12 is
 * refused.
 *
 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportFiscalYear;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportFiscalYear::class)]
#[UsesClass(ReportPeriod::class)]
final class ReportFiscalYearTest extends TestCase {

	public function testAFiscalYearIsNamedAfterTheYearItEndsIn(): void {
		$july = (new ReportFiscalYear(7))->period(2026);
		$this->assertSame(['2025-07-01', '2026-06-30'], [$july->from, $july->to]);

		$march = (new ReportFiscalYear(3))->period(2024);
		$this->assertSame(['2023-03-01', '2024-02-29'], [$march->from, $march->to]);
	}

	public function testAJanuaryStartIsTheCalendarYear(): void {
		$january = (new ReportFiscalYear(1))->period(2026);
		$this->assertSame(['2026-01-01', '2026-12-31'], [$january->from, $january->to]);
	}

	public function testAStartMonthOutsideOneToTwelveIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new ReportFiscalYear(13);
	}
}
