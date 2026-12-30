<?php

/**
 * RelationshipTermsTest — a relationship's type and days land on the relationship as given.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTime;
use OCA\OpenRegister\Service\Rbac\PartyRelationship;
use OCA\OpenRegister\Service\Rbac\RelationshipTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\RelationshipTerms::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\PartyRelationship::class)]
class RelationshipTermsTest extends TestCase {

	public function testTheTermsAreOpenUnlessADayIsGiven(): void {
		$terms = new RelationshipTerms(type: 'gemachtigde');

		$this->assertSame(['gemachtigde', null, null], [$terms->type, $terms->start, $terms->end]);
	}//end testTheTermsAreOpenUnlessADayIsGiven()

	public function testTheRelationshipCarriesItsEndsAndItsTerms(): void {
		$relationship = new PartyRelationship(
			uuid: 'rel-1',
			from: 'person-1',
			to: 'org-2',
			terms: new RelationshipTerms(type: 'curator', start: '2026-03-01', end: '2026-03-31')
		);

		$this->assertSame(
			['rel-1', 'person-1', 'org-2', 'curator', '2026-03-01', '2026-03-31'],
			[$relationship->uuid, $relationship->from, $relationship->to, $relationship->type, $relationship->start, $relationship->end]
		);
	}//end testTheRelationshipCarriesItsEndsAndItsTerms()

	public function testTheTermsDaysDecideWhetherTheRelationshipIsCurrent(): void {
		$relationship = new PartyRelationship(uuid: 'r', from: 'a', to: 'b', terms: new RelationshipTerms(type: 't', start: '2026-03-01', end: '2026-03-31'));

		$this->assertFalse($relationship->isCurrentOn(now: new DateTime('2026-02-28')));
		$this->assertTrue($relationship->isCurrentOn(now: new DateTime('2026-03-15')));
		$this->assertFalse($relationship->isCurrentOn(now: new DateTime('2026-04-01')));
	}//end testTheTermsDaysDecideWhetherTheRelationshipIsCurrent()
}//end class
