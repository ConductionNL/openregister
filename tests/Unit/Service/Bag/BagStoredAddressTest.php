<?php

/**
 * Direct test of the stateless BAG stored address and the lookup that delegates to it.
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
use OCA\OpenRegister\Service\Bag\BagStoredAddress;
use PHPUnit\Framework\TestCase;

/**
 * Pins BagStoredAddress directly and that BagAddressLookup answers the same.
 *
 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
 */
class BagStoredAddressTest extends TestCase {

	/**
	 * Each part is normalised the way the register stores it.
	 *
	 * @return void
	 */
	public function testThePartsAreNormalisedAsStored(): void {
		$this->assertSame('2611AB', BagStoredAddress::normalisePostcode(postcode: ' 2611 ab '));
		$this->assertSame(12, BagStoredAddress::normaliseNumber(number: ' 012 '));
		$this->assertSame('A', BagStoredAddress::normaliseLetter(letter: ' a '));
		$this->assertNull(BagStoredAddress::normaliseLetter(letter: null));
		$this->assertSame('BIS1', BagStoredAddress::normaliseAddition(addition: 'bis1'));
		$this->assertNull(BagStoredAddress::normaliseAddition(addition: ' '));
	}//end testThePartsAreNormalisedAsStored()

	/**
	 * A value that is not a part is refused.
	 *
	 * @return void
	 */
	public function testANonPartIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		BagStoredAddress::normaliseAddition(addition: 'ABCDE');
	}//end testANonPartIsRefused()

	/**
	 * The lookup's constants and normalisers alias these, so both answer the same.
	 *
	 * @return void
	 */
	public function testTheLookupAnswersTheSame(): void {
		$this->assertSame(BagStoredAddress::REGISTER, BagAddressLookup::REGISTER);
		$this->assertSame(BagStoredAddress::SCHEMA, BagAddressLookup::SCHEMA);
		$this->assertSame(BagStoredAddress::WITHDRAWN, BagAddressLookup::WITHDRAWN);
		$this->assertSame(BagStoredAddress::normalisePostcode(postcode: '2611ab'), BagAddressLookup::normalisePostcode(postcode: '2611ab'));
		$this->assertSame(BagStoredAddress::normaliseNumber(number: '7'), BagAddressLookup::normaliseNumber(number: '7'));
		$this->assertSame(BagStoredAddress::normaliseLetter(letter: 'b'), BagAddressLookup::normaliseLetter(letter: 'b'));
		$this->assertSame(BagStoredAddress::normaliseAddition(addition: 'x'), BagAddressLookup::normaliseAddition(addition: 'x'));
	}//end testTheLookupAnswersTheSame()
}//end class
