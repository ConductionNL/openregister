<?php

/**
 * RequiredWhenComparison's value readings: empties and booleans as numbers, booleans and lists as text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\RequiredWhenComparison;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Schemas\RequiredWhenComparison
 */
final class RequiredWhenComparisonTest extends TestCase {

	/**
	 * Invoke a private reading.
	 *
	 * @param string $method The method
	 * @param mixed  $value  The value
	 *
	 * @return mixed
	 */
	private static function read(string $method, mixed $value): mixed {
		return (new \ReflectionMethod(RequiredWhenComparison::class, $method))->invoke(new RequiredWhenComparison(), $value);
	}//end read()

	/**
	 * An empty value counts as zero, true as one, a numeric string as its number, anything else as none.
	 *
	 * @return void
	 */
	public function testNumberReadings(): void {
		$this->assertSame(0.0, self::read('number', null));
		$this->assertSame(0.0, self::read('number', ''));
		$this->assertSame(0.0, self::read('number', false));
		$this->assertSame(1.0, self::read('number', true));
		$this->assertSame(2.5, self::read('number', ' 2.5 '));
		$this->assertNull(self::read('number', 'twee'));
	}//end testNumberReadings()

	/**
	 * Booleans read as their word, a list as its JSON.
	 *
	 * @return void
	 */
	public function testTextReadings(): void {
		$this->assertSame('null', self::read('text', null));
		$this->assertSame('true', self::read('text', true));
		$this->assertSame('false', self::read('text', false));
		$this->assertSame('7', self::read('text', 7));
		$this->assertSame('["a","b"]', self::read('text', ['a', 'b']));
	}//end testTextReadings()

	/**
	 * Numbers keep their value; whitespace, arrays and objects are no number.
	 *
	 * @return void
	 */
	public function testNumberReadingsOfOtherTypes(): void {
		$this->assertSame(7.0, self::read('number', 7));
		$this->assertSame(-1.5, self::read('number', -1.5));
		$this->assertSame(3.0, self::read('number', '3'));
		$this->assertNull(self::read('number', '   '));
		$this->assertNull(self::read('number', [1]));
		$this->assertNull(self::read('number', new \stdClass()));
	}//end testNumberReadingsOfOtherTypes()

	/**
	 * Only a non-numeric, non-blank, date-like string is a moment.
	 *
	 * @return void
	 */
	public function testMomentReadings(): void {
		$this->assertSame((float)strtotime('2026-03-01'), self::read('moment', '2026-03-01'));
		$this->assertNull(self::read('moment', 20260301));
		$this->assertNull(self::read('moment', null));
		$this->assertNull(self::read('moment', '  '));
		$this->assertNull(self::read('moment', ' 12 '));
		$this->assertNull(self::read('moment', 'geen datum'));
	}//end testMomentReadings()

	/**
	 * Equality is loose through the string form, ordering is numeric or by date, and the valueless operators test emptiness.
	 *
	 * @return void
	 */
	public function testCompareFollowsTheFormsOperators(): void {
		$comparison = new RequiredWhenComparison();

		$this->assertTrue($comparison->compare(actual: '3', operator: 'eq', expected: 3));
		$this->assertFalse($comparison->compare(actual: '3', operator: 'neq', expected: 3));
		$this->assertTrue($comparison->compare(actual: 10, operator: 'gt', expected: '9'));
		$this->assertFalse($comparison->compare(actual: 9, operator: 'gte', expected: 10));
		$this->assertTrue($comparison->compare(actual: '2026-01-01', operator: 'lt', expected: '2026-03-01'));
		$this->assertFalse($comparison->compare(actual: 'twee', operator: 'lte', expected: 'drie'));
		$this->assertTrue($comparison->compare(actual: [], operator: 'empty', expected: null));
		$this->assertTrue($comparison->compare(actual: 'x', operator: 'notEmpty', expected: null));
	}//end testCompareFollowsTheFormsOperators()

	/**
	 * A dotted field is read through nested objects; a missing step reads as null.
	 *
	 * @return void
	 */
	public function testReadFollowsADottedPath(): void {
		$comparison = new RequiredWhenComparison();
		$data       = ['aanvraag' => ['type' => 'Klacht'], 'n' => 0];

		$this->assertSame('Klacht', $comparison->read(data: $data, field: 'aanvraag.type'));
		$this->assertSame(0, $comparison->read(data: $data, field: 'n'));
		$this->assertNull($comparison->read(data: $data, field: 'aanvraag.missing'));
		$this->assertNull($comparison->read(data: $data, field: 'n.deeper'));
	}//end testReadFollowsADottedPath()
}//end class
