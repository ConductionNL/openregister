<?php

/**
 * ReportConditionValues: how a report condition compares two values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the report condition value comparison.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionValues;
use OCA\OpenRegister\Search\Service\Reporting\ReportValuePair;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Numbers, text and dates, each operator, and the values that never compare.
 */
class ReportConditionValuesTest extends TestCase {

	private ReportConditionValues $values;

	protected function setUp(): void {
		$this->values = new ReportConditionValues();
	}

	private function compare(mixed $left, mixed $right, string $operator, bool $byDay=false): bool {
		return $this->values->compareValues(new ReportValuePair([$left, $right], $byDay), $operator);
	}

	public function testComparesDaysWhenEitherSideIsToday(): void {
		$this->assertTrue($this->values->comparesDays(['left' => ['today' => true], 'right' => ['field' => 'x']]));
		$this->assertTrue($this->values->comparesDays(['left' => ['field' => 'x'], 'right' => ['today' => true]]));
		$this->assertFalse($this->values->comparesDays(['left' => ['today' => false], 'right' => ['field' => 'x']]));
	}

	public function testEmptyValues(): void {
		$this->assertTrue($this->values->isEmptyValue(null));
		$this->assertTrue($this->values->isEmptyValue(''));
		$this->assertTrue($this->values->isEmptyValue([]));
		$this->assertFalse($this->values->isEmptyValue(0));
		$this->assertFalse($this->values->isEmptyValue('0'));
	}

	/**
	 * Each operator on a smaller, an equal and a larger number.
	 *
	 * @return array<string, array{string, array{bool, bool, bool}}>
	 */
	public static function operators(): array {
		return [
			'less' => ['<', [true, false, false]],
			'at most' => ['<=', [true, true, false]],
			'more' => ['>', [false, false, true]],
			'at least' => ['>=', [false, true, true]],
			'equal' => ['=', [false, true, false]],
			'not equal' => ['!=', [true, false, true]],
		];
	}

	/**
	 * @param string                    $operator The operator.
	 * @param array{bool, bool, bool}   $expected Its verdict for 2 vs 10, 10 vs 10 and 10 vs 2.
	 */
	#[DataProvider('operators')]
	public function testEachOperatorOnNumbers(string $operator, array $expected): void {
		$this->assertSame(
			$expected,
			[$this->compare(2, 10, $operator), $this->compare('10', 10.0, $operator), $this->compare(10, '2', $operator)]
		);
	}

	public function testNumericStringsCompareAsNumbersNotText(): void {
		$this->assertTrue($this->compare('9', '10', '<'));
		$this->assertTrue($this->compare('1e1', '10', '='));
	}

	public function testTextComparesAlphabetically(): void {
		$this->assertTrue($this->compare('apple', 'banana', '<'));
		$this->assertTrue($this->compare('pear', 'pear', '='));
		$this->assertFalse($this->compare('Pear', 'pear', '='));
	}

	public function testAnEmptySideNeverMatches(): void {
		$this->assertFalse($this->compare(null, 5, '!='));
		$this->assertFalse($this->compare(5, '', '!='));
		$this->assertFalse($this->compare([], [], '='));
	}

	public function testNonScalarValuesNeverMatch(): void {
		$this->assertFalse($this->compare(['a'], 'a', '!='));
		$this->assertFalse($this->compare('a', ['a'], '!='));
	}

	public function testADateAgainstANonDateNeverMatches(): void {
		$this->assertFalse($this->compare('2026-12-01', 'tomorrow', '!='));
		$this->assertFalse($this->compare(5, new DateTimeImmutable('2026-12-01'), '!='));
	}

	public function testDatesCompareByMoment(): void {
		$this->assertTrue($this->compare('2026-12-01T10:00:00+00:00', '2026-12-01T11:00:00+00:00', '<'));
		$this->assertTrue($this->compare(new DateTimeImmutable('2026-12-01T12:00:00+01:00'), '2026-12-01T11:00:00+00:00', '='));
		$this->assertFalse($this->compare('2026-12-01T10:00:00+00:00', '2026-12-01T11:00:00+00:00', '='));
	}

	public function testAnUnparseableDateNeverMatches(): void {
		$this->assertFalse($this->compare('2026-13-45 nonsense', '2026-12-01', '!='));
	}

	public function testByDayIgnoresTheTimeOfDay(): void {
		$this->assertTrue($this->compare('2026-12-01T08:00:00+00:00', '2026-12-01T20:00:00+00:00', '=', true));
		$this->assertTrue($this->compare('2026-12-01T20:00:00+00:00', '2026-12-02T08:00:00+00:00', '<', true));
	}

	public function testByDayUsesTheZoneOfADateObject(): void {
		$amsterdam = new DateTimeImmutable('2026-12-02T00:30:00', new DateTimeZone('Europe/Amsterdam'));

		// 2026-12-01T23:30Z is already 2 December in Amsterdam.
		$this->assertTrue($this->compare($amsterdam, '2026-12-01T23:30:00+00:00', '=', true));
		// With the date object on the right its zone still decides: 22:30Z is 1 December there.
		$this->assertFalse($this->compare('2026-12-01T22:30:00+00:00', $amsterdam, '=', true));
		// Two strings use the zone of the left one: in UTC these are 1 and 2 December.
		$this->assertFalse($this->compare('2026-12-01T23:30:00+00:00', '2026-12-02T01:30:00+01:00', '=', true));
		$this->assertTrue($this->compare('2026-12-02T00:30:00+01:00', '2026-12-01T23:45:00+00:00', '=', true));
	}
}
