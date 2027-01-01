<?php

/**
 * Direct test of how a BAG address lookup normalises a postcode, house number, letter and addition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Bag
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Bag;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Bag\BagAddressLookup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins BagAddressLookup's four normalisers, accepted and refused.
 */
class BagAddressNormaliseTest extends TestCase {

	/**
	 * Postcodes and their normal form, null when refused.
	 *
	 * @return array<string, array{string, string|null}>
	 */
	public static function postcodes(): array {
		return [
			'plain' => ['2611AB', '2611AB'],
			'lower case' => ['2611ab', '2611AB'],
			'with a space' => ['2611 AB', '2611AB'],
			'padded with tabs and newline' => ["\t2611 ab\n", '2611AB'],
			'leading zero' => ['0611AB', null],
			'three digits' => ['611AB', null],
			'one letter' => ['2611A', null],
			'letters first' => ['AB2611', null],
			'empty' => ['', null],
		];
	}//end postcodes()

	/**
	 * Four digits not starting with 0 and two letters, spaces dropped, upper-cased.
	 *
	 * @param string      $postcode The input.
	 * @param string|null $normal   The normal form, null when refused.
	 *
	 * @return void
	 */
	#[DataProvider('postcodes')]
	public function testPostcode(string $postcode, ?string $normal): void {
		if ($normal === null) {
			$this->expectException(InvalidArgumentException::class);
		}

		$this->assertSame($normal, BagAddressLookup::normalisePostcode($postcode));
	}//end testPostcode()

	/**
	 * House numbers and their value, null when refused.
	 *
	 * @return array<string, array{string, int|null}>
	 */
	public static function numbers(): array {
		return [
			'one' => ['1', 1],
			'padded' => [' 42 ', 42],
			'leading zeros' => ['007', 7],
			'five digits' => ['99999', 99999],
			'six digits' => ['100000', null],
			'zero' => ['0', null],
			'zeros' => ['00000', null],
			'negative' => ['-3', null],
			'with a letter' => ['12a', null],
			'decimal' => ['1.5', null],
			'empty' => ['', null],
		];
	}//end numbers()

	/**
	 * A whole number from 1 to 99999.
	 *
	 * @param string   $number The input.
	 * @param int|null $value  The number, null when refused.
	 *
	 * @return void
	 */
	#[DataProvider('numbers')]
	public function testNumber(string $number, ?int $value): void {
		if ($value === null) {
			$this->expectException(InvalidArgumentException::class);
		}

		$this->assertSame($value, BagAddressLookup::normaliseNumber($number));
	}//end testNumber()

	/**
	 * Letter and addition inputs and their normal forms.
	 *
	 * @return void
	 */
	public function testLetterAndAddition(): void {
		$this->assertNull(BagAddressLookup::normaliseLetter(null));
		$this->assertNull(BagAddressLookup::normaliseLetter('  '));
		$this->assertSame('A', BagAddressLookup::normaliseLetter(' a '));

		$this->assertNull(BagAddressLookup::normaliseAddition(null));
		$this->assertNull(BagAddressLookup::normaliseAddition(''));
		$this->assertSame('BIS', BagAddressLookup::normaliseAddition('bis'));
		$this->assertSame('2H', BagAddressLookup::normaliseAddition(' 2h '));
		$this->assertSame('1234', BagAddressLookup::normaliseAddition('1234'));
	}//end testLetterAndAddition()

	/**
	 * Letters and additions that are refused.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refusedParts(): array {
		return [
			'two letters' => ['letter', 'ab'],
			'a digit as letter' => ['letter', '1'],
			'an accented letter' => ['letter', 'é'],
			'five-character addition' => ['addition', '12345'],
			'addition with a dash' => ['addition', '2-h'],
			'addition with a space' => ['addition', '2 h'],
		];
	}//end refusedParts()

	/**
	 * A letter is one letter; an addition up to four letters or digits.
	 *
	 * @param string $part  Which part.
	 * @param string $input The input.
	 *
	 * @return void
	 */
	#[DataProvider('refusedParts')]
	public function testRefusedParts(string $part, string $input): void {
		$this->expectException(InvalidArgumentException::class);
		if ($part === 'letter') {
			BagAddressLookup::normaliseLetter($input);
			return;
		}

		BagAddressLookup::normaliseAddition($input);
	}//end testRefusedParts()
}//end class
