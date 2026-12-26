<?php

/**
 * Direct tests for ReportConditionValues: how a report condition compares two values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionValues;
use OCA\OpenRegister\Search\Service\Reporting\ReportValuePair;
use PHPUnit\Framework\TestCase;

/**
 * Empty values, numbers, text, dates by instant and by day, and every operator.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportConditionValues
 */
final class ReportConditionValuesTest extends TestCase {

	/**
	 * Compare two values.
	 *
	 * @param mixed  $left     The left value.
	 * @param string $operator The operator.
	 * @param mixed  $right    The right value.
	 * @param bool   $byDay    Whether dates compare by calendar day.
	 *
	 * @return bool
	 */
	private static function holds(mixed $left, string $operator, mixed $right, bool $byDay=false): bool {
		return (new ReportConditionValues())->compareValues(pair: new ReportValuePair(values: [$left, $right], byDay: $byDay), operator: $operator);
	}//end holds()

	/**
	 * A comparison with a `today` side compares days.
	 *
	 * @return void
	 */
	public function testATodaySideComparesDays(): void {
		$values = new ReportConditionValues();

		$this->assertTrue($values->comparesDays(node: ['left' => ['today' => true], 'right' => ['var' => 'deadline']]));
		$this->assertTrue($values->comparesDays(node: ['left' => ['var' => 'deadline'], 'right' => ['today' => true]]));
		$this->assertFalse($values->comparesDays(node: ['left' => ['var' => 'a'], 'right' => ['today' => false]]));
	}//end testATodaySideComparesDays()

	/**
	 * Null, the empty string and the empty list are empty, and an empty side makes every comparison false, `!=` too.
	 *
	 * @return void
	 */
	public function testAnEmptySideNeverHolds(): void {
		$values = new ReportConditionValues();
		foreach ([null, '', []] as $empty) {
			$this->assertTrue($values->isEmptyValue(value: $empty));
			foreach (['=', '!=', '<', '>='] as $operator) {
				$this->assertFalse(self::holds($empty, $operator, 5), json_encode([$empty, $operator]));
				$this->assertFalse(self::holds(5, $operator, $empty), json_encode([$operator, $empty]));
			}
		}

		$this->assertFalse($values->isEmptyValue(value: 0));
		$this->assertFalse($values->isEmptyValue(value: '0'));
	}//end testAnEmptySideNeverHolds()

	/**
	 * Numbers, also as numeric strings, compare as numbers under every operator; an unknown operator means "differs".
	 *
	 * @return void
	 */
	public function testNumbersCompareNumerically(): void {
		$this->assertTrue(self::holds('9', '<', '10'));
		$this->assertTrue(self::holds(10, '<=', 10.0));
		$this->assertTrue(self::holds('2.5', '>', 2));
		$this->assertTrue(self::holds(3, '>=', '3'));
		$this->assertTrue(self::holds('7', '=', 7.0));
		$this->assertFalse(self::holds(7, '!=', '7'));
		$this->assertTrue(self::holds(7, '<>', 8));
		$this->assertFalse(self::holds(8, '<', 8));
	}//end testNumbersCompareNumerically()

	/**
	 * Text compares byte-wise, so "10" is not below "9" only because one side is no number.
	 *
	 * @return void
	 */
	public function testTextComparesAsText(): void {
		$this->assertTrue(self::holds('appel', '<', 'banaan'));
		$this->assertTrue(self::holds('open', '=', 'open'));
		$this->assertTrue(self::holds('Open', '!=', 'open'));
		$this->assertTrue(self::holds('10a', '<', '9'));
		$this->assertTrue(self::holds(true, '=', '1'));
	}//end testTextComparesAsText()

	/**
	 * A list that is not empty cannot be ordered against a value, so nothing holds.
	 *
	 * @return void
	 */
	public function testAListCannotBeOrdered(): void {
		$this->assertFalse(self::holds(['a'], '=', 'a'));
		$this->assertFalse(self::holds('a', '!=', ['b']));
	}//end testAListCannotBeOrdered()

	/**
	 * Two dates compare by instant; a date against a non-date cannot be ordered, and neither can an unreadable date.
	 *
	 * @return void
	 */
	public function testDatesCompareByInstant(): void {
		$this->assertTrue(self::holds('2026-12-01T10:00:00+00:00', '<', '2026-12-01T11:00:00+00:00'));
		$this->assertTrue(self::holds(new DateTimeImmutable('2026-12-01T12:00:00+01:00'), '=', '2026-12-01T11:00:00+00:00'));
		$this->assertFalse(self::holds('2026-12-01', '!=', 'morgen'));
		$this->assertFalse(self::holds('2026-12-01', '!=', 5));
		$this->assertFalse(self::holds('2026-99-99', '<', '2026-12-01'));
	}//end testDatesCompareByInstant()

	/**
	 * By day, two moments on one calendar day are equal, read in the zone of the date object on either side.
	 *
	 * @return void
	 */
	public function testByDayTheDateObjectsZoneDecidesTheDay(): void {
		$amsterdam = new DateTimeZone('Europe/Amsterdam');
		$today     = new DateTimeImmutable('2026-12-01T00:30:00', $amsterdam);

		// 23:45 UTC on 30 November is 00:45 on 1 December in Amsterdam.
		$this->assertTrue(self::holds($today, '=', '2026-11-30T23:45:00+00:00', byDay: true));
		// With the date object on the right, its zone still decides: 23:30 UTC on 1 December is 2 December in Amsterdam.
		$this->assertTrue(self::holds('2026-12-01T23:30:00+00:00', '=', new DateTimeImmutable('2026-12-02T10:00:00', $amsterdam), byDay: true));
		$this->assertFalse(self::holds($today, '=', '2026-11-30T23:45:00+00:00'));

		// Two strings take the left one's zone: 23:45 UTC is still 30 November.
		$this->assertTrue(self::holds('2026-11-30T23:45:00+00:00', '<', '2026-12-01T00:30:00+00:00', byDay: true));
		$this->assertTrue(self::holds('2026-12-01T08:00:00+00:00', '=', '2026-12-01T20:00:00+00:00', byDay: true));
	}//end testByDayTheDateObjectsZoneDecidesTheDay()
}//end class
