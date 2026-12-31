<?php

/**
 * Unit test of the report condition: parsing and evaluation per object.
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
use DateTimeZone;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The condition a report section counts, classifies or lists objects by.
 *
 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
 */
class ReportConditionTest extends TestCase {

	/**
	 * The render date used by every test: 25 December 2026 in Amsterdam.
	 *
	 * @return DateTimeImmutable
	 */
	private static function today(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-25 10:00:00', new DateTimeZone('Europe/Amsterdam'));
	}//end today()

	/**
	 * Only open objects whose deadline lies before the render date are overdue.
	 *
	 * @return void
	 */
	public function testOverdueCountsOnlyOpenObjectsWithAPastDeadline(): void {
		$condition = new ReportCondition('doneAt IS NULL AND deadline < TODAY');
		$rows = [
			['deadline' => '2026-12-01', 'doneAt' => null],
			['deadline' => '2026-12-24T23:00:00+01:00', 'doneAt' => ''],
			['deadline' => '2026-12-25', 'doneAt' => null],
			['deadline' => '2026-12-01', 'doneAt' => '2026-12-02'],
			['deadline' => '2027-01-10', 'doneAt' => null],
			['deadline' => null, 'doneAt' => null],
		];

		$matched = array_keys(array_filter($rows, fn (array $row): bool => $condition->matches($row, self::today())));

		$this->assertSame([0, 1], $matched);
	}//end testOverdueCountsOnlyOpenObjectsWithAPastDeadline()

	/**
	 * A comparison of two fields needs both filled.
	 *
	 * @return void
	 */
	public function testTwoFieldsCompareOnlyWhenBothAreFilled(): void {
		$condition = new ReportCondition('doneAt <= deadline');

		$this->assertTrue($condition->matches(['doneAt' => '2026-03-01', 'deadline' => '2026-03-01'], self::today()));
		$this->assertTrue($condition->matches(['doneAt' => '2026-02-01T12:00:00Z', 'deadline' => '2026-03-01'], self::today()));
		$this->assertFalse($condition->matches(['doneAt' => '2026-03-02', 'deadline' => '2026-03-01'], self::today()));
		$this->assertFalse($condition->matches(['doneAt' => null, 'deadline' => '2026-03-01'], self::today()));
		$this->assertFalse($condition->matches(['doneAt' => '2026-03-01'], self::today()));
		$this->assertSame(['doneAt', 'deadline'], $condition->fields());
	}//end testTwoFieldsCompareOnlyWhenBothAreFilled()

	/**
	 * Every operator, against numbers, text and metadata.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function operators(): array {
		return [
			'less' => ['amount < 10', true],
			'less or equal' => ['amount <= 5', true],
			'greater' => ['amount > 5', false],
			'greater or equal' => ['amount >= 5', true],
			'equal text' => ["status = 'open'", true],
			'not equal text' => ['status != "open"', false],
			'not equal, other spelling' => ["status <> 'closed'", true],
			'is not null' => ['status is not null', true],
			'metadata field' => ["@self.owner = 'anna'", true],
			'or' => ["status = 'closed' OR amount = 5", true],
			'and before or' => ["status = 'closed' AND amount = 5 OR amount = 6", false],
			'brackets' => ["status = 'closed' AND (amount = 5 OR amount = 6)", false],
			'brackets, true' => ["(status = 'closed' OR amount = 5) AND status IS NOT NULL", true],
			'negative number' => ['amount > -1', true],
			'text order' => ["status < 'p'", true],
		];
	}//end operators()

	/**
	 * Every operator gives the expected answer.
	 *
	 * @param string $condition The condition.
	 * @param bool   $expected  Whether the object meets it.
	 *
	 * @return void
	 */
	#[DataProvider('operators')]
	public function testEveryOperator(string $condition, bool $expected): void {
		$row = ['amount' => 5, 'status' => 'open', '@self' => ['owner' => 'anna']];

		$this->assertSame($expected, (new ReportCondition($condition))->matches($row, self::today()));
	}//end testEveryOperator()

	/**
	 * TODAY compares calendar days in the render date's time zone.
	 *
	 * @return void
	 */
	public function testTodayComparesCalendarDaysInTheRenderTimeZone(): void {
		$condition = new ReportCondition('deadline = TODAY');

		$this->assertTrue($condition->matches(['deadline' => '2026-12-25'], self::today()));
		$this->assertTrue($condition->matches(['deadline' => '2026-12-24T23:30:00Z'], self::today()));
		$this->assertFalse($condition->matches(['deadline' => '2026-12-24T22:30:00Z'], self::today()));
		$this->assertTrue((new ReportCondition('TODAY > deadline'))->matches(['deadline' => '2026-12-24'], self::today()));
	}//end testTodayComparesCalendarDaysInTheRenderTimeZone()

	/**
	 * A date compared with something that is not a date does not match.
	 *
	 * @return void
	 */
	public function testADateAgainstTextThatIsNoDateDoesNotMatch(): void {
		$this->assertFalse((new ReportCondition('deadline < TODAY'))->matches(['deadline' => 'soon'], self::today()));
		$this->assertFalse((new ReportCondition("deadline = 'x'"))->matches(['deadline' => '2026-12-01'], self::today()));
		$this->assertFalse((new ReportCondition("tags = 'x'"))->matches(['tags' => ['a']], self::today()));
		$this->assertTrue((new ReportCondition('tags IS NULL'))->matches(['tags' => []], self::today()));
	}//end testADateAgainstTextThatIsNoDateDoesNotMatch()

