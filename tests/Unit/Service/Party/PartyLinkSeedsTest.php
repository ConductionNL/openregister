<?php

/**
 * Unit tests for PartyLinkSeeds, the party engine's seed port for links.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Party\PartyHolding;
use OCA\OpenRegister\Service\Party\PartyLinkSeeds;
use OCA\OpenRegister\Service\Party\PartyRoleService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Party\PartyLinkSeeds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyHolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class PartyLinkSeedsTest extends TestCase {

	/**
	 * Link imports the party as the named linker and answers the link's id.
	 *
	 * @return void
	 */
	public function testLinkAnswersTheStoredLinkId(): void {
		$object = new ObjectEntity();
		$link   = new ContactLink();
		$link->setId(42);
		$roles = $this->createMock(PartyRoleService::class);
		$roles->expects($this->once())->method('importParty')->with($object, ['partyUuid' => 'p-1', 'role' => 'applicant'], 'zaak')->willReturn($link);

		$this->assertSame('42', (new PartyLinkSeeds(roles: $roles))->link(object: $object, payload: ['partyUuid' => 'p-1', 'role' => 'applicant'], linkedBy: 'zaak'));
	}//end testLinkAnswersTheStoredLinkId()

	/**
	 * Unlink takes the one role named, or every role when none is.
	 *
	 * @return void
	 */
	public function testUnlinkPassesTheHolding(): void {
		$seen  = [];
		$roles = $this->createMock(PartyRoleService::class);
		$roles->method('removeParty')->willReturnCallback(static function (string $objectUuid, PartyHolding $holding) use (&$seen): int {
			$seen[] = [$objectUuid, $holding->partyUuid, $holding->role];
			return 1;
		});
		$seeds = new PartyLinkSeeds(roles: $roles);

		$this->assertSame(1, $seeds->unlink(objectUuid: 'obj-1', holding: ['partyUuid' => 'p-1', 'role' => 'applicant']));
		$seeds->unlink(objectUuid: 'obj-1', holding: ['partyUuid' => 'p-1']);

		$this->assertSame([['obj-1', 'p-1', 'applicant'], ['obj-1', 'p-1', null]], $seen);
	}//end testUnlinkPassesTheHolding()
}//end class
