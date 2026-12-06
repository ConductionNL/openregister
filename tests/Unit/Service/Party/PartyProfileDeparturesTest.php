<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Party
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Service\Party\PartyProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where a schema departs from a party profile: a missing property, a type mismatch,
 * nested through object properties and array items, with the dotted path in the message.
 */
class PartyProfileDeparturesTest extends TestCase {
	/**
	 * A profile with a name, an object address and an array of phone numbers.
	 *
	 * @return PartyProfile
	 */
	private function profile(): PartyProfile {
		return new PartyProfile(
			name: 'person',
			properties: [
				'name' => ['type' => 'string'],
				'address' => ['type' => 'object', 'properties' => ['street' => ['type' => 'string'], 'number' => ['type' => 'integer']]],
				'phones' => ['type' => 'array', 'items' => ['type' => 'string']],
				'note' => [],
			]
		);
	}//end profile()

	/**
	 * A schema that matches the profile.
	 *
	 * @return array
	 */
	private static function matching(): array {
		return [
			'name' => ['type' => 'string'],
			'address' => [
				'type' => 'object',
				'properties' => ['street' => ['type' => 'string'], 'number' => ['type' => 'integer'], 'extra' => ['type' => 'string']],
			],
			'phones' => ['type' => 'array', 'items' => ['type' => 'string']],
			'note' => ['type' => 'boolean'],
			'more' => ['type' => 'string'],
		];
	}//end matching()

	/**
	 * A matching schema, with extra properties and an untyped profile entry, has no departures.
	 *
	 * @return void
	 */
	public function testAMatchingSchemaHasNoDepartures(): void {
		$this->assertSame(expected: [], actual: $this->profile()->departures(declared: self::matching()));
		$this->assertSame(expected: 'person', actual: $this->profile()->name());
		$this->assertArrayHasKey(key: 'address', array: $this->profile()->properties());
	}//end testAMatchingSchemaHasNoDepartures()

	/**
	 * Departures, each with its code and the path in its message.
	 *
	 * @return array<string, array{0: array, 1: string, 2: string}>
	 */
	public static function departures(): array {
		$missingName = self::matching();
		unset($missingName['name']);
		$notAnArray = self::matching();
		$notAnArray['name'] = 'string';
		$wrongType = self::matching();
		$wrongType['name']['type'] = 'integer';
		$nestedMissing = self::matching();
		unset($nestedMissing['address']['properties']['number']);
		$nestedType = self::matching();
		$nestedType['address']['properties']['number']['type'] = 'string';
		$itemType = self::matching();
		$itemType['phones']['items']['type'] = 'integer';
		$untyped = self::matching();
		unset($untyped['name']['type']);

		return [
			'a missing property' => [$missingName, 'party.profile-missing-property', 'does not declare "name".'],
			'a property that is not a definition' => [$notAnArray, 'party.profile-missing-property', 'does not declare "name".'],
			'a type mismatch' => [$wrongType, 'party.profile-type-mismatch', 'declares "name" as "integer", the profile as string.'],
			'a missing nested property' => [$nestedMissing, 'party.profile-missing-property', 'does not declare "address.number".'],
			'a nested type mismatch' => [$nestedType, 'party.profile-type-mismatch', 'declares "address.number" as "string", the profile as integer.'],
			'an array item type mismatch' => [$itemType, 'party.profile-type-mismatch', 'declares "phones[]" as "integer", the profile as string.'],
			'a property without a type' => [$untyped, 'party.profile-type-mismatch', 'declares "name" as null, the profile as string.'],
		];
	}//end departures()

	/**
	 * Each departure is reported once, with its code and the profile named.
	 *
	 * @param array  $declared The schema properties.
	 * @param string $code     The expected code.
	 * @param string $tail     The expected end of the message.
	 *
	 * @return void
	 */
	#[DataProvider('departures')]
	public function testEachDepartureIsReportedWithItsPath(array $declared, string $code, string $tail): void {
		$found = $this->profile()->departures(declared: $declared);

		$this->assertCount(expectedCount: 1, haystack: $found);
		$this->assertSame(expected: $code, actual: $found[0]['code']);
		$this->assertSame(expected: 'x-openregister-party profile "person": the schema '.$tail, actual: $found[0]['message']);
	}//end testEachDepartureIsReportedWithItsPath()

	/**
	 * A type mismatch on an object stops there: its nested properties are not compared as well.
	 *
	 * @return void
	 */
	public function testATypeMismatchOnAnObjectIsOneDeparture(): void {
		$declared = self::matching();
		$declared['address'] = ['type' => 'string'];

		$found = $this->profile()->departures(declared: $declared);

		$this->assertSame(expected: ['party.profile-type-mismatch'], actual: array_column(array: $found, column_key: 'code'));
	}//end testATypeMismatchOnAnObjectIsOneDeparture()

	/**
	 * An empty schema departs once per profile property, in profile order.
	 *
	 * @return void
	 */
	public function testAnEmptySchemaMissesEveryProperty(): void {
		$found = $this->profile()->departures(declared: []);

		$this->assertCount(expectedCount: 4, haystack: $found);
		$this->assertStringEndsWith(suffix: 'does not declare "note".', string: $found[3]['message']);
	}//end testAnEmptySchemaMissesEveryProperty()
}//end class
