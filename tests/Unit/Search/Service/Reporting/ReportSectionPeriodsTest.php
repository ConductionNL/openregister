<?php

/**
 * Tests for ReportSectionPeriods: the periods a report section shows around the requested one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionPeriods;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportSectionPeriods::class)]
#[UsesClass(ReportPeriod::class)]
final class ReportSectionPeriodsTest extends TestCase {

	/**
	 * The periods as from/to label pairs, for comparison.
	 *
	 * @param array<int, ReportPeriod> $periods The periods.
	 *
	 * @return list<string>
	 */
	private static function labels(array $periods): array {
		return array_map(static fn (ReportPeriod $period): string => $period->label(), $periods);
	}//end labels()

	public function testAYearsSectionShowsTheEarlierYearsOldestFirstWithoutTheRequestedOne(): void {
		$period = new ReportPeriod('2026-01-01', '2026-12-31');
		$earlier = (new ReportSectionPeriods($period))->earlier(['years' => 3]);

		$this->assertSame(array_slice(self::labels($period->years(years: 3)), 0, -1), self::labels($earlier));
		$this->assertCount(2, $earlier);
	}//end testAYearsSectionShowsTheEarlierYearsOldestFirstWithoutTheRequestedOne()

	public function testASectionWithoutWholeYearsShowsNoEarlierPeriods(): void {
		$periods = new ReportSectionPeriods(new ReportPeriod('2026-01-01', '2026-12-31'));

		$this->assertSame([], $periods->earlier([]));
		$this->assertSame([], $periods->earlier(['years' => '3']));
	}//end testASectionWithoutWholeYearsShowsNoEarlierPeriods()

	public function testTheComparedPeriodsComePreviousPeriodFirstThenPreviousYear(): void {
		$period = new ReportPeriod('2026-04-01', '2026-06-30');
		$compared = (new ReportSectionPeriods($period))->compared(['compareWithPreviousYear' => true, 'compareWithPreviousPeriod' => true]);

		$this->assertSame([$period->previousPeriod()->label(), $period->previousYear()->label()], self::labels($compared));
	}//end testTheComparedPeriodsComePreviousPeriodFirstThenPreviousYear()

	public function testOnlyATrueFlagAddsAComparedPeriod(): void {
		$period = new ReportPeriod('2026-04-01', '2026-06-30');
		$periods = new ReportSectionPeriods($period);

		$this->assertSame([], $periods->compared([]));
		$this->assertSame([], $periods->compared(['compareWithPreviousPeriod' => 'yes', 'compareWithPreviousYear' => 1]));
		$this->assertSame([$period->previousYear()->label()], self::labels($periods->compared(['compareWithPreviousYear' => true])));
	}//end testOnlyATrueFlagAddsAComparedPeriod()
}//end class
