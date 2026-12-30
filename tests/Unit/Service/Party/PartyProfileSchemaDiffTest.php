<?php

/**
 * Adding the registered-organisation profile to a live party schema.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Service\Party\PartyProfiles;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\Schema\SchemaDiffService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A party schema that adds the shipped profile's properties changes nothing a consumer relied on.
 */
#[CoversClass(SchemaDiffService::class)]
#[CoversClass(PartyProfiles::class)]
class PartyProfileSchemaDiffTest extends TestCase {

	/**
	 * The profile's properties, as the shipped file declares them.
	 *
	 * @return array<string, mixed>
	 */
	private function profileProperties(): array {
		$profile = (new PartyProfiles())->find('registered-organisation');
		$this->assertNotNull(actual: $profile);

		return $profile->properties();
	}//end profileProperties()

	/**
	 * Every change is an addition classified compatible, with no property required.
	 *
	 * @return void
	 */
	public function testAddingTheProfileToAnExistingSchemaIsCompatible(): void {
		$existing = ['name' => ['type' => 'string'], 'email' => ['type' => 'string']];
		$profile  = $this->profileProperties();

		$changes = (new SchemaDiffService())->diff(
			['properties' => $existing, 'required' => ['name']],
			['properties' => array_merge($existing, $profile), 'required' => ['name']]
		);

		$this->assertSame(expected: SchemaChangeSet::CLASS_COMPATIBLE, actual: $changes->getClassification());
		$this->assertFalse(condition: $changes->isBreaking());
		$this->assertCount(expectedCount: count($profile), haystack: $changes->getChanges());
		foreach ($changes->getChanges() as $change) {
			$this->assertSame(expected: 'added', actual: ($change['kind'] ?? null), message: json_encode($change));
		}
	}//end testAddingTheProfileToAnExistingSchemaIsCompatible()

	/**
	 * Requiring one of the profile's properties is what would make the same addition breaking.
	 *
	 * @return void
	 */
	public function testARequiredProfilePropertyWouldBeBreaking(): void {
		$existing = ['name' => ['type' => 'string']];
		$profile  = $this->profileProperties();

		$changes = (new SchemaDiffService())->diff(
			['properties' => $existing],
			['properties' => array_merge($existing, $profile), 'required' => ['statutoryName']]
		);

		$this->assertTrue(condition: $changes->isBreaking());
	}//end testARequiredProfilePropertyWouldBeBreaking()
}//end class
