<?php

/**
 * PartyPropertyNames: which schema properties hold a party's name, addresses, indicators and parent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Service\Party\PartyPropertyNames;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PartyPropertyNames.
 */
class PartyPropertyNamesTest extends TestCase {

	/**
	 * With no names given, addresses and indicators use their conventional properties and the rest are unset.
	 *
	 * @return void
	 */
	public function testTheDefaultsNameAddressesAndIndicatorsAndLeaveTheRestUnset(): void {
		$names = new PartyPropertyNames();

		$this->assertSame(expected: null, actual: $names->nameProperty);
		$this->assertSame(expected: 'addresses', actual: $names->addressesProperty);
		$this->assertSame(expected: 'indicators', actual: $names->indicatorsProperty);
		$this->assertSame(expected: null, actual: $names->parentProperty);
	}//end testTheDefaultsNameAddressesAndIndicatorsAndLeaveTheRestUnset()

	/**
	 * Each property name given is kept as given.
	 *
	 * @return void
	 */
	public function testEachPropertyNameGivenIsKept(): void {
		$names = new PartyPropertyNames(
			nameProperty: 'fullName',
			addressesProperty: 'locations',
			indicatorsProperty: 'flags',
			parentProperty: 'partOf',
		);

		$this->assertSame(expected: 'fullName', actual: $names->nameProperty);
		$this->assertSame(expected: 'locations', actual: $names->addressesProperty);
		$this->assertSame(expected: 'flags', actual: $names->indicatorsProperty);
		$this->assertSame(expected: 'partOf', actual: $names->parentProperty);
	}//end testEachPropertyNameGivenIsKept()

	/**
	 * Naming one property leaves the others at their defaults.
	 *
	 * @return void
	 */
	public function testNamingOnePropertyLeavesTheOthersAtTheirDefaults(): void {
		$names = new PartyPropertyNames(parentProperty: 'partOf');

		$this->assertSame(expected: 'partOf', actual: $names->parentProperty);
		$this->assertSame(expected: 'addresses', actual: $names->addressesProperty);
		$this->assertSame(expected: 'indicators', actual: $names->indicatorsProperty);
		$this->assertSame(expected: null, actual: $names->nameProperty);
	}//end testNamingOnePropertyLeavesTheOthersAtTheirDefaults()

}//end class
