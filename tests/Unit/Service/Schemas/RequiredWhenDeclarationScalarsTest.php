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
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration
 */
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
}//end class
