<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Service\Party\PartyAnnotationValidator;
use OCA\OpenRegister\Service\Party\PartyProfiles;
use PHPUnit\Framework\TestCase;

/**
 * A party schema that declares a shipped profile is checked against it.
 *
 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
 */
class PartyProfileTest extends TestCase {

	/**
	 * The registered-organisation profile ships with the generic sub-structures.
	 *
	 * @return void
	 */
	public function testTheRegisteredOrganisationProfileShips(): void {
		$profile = (new PartyProfiles())->find(name: 'registered-organisation');

		$this->assertNotNull($profile);
		$this->assertSame('registered-organisation', $profile->name());
		foreach (['officers', 'beneficialOwners', 'establishments', 'activityCodes', 'legalStatus', 'registeredOn', 'financialYearEnd', 'statutorySeat'] as $name) {
			$this->assertArrayHasKey($name, $profile->properties(), $name);
		}

		$this->assertSame('array', $profile->properties()['officers']['type']);
		$this->assertSame('date', $profile->properties()['officers']['items']['properties']['since']['format']);
	}//end testTheRegisteredOrganisationProfileShips()

	/**
	 * No property of the profile is required, so adding it to a schema is a compatible change.
	 *
	 * @return void
	 */
	public function testTheProfileRequiresNothing(): void {
		$json = (string) file_get_contents(__DIR__.'/../../../../lib/Settings/party-profiles/registered-organisation.json');

		$this->assertStringNotContainsString('"required"', $json);
	}//end testTheProfileRequiresNothing()

	/**
	 * A name that is not a shipped profile, or not a profile name at all, loads nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownOrUnsafeNameLoadsNothing(): void {
		$this->assertNull((new PartyProfiles())->find(name: 'no-such-profile'));
		$this->assertNull((new PartyProfiles())->find(name: '../registered-organisation'));
		$this->assertNull((new PartyProfiles())->find(name: ''));
	}//end testAnUnknownOrUnsafeNameLoadsNothing()

	/**
	 * A profile file that is not JSON, or has no properties object, is no profile.
	 *
	 * @return void
	 */
	public function testAMalformedProfileFileLoadsNothing(): void {
		$directory = sys_get_temp_dir().'/or-party-profiles-'.bin2hex(random_bytes(4));
		mkdir($directory);
		file_put_contents($directory.'/broken.json', '{"properties": ');
		file_put_contents($directory.'/listless.json', '{"properties": "name"}');
		file_put_contents($directory.'/fine.json', '{"properties": {"name": {"type": "string"}}}');

		try {
			$profiles = new PartyProfiles(directory: $directory);
			$this->assertNull($profiles->find(name: 'broken'));
			$this->assertNull($profiles->find(name: 'listless'));
			$this->assertSame(['name' => ['type' => 'string']], $profiles->find(name: 'fine')?->properties());
		} finally {
			array_map('unlink', glob($directory.'/*.json'));
			rmdir($directory);
		}

	}//end testAMalformedProfileFileLoadsNothing()

	/**
	 * A schema that copies the profile's properties departs from it nowhere.
	 *
	 * @spec openspec/specs/party-model/spec.md#scenario-a-schema-that-carries-the-profile-saves-without-a-warning
	 *
	 * @return void
	 */
	public function testASchemaCarryingTheProfileHasNoDepartures(): void {
		$profile = (new PartyProfiles())->find(name: 'registered-organisation');
		$this->assertNotNull($profile);

		$errors = (new PartyAnnotationValidator())->validate(
			[
				'properties' => ['tradeName' => ['type' => 'string']] + $profile->properties(),
				'x-openregister-party' => ['kind' => 'organisation', 'nameProperty' => 'tradeName', 'profile' => 'registered-organisation'],
			]
		);

		$this->assertSame([], $errors);
	}//end testASchemaCarryingTheProfileHasNoDepartures()

	/**
	 * A missing property, a mistyped one and a mistyped item field are each named by their path.
	 *
	 * @spec openspec/specs/party-model/spec.md#scenario-a-missing-profile-property-is-named
	 *
	 * @return void
	 */
	public function testDeparturesAreNamedByPath(): void {
		$profile = (new PartyProfiles())->find(name: 'registered-organisation');
		$this->assertNotNull($profile);

		$properties = $profile->properties();
		unset($properties['beneficialOwners']);
		$properties['employees'] = ['type' => 'string'];
		$properties['officers']['items']['properties']['since'] = ['type' => 'integer'];

		$errors = $profile->departures(declared: $properties);

		$this->assertSame(
			[
				[
					'code' => 'party.profile-type-mismatch',
					'message' => 'x-openregister-party profile "registered-organisation": the schema declares "employees" as "string", the profile as integer.',
				],
				[
					'code' => 'party.profile-type-mismatch',
					'message' => 'x-openregister-party profile "registered-organisation": the schema declares "officers[].since" as "integer", the profile as string.',
				],
				[
					'code' => 'party.profile-missing-property',
					'message' => 'x-openregister-party profile "registered-organisation": the schema does not declare "beneficialOwners".',
				],
			],
			$errors
		);
	}//end testDeparturesAreNamedByPath()

	/**
	 * A profile OpenRegister does not ship is an error naming it; no profile is no check.
	 *
	 * @spec openspec/specs/party-model/spec.md#scenario-an-unknown-profile-is-named
	 *
	 * @return void
	 */
	public function testAnUnknownProfileIsNamed(): void {
		$validator = new PartyAnnotationValidator();

		$this->assertSame(
			[
				[
					'code' => 'party.unknown-profile',
					'message' => 'x-openregister-party "profile" names "chamber", which is not a profile OpenRegister ships.',
				],
			],
			$validator->validate(['properties' => [], 'x-openregister-party' => ['profile' => 'chamber']])
		);
		$this->assertSame([], $validator->validate(['properties' => [], 'x-openregister-party' => ['kind' => 'organisation']]));
	}//end testAnUnknownProfileIsNamed()
}//end class
