<?php

/**
 * Tail tests for AnonymisationCandidates: a legal hold or marker that is not a block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-30-anonymising-as-an-archival-outcome/tasks.md#task-2.3
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\AnonymisationCandidates;
use OCA\OpenRegister\Service\Archival\AnonymisationProfile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A malformed hold or marker on a due record reads as none.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(AnonymisationCandidates::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
final class AnonymisationCandidatesTailTest extends TestCase {

	/**
	 * A scalar legal hold and a scalar marker are treated as absent.
	 *
	 * @return void
	 */
	public function testScalarHoldAndMarkerReadAsNone(): void {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setConfiguration(
			['x-openregister-archival' => [AnonymisationProfile::ANNOTATION_KEY => ['naam' => ['treatment' => AnonymisationProfile::REMOVE]]]]
		);
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setObject(['naam' => 'X']);
		$object->setRetention(
			[
				'archiefnominatie'  => 'anonymiseren',
				'archiefactiedatum' => '2026-11-01',
				'legalHold'         => 'active',
				AnonymisationCandidates::MARKER_KEY => 'done',
			]
		);

		$candidate = (new AnonymisationCandidates())->candidateOf(object: $object, schema: $schema, today: '2026-11-14');

		$this->assertNotNull($candidate);
		$this->assertSame([], $candidate['marker']);
		$this->assertFalse($candidate['hasLegalHold']);
		$this->assertSame('', $candidate['holdReason']);
	}//end testScalarHoldAndMarkerReadAsNone()

	/**
	 * An active legal hold reads as held with its reason, and an earlier act's marker is passed on as stored.
	 *
	 * @return void
	 */
	public function testAnActiveHoldAndAMarkerArePassedOn(): void {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setConfiguration(
			['x-openregister-archival' => [AnonymisationProfile::ANNOTATION_KEY => ['naam' => ['treatment' => AnonymisationProfile::REMOVE]]]]
		);
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setObject(['naam' => 'X']);
		$object->setRetention(
			[
				'archiefnominatie'  => 'anonymiseren',
				'archiefactiedatum' => '2026-11-01',
				'legalHold'         => ['active' => true, 'reason' => 'bezwaarprocedure'],
				AnonymisationCandidates::MARKER_KEY => ['at' => '2026-11-02'],
			]
		);

		$candidate = (new AnonymisationCandidates())->candidateOf(object: $object, schema: $schema, today: '2026-11-14');

		$this->assertNotNull($candidate);
		$this->assertSame(['at' => '2026-11-02'], $candidate['marker']);
		$this->assertTrue($candidate['hasLegalHold']);
		$this->assertSame('bezwaarprocedure', $candidate['holdReason']);
	}//end testAnActiveHoldAndAMarkerArePassedOn()
}//end class
