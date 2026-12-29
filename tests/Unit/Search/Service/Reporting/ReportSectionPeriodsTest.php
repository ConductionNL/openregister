<?php

/**
 * The periods a section shows besides the requested one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionPeriods;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportSectionPeriods::class)]
#[UsesClass(ReportPeriod::class)]
class ReportSectionPeriodsTest extends TestCase {

	public function testASectionWithoutYearsHasNoEarlierPeriods(): void {
		$this->assertSame([], (new ReportSectionPeriods())->earlier(['type' => 'total'], $this->period()));
	}

	public function testASectionWithYearsShowsTheYearsBeforeOldestFirst(): void {
		$earlier = (new ReportSectionPeriods())->earlier(['years' => 3], $this->period());

		$this->assertSame(['2024-01-01', '2025-01-01'], array_map(static fn (ReportPeriod $p): string => $p->from, $earlier));
	}

	public function testComparedPeriodsComeAsThePreviousPeriodThenThePreviousYear(): void {
		$section  = ['compareWithPreviousYear' => true, 'compareWithPreviousPeriod' => true];
		$compared = (new ReportSectionPeriods())->compared($section, $this->period());

		$this->assertSame(['2025-10-01', '2025-01-01'], array_map(static fn (ReportPeriod $p): string => $p->from, $compared));
	}

	public function testEachComparedPeriodIsNamedByItsComparison(): void {
		$section     = ['compareWithPreviousYear' => true, 'compareWithPreviousPeriod' => true];
		$comparisons = (new ReportSectionPeriods())->comparisons($section, $this->period());

		$this->assertSame([ReportSectionPeriods::PREVIOUS_PERIOD, ReportSectionPeriods::PREVIOUS_YEAR], array_keys($comparisons));
		$this->assertSame('2025-01-01', $comparisons[ReportSectionPeriods::PREVIOUS_YEAR]->from);
	}

	public function testASectionWithoutComparisonsHasNoComparedPeriods(): void {
		$this->assertSame([], (new ReportSectionPeriods())->compared(['type' => 'total'], $this->period()));
	}

	private function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-03-31');
	}
}
