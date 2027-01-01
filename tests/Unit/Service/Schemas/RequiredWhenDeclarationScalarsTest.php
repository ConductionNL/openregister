<?php

/**
 * RequiredWhenDeclaration's value readings: empties and booleans as numbers, booleans and lists as text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration::class)]
final class RequiredWhenDeclarationScalarsTest extends TestCase {

	/**
	 * Invoke a private static reading.
	 *
	 * @param string $method The method
	 * @param mixed  $value  The value
	 *
	 * @return mixed
	 */
	private static function read(string $method, mixed $value): mixed {
		return (new \ReflectionMethod(RequiredWhenDeclaration::class, $method))->invoke(null, $value);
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
}//end class
