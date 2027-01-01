<?php

/**
 * Unit tests for ReportSectionPeriods: the periods a section shows beside the requested one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionPeriods;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionPeriods::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
class ReportSectionPeriodsTest extends TestCase {

	private static function labels(array $periods): array {
		return array_map(static fn (ReportPeriod $period): string => $period->from.'..'.$period->to, $periods);
	}

	public function testASectionWithoutYearsOrComparisonsShowsOnlyItsOwnPeriod(): void {
		$periods = new ReportSectionPeriods();
		$year = new ReportPeriod('2026-01-01', '2026-12-31');

		$this->assertSame([], $periods->earlier([], $year));
		$this->assertSame([], $periods->compared([], $year));
		$this->assertSame([], $periods->earlier(['years' => '3'], $year), 'years must be an integer');
	}

	public function testAYearsSectionShowsTheYearsBeforeThePeriodOldestFirst(): void {
		$earlier = (new ReportSectionPeriods())->earlier(['years' => 3], new ReportPeriod('2026-01-01', '2026-12-31'));

		$this->assertSame(['2024-01-01..2024-12-31', '2025-01-01..2025-12-31'], self::labels($earlier));
	}

	public function testEachComparedPeriodIsNamedByItsComparison(): void {
		$section     = ['compareWithPreviousYear' => true, 'compareWithPreviousPeriod' => true];
		$comparisons = (new ReportSectionPeriods())->comparisons($section, new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame([ReportSectionPeriods::PREVIOUS_PERIOD, ReportSectionPeriods::PREVIOUS_YEAR], array_keys($comparisons));
		$this->assertSame('2025-01-01', $comparisons[ReportSectionPeriods::PREVIOUS_YEAR]->from);
	}

	public function testAComparingSectionShowsThePreviousPeriodThenThePreviousYear(): void {
		$compared = (new ReportSectionPeriods())->compared(
			['compareWithPreviousPeriod' => true, 'compareWithPreviousYear' => true],
			new ReportPeriod('2026-04-01', '2026-06-30')
		);

		$this->assertSame(['2026-01-01..2026-03-31', '2025-04-01..2025-06-30'], self::labels($compared));
	}

	public function testOnlyTheComparisonsThatAreTrueAreShown(): void {
		$quarter = new ReportPeriod('2026-04-01', '2026-06-30');

		$compared = (new ReportSectionPeriods())->compared(['compareWithPreviousYear' => true, 'compareWithPreviousPeriod' => 'yes'], $quarter);

		$this->assertSame(['2025-04-01..2025-06-30'], self::labels($compared));
	}

	public function testYearsFromOneToTheMostAreAcceptedAndAMissingYearsIsFine(): void {
		$periods = new ReportSectionPeriods(mostYears: 5);
		$periods->assertYears([], 0);
		$periods->assertYears(['years' => 1], 0);
		$periods->assertYears(['years' => 5], 0);

		$this->addToAssertionCount(3);
	}

	public function testYearsOutsideTheRangeOrNotAWholeNumberAreRefusedNamingTheSection(): void {
		foreach ([0, 6, '3', 2.5] as $years) {
			try {
				(new ReportSectionPeriods(mostYears: 5))->assertYears(['years' => $years], 'trend');
				$this->fail('years '.var_export($years, true).' must be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('Section trend: `years` MUST be a whole number from 1 to 5', $e->getMessage());
			}
		}
	}

	/**
	 * A key with runs in the previous period and none in the period is listed with its previous value; a key in both is not.
	 *
	 * @return void
	 */
	public function testMissingFromPeriodListsOnlyKeysThatDroppedOut(): void {
		$periods  = new ReportSectionPeriods();
		$current  = [['key' => 'B', 'value' => 24], ['key' => 'C', 'value' => 0]];
		$previous = [['key' => 'A', 'value' => 12], ['key' => 'B', 'value' => 20], ['key' => 'C', 'value' => 3], ['key' => 'D', 'value' => 0]];

		$this->assertSame([['key' => 'A', 'value' => 12], ['key' => 'C', 'value' => 3]], $periods->missingFromPeriod($current, $previous));
		$this->assertSame([], $periods->missingFromPeriod($current, []));
	}

	/**
	 * Only a grouped section with both `missingFromPeriod` and `compareWithPreviousPeriod` lists missing keys.
	 *
	 * @return void
	 */
	public function testListsMissingKeysNeedsTheComparisonPeriod(): void {
		$periods = new ReportSectionPeriods();

		$this->assertTrue($periods->listsMissingKeys(['type' => 'grouped', 'missingFromPeriod' => true, 'compareWithPreviousPeriod' => true]));
		$this->assertFalse($periods->listsMissingKeys(['type' => 'grouped', 'missingFromPeriod' => true]));
		$this->assertFalse($periods->listsMissingKeys(['type' => 'grouped', 'missingFromPeriod' => 'yes', 'compareWithPreviousPeriod' => true]));
		$this->assertFalse($periods->listsMissingKeys(['type' => 'grouped', 'compareWithPreviousPeriod' => true]));
		$this->assertFalse($periods->listsMissingKeys(['type' => 'total', 'missingFromPeriod' => true, 'compareWithPreviousPeriod' => true]));
	}
}
