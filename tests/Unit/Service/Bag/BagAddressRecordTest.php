<?php

/**
 * Direct test of the stateless BAG address record: where it is stored and its normalised parts.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Bag\BagAddressLookup;
use OCA\OpenRegister\Service\Bag\BagAddressRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins BagAddressRecord's constants and four normalisers, and that BagAddressLookup answers the same.
 */
#[CoversClass(\OCA\OpenRegister\Service\Bag\BagAddressRecord::class)]
#[CoversClass(\OCA\OpenRegister\Service\Bag\BagAddressLookup::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class BagAddressRecordTest extends TestCase {

	/**
	 * The four parts normalise the way the register stores them.
	 *
	 * @return void
	 */
	public function testEachPartIsNormalisedAsStored(): void {
		$this->assertSame('2611AB', BagAddressRecord::normalisePostcode(postcode: " 2611 ab\t"));
		$this->assertSame(12, BagAddressRecord::normaliseNumber(number: ' 12 '));
		$this->assertSame('A', BagAddressRecord::normaliseLetter(letter: ' a '));
		$this->assertNull(BagAddressRecord::normaliseLetter(letter: null));
		$this->assertSame('BIS', BagAddressRecord::normaliseAddition(addition: 'bis'));
		$this->assertNull(BagAddressRecord::normaliseAddition(addition: '  '));
	}//end testEachPartIsNormalisedAsStored()

	/**
	 * A malformed postcode is refused with the message a form shows.
	 *
	 * @return void
	 */
	public function testAMalformedPostcodeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('postcode must be four digits and two letters, such as 2611AB');
		BagAddressRecord::normalisePostcode(postcode: '0611AB');
	}//end testAMalformedPostcodeIsRefused()

	/**
	 * A house number outside 1..99999 is refused.
	 *
	 * @return void
	 */
	public function testAHouseNumberOfZeroIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('huisnummer must be a whole number from 1 to 99999');
		BagAddressRecord::normaliseNumber(number: '0');
	}//end testAHouseNumberOfZeroIsRefused()

	/**
	 * A letter or addition that is not the stored shape is refused.
	 *
	 * @return void
	 */
	public function testALongAdditionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('toevoeging must be up to four letters or digits');
		BagAddressRecord::normaliseAddition(addition: 'ABCDE');
	}//end testALongAdditionIsRefused()

	/**
	 * The lookup's constants are aliases of the record's, so loader and lookup read the same register.
	 *
	 * @return void
	 */
	public function testTheLookupConstantsAreTheRecords(): void {
		$this->assertSame('bag', BagAddressRecord::REGISTER);
		$this->assertSame('nummeraanduiding', BagAddressRecord::SCHEMA);
		$this->assertSame('Naamgeving ingetrokken', BagAddressRecord::WITHDRAWN);
		$this->assertSame(BagAddressRecord::REGISTER, BagAddressLookup::REGISTER);
		$this->assertSame(BagAddressRecord::SCHEMA, BagAddressLookup::SCHEMA);
		$this->assertSame(BagAddressRecord::WITHDRAWN, BagAddressLookup::WITHDRAWN);
	}//end testTheLookupConstantsAreTheRecords()

	/**
	 * The lookup's public normalisers delegate, so both callers normalise alike.
	 *
	 * @return void
	 */
	public function testTheLookupAnswersTheSame(): void {
		$this->assertSame(BagAddressRecord::normalisePostcode(postcode: '2611 ab'), BagAddressLookup::normalisePostcode(postcode: '2611 ab'));
		$this->assertSame(BagAddressRecord::normaliseNumber(number: '7'), BagAddressLookup::normaliseNumber(number: '7'));
		$this->assertSame(BagAddressRecord::normaliseLetter(letter: 'b'), BagAddressLookup::normaliseLetter(letter: 'b'));
		$this->assertSame(BagAddressRecord::normaliseAddition(addition: '2h'), BagAddressLookup::normaliseAddition(addition: '2h'));
	}//end testTheLookupAnswersTheSame()

	/**
	 * A new address gets the same version-5 uuid on every load, and another address another one.
	 *
	 * @return void
	 */
	public function testTheUuidOfAnAddressIsTheSameOnEveryLoad(): void {
		$this->assertSame(BagAddressRecord::uuidFor(identificatie: '0599200000000001'), BagAddressRecord::uuidFor(identificatie: '0599200000000001'));
		$this->assertNotSame(BagAddressRecord::uuidFor(identificatie: '0599200000000001'), BagAddressRecord::uuidFor(identificatie: '0599200000000002'));
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', BagAddressRecord::uuidFor(identificatie: '0599200000000001'));
	}//end testTheUuidOfAnAddressIsTheSameOnEveryLoad()
}//end class
