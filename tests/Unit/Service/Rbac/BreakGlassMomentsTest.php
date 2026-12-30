<?php

/**
 * BreakGlassMomentsTest — a take's three moments land on the take and bound when it holds.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\BreakGlassMoments;
use OCA\OpenRegister\Service\Rbac\BreakGlassTake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\BreakGlassMoments::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\BreakGlassTake::class)]
class BreakGlassMomentsTest extends TestCase {

	public function testTheTakeCarriesEachMomentItWasGiven(): void {
		$take = new BreakGlassTake(grantee: 'ana', verbs: ['read'], moments: new BreakGlassMoments(takenAt: 1000, until: 4600, chainStart: 400));

		$this->assertSame(['ana', ['read'], 1000, 4600, 400], [$take->grantee, $take->verbs, $take->takenAt, $take->until, $take->chainStart]);
	}//end testTheTakeCarriesEachMomentItWasGiven()

	public function testTheMomentsBoundWhenTheTakeHolds(): void {
		$take = new BreakGlassTake(grantee: 'ana', verbs: ['read'], moments: new BreakGlassMoments(takenAt: 1000, until: 4600, chainStart: 1000));

		$this->assertFalse($take->holdsAt(now: 999));
		$this->assertTrue($take->holdsAt(now: 1000));
		$this->assertTrue($take->grantsAt(verb: 'read', now: 4599));
		$this->assertFalse($take->holdsAt(now: 4600));
		$this->assertFalse($take->grantsAt(verb: 'update', now: 2000));
	}//end testTheMomentsBoundWhenTheTakeHolds()

	public function testTheMomentsRoundTripThroughTheTrailContext(): void {
		$take = new BreakGlassTake(grantee: 'ana', verbs: ['read', 'update'], moments: new BreakGlassMoments(takenAt: 1796567400, until: 1796571000, chainStart: 1796563800));

		$back = BreakGlassTake::fromContext(context: $take->toContext(reason: 'nood'));

		$this->assertEquals($take, $back);
	}//end testTheMomentsRoundTripThroughTheTrailContext()
}//end class