	/**
	 * Malformed conditions are refused with a reason.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function malformed(): array {
		return [
			'empty' => ['   '],
			'unknown character' => ['amount # 5'],
			'no comparison' => ['amount'],
			'missing value' => ['amount <'],
			'open bracket' => ['(amount < 5'],
			'stray bracket' => ['amount < 5)'],
			'is without null' => ['amount IS 5'],
			'keyword as value' => ['amount < AND'],
			'operator first' => ['< 5'],
		];
	}//end malformed()

	/**
	 * A malformed condition is refused.
	 *
	 * @param string $condition The condition.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedConditionIsRefused(string $condition): void {
		$this->expectException(InvalidArgumentException::class);

		new ReportCondition($condition);
	}//end testAMalformedConditionIsRefused()

	/**
	 * Objects whose own date range overlaps the period, with an open start or end, are the ones employed in it.
	 *
	 * @return void
	 */
	public function testThePeriodBoundsSelectTheRangesThatOverlapIt(): void {
		$condition = new ReportCondition('(startDate IS NULL OR startDate <= PERIOD_END) AND (endDate IS NULL OR endDate >= period_start)');
		$year = new ReportPeriod(from: '2026-01-01', to: '2026-12-31');
		$rows = [
			['startDate' => '2026-07-01', 'endDate' => null],
			['startDate' => '2019-01-01', 'endDate' => '2026-01-01'],
			['startDate' => '2026-12-31T23:30:00+01:00', 'endDate' => ''],
			['startDate' => null, 'endDate' => null],
			['startDate' => '2019-01-01', 'endDate' => '2025-12-31'],
			['startDate' => '2027-01-01', 'endDate' => null],
		];

		$inYear  = $condition->forPeriod($year);
		$matched = array_keys(array_filter($rows, fn (array $row): bool => $inYear->matches($row, self::today())));

		$this->assertSame([0, 1, 2, 3], $matched);
		$this->assertSame(['startDate', 'endDate'], $condition->fields());
		$this->assertFalse($condition->matches($rows[0], self::today()), 'the condition itself keeps no period');
	}//end testThePeriodBoundsSelectTheRangesThatOverlapIt()

	/**
	 * Without a period, a comparison with its bounds is false, as with an empty field.
	 *
	 * @return void
	 */
	public function testWithoutAPeriodItsBoundsCompareFalse(): void {
		$condition = new ReportCondition('startDate <= PERIOD_END');

		$this->assertFalse($condition->matches(['startDate' => '2026-01-01'], self::today()));
	}//end testWithoutAPeriodItsBoundsCompareFalse()

	/**
	 * `NOW - 6h` compares moments, so a run started 6.5 hours before the render is listed and one started 5.5 hours before is not.
	 *
	 * @return void
	 */
	public function testNowWithAnHourOffsetComparesMoments(): void {
		$now       = new DateTimeImmutable('2026-12-25 07:00:00', new DateTimeZone('Europe/Amsterdam'));
		$condition = new ReportCondition("status = 'running' AND startedAt < NOW - 6h");

		$this->assertTrue($condition->matches(['status' => 'running', 'startedAt' => '2026-12-25T00:30:00+01:00'], $now));
		$this->assertFalse($condition->matches(['status' => 'running', 'startedAt' => '2026-12-25T01:30:00+01:00'], $now));
		$this->assertFalse($condition->matches(['status' => 'succeeded', 'startedAt' => '2026-12-25T00:30:00+01:00'], $now));
		$this->assertSame(['status', 'startedAt'], $condition->fields());
	}//end testNowWithAnHourOffsetComparesMoments()

	/**
	 * `NOW` without an offset is the render moment itself, and `+ 2h` lies after it.
	 *
	 * @return void
	 */
	public function testNowWithoutAndWithAPositiveOffset(): void {
		$now = new DateTimeImmutable('2026-12-25 07:00:00', new DateTimeZone('Europe/Amsterdam'));

		$this->assertTrue((new ReportCondition('dueAt < NOW'))->matches(['dueAt' => '2026-12-25T06:59:00+01:00'], $now));
		$this->assertFalse((new ReportCondition('dueAt < NOW'))->matches(['dueAt' => '2026-12-25T07:01:00+01:00'], $now));
		$this->assertTrue((new ReportCondition('dueAt < NOW +2h'))->matches(['dueAt' => '2026-12-25T08:30:00+01:00'], $now));
	}//end testNowWithoutAndWithAPositiveOffset()

	/**
	 * A date without a time counts as midnight in the instance's default time zone (UTC on Nextcloud) when compared with `NOW`.
	 *
	 * @return void
	 */
	public function testADateOnlyFieldCountsAsMidnightAgainstNow(): void {
		$zone = date_default_timezone_get();
		date_default_timezone_set('UTC');
		try {
			$now = new DateTimeImmutable('2026-12-25 07:00:00', new DateTimeZone('Europe/Amsterdam'));

			$this->assertTrue((new ReportCondition('dueAt < NOW - 5h'))->matches(['dueAt' => '2026-12-25'], $now));
			$this->assertFalse((new ReportCondition('dueAt < NOW - 6h'))->matches(['dueAt' => '2026-12-25'], $now));
		} finally {
			date_default_timezone_set($zone);
		}
	}//end testADateOnlyFieldCountsAsMidnightAgainstNow()

	/**
	 * An hour offset that does not follow NOW is refused.
	 *
	 * @return void
	 */
	public function testAnOffsetWithoutNowIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new ReportCondition('startedAt < - 6h');
	}//end testAnOffsetWithoutNowIsRefused()
}//end class
