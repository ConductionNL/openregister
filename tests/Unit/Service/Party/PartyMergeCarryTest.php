<?php

/**
 * PartyMergeCarry: a party merge moves the losers' contact links onto the survivor, or absorbs duplicates.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use DateTime;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Party\PartyAddressUnion;
use OCA\OpenRegister\Service\Party\PartyDefinition;
use OCA\OpenRegister\Service\Party\PartyMergeCarry;
use OCA\OpenRegister\Service\Party\PartyMergeRules;
use OCA\OpenRegister\Service\Party\PartyPropertyNames;
use OCA\OpenRegister\Service\Party\PartyServiceInterface;
use OCA\OpenRegister\Service\PersonLinkRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Party\PartyAddressUnion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyMergeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyPropertyNames::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\PartyCarryOver::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\PartyMergeMemos::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\PartyMergeReversal::class)]
#[UsesClass(\OCA\OpenRegister\Service\PersonLinkRef::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectsMergedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[CoversClass(\OCA\OpenRegister\Service\Party\PartyMergeCarry::class)]
final class PartyMergeCarryTest extends TestCase {

	/** @var ContactLinkMapperInterface&MockObject */
	private ContactLinkMapperInterface $links;

	/** @var PartyServiceInterface&MockObject */
	private PartyServiceInterface $parties;

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->links = $this->createMock(ContactLinkMapperInterface::class);
		$this->parties = $this->createMock(PartyServiceInterface::class);
	}//end setUp()

	/**
	 * The carry over a real address union whose losers never resolve, so it saves nothing.
	 *
	 * @return PartyMergeCarry
	 */
	private function carry(): PartyMergeCarry {
		return new PartyMergeCarry(
			links: $this->links,
			union: new PartyAddressUnion(parties: $this->parties, objects: $this->createMock(ObjectOperationsInterface::class))
		);
	}//end carry()

	/**
	 * The survivor resolves to a party of kind "organisation"; nothing else resolves.
	 *
	 * @return void
	 */
	private function survivorIsAParty(): void {
		$survivor = new ObjectEntity();
		$this->parties->method('find')->willReturnCallback(static fn (string $uuid): ?ObjectEntity => $uuid === 'surv' ? $survivor : null);
		$this->parties->method('definitionFor')->with($survivor)->willReturn(
			new PartyDefinition(kind: 'organisation', properties: new PartyPropertyNames(), merge: new PartyMergeRules(survivingProperties: [], unionAddresses: true))
		);
	}//end survivorIsAParty()

	/**
	 * A contact link of a loser.
	 *
	 * @param string $object The object uuid.
	 * @param string $role The role.
	 *
	 * @return ContactLink
	 */
	private function link(string $object, string $role): ContactLink {
		$link = new ContactLink();
		$link->setObjectUuid($object);
		$link->setRegisterId(1);
		$link->setSchemaId(2);
		$link->setRole($role);
		$link->setPartyUuid('lose');
		$link->setContactUid('party:lose');
		$link->setPartyKind('person');
		$link->setDisplayName('Loser BV');
		$link->setEmail('info@loser.test');
		$link->setPrimaryParty(true);
		$link->setValidFrom(new DateTime('2026-01-02'));
		$link->setNote('note');
		$link->setLinkedBy('alice');
		$link->setMetadata('{"keep":1}');

		return $link;
	}//end link()

	/**
	 * A reversal hands over to the reversal and does not carry anything.
	 *
	 * @return void
	 */
	public function testAReversalIsUndoneNotCarried(): void {
		$this->links->expects($this->once())->method('findByOperationMemo')->with('op-1')->willReturn([]);
		$this->links->expects($this->never())->method('findByPartyUuid');
		$this->parties->expects($this->never())->method('find');

		$this->carry()->apply(new ObjectsMergedEvent('surv', ['lose'], 'op-1', true));
	}//end testAReversalIsUndoneNotCarried()

	/**
	 * A survivor that is not a party carries nothing.
	 *
	 * @return void
	 */
	public function testASurvivorThatIsNotAPartyCarriesNothing(): void {
		$this->parties->method('find')->willReturn(null);
		$this->links->expects($this->never())->method('findByPartyUuid');

		$this->carry()->apply(new ObjectsMergedEvent('surv', ['lose'], 'op-1'));
	}//end testASurvivorThatIsNotAPartyCarriesNothing()

	/**
	 * A loser's link the survivor does not hold moves onto the survivor with a "moved" memo.
	 *
	 * @return void
	 */
	public function testALinkTheSurvivorDoesNotHoldMoves(): void {
		$this->survivorIsAParty();
		$link = $this->link('obj-1', 'applicant');
		$this->links->method('findByPartyUuid')->with('lose')->willReturn([$link]);
		$this->links->expects($this->once())->method('findByObjectContactAndRole')->with(
			$this->callback(static fn (PersonLinkRef $ref): bool => $ref->objectUuid === 'obj-1' && $ref->contactUid === 'party:surv' && $ref->role === 'applicant')
		)->willReturn(null);
		$this->links->expects($this->once())->method('update')->with($link);
		$this->links->expects($this->never())->method('delete');

		$this->carry()->apply(new ObjectsMergedEvent('surv', ['lose'], 'op-1'));

		$this->assertSame('surv', $link->getPartyUuid());
		$this->assertSame('party:surv', $link->getContactUid());
		$this->assertSame('organisation', $link->getPartyKind());
		$this->assertSame(
			['keep' => 1, 'partyMerge' => ['operation' => 'op-1', 'from' => 'lose', 'mode' => 'moved']],
			json_decode((string)$link->getMetadata(), true)
		);
	}//end testALinkTheSurvivorDoesNotHoldMoves()

	/**
	 * A duplicate of a link the survivor holds is absorbed into it with the loser's details, and deleted.
	 *
	 * @return void
	 */
	public function testADuplicateLinkIsAbsorbedAndDeleted(): void {
		$this->survivorIsAParty();
		$loser = $this->link('obj-1', 'applicant');
		$held = new ContactLink();
		$held->setMetadata(null);
		$this->links->method('findByPartyUuid')->willReturn([$loser]);
		$this->links->method('findByObjectContactAndRole')->willReturn($held);
		$this->links->expects($this->once())->method('update')->with($held);
		$this->links->expects($this->once())->method('delete')->with($loser);

		$this->carry()->apply(new ObjectsMergedEvent('surv', ['lose'], 'op-1'));

		$this->assertSame('lose', $loser->getPartyUuid());
		$this->assertSame(
			[
				'partyMerge' => [
					'operation' => 'op-1',
					'from' => 'lose',
					'mode' => 'absorbed',
					'absorbed' => [
						'objectUuid' => 'obj-1',
						'registerId' => 1,
						'schemaId' => 2,
						'role' => 'applicant',
						'displayName' => 'Loser BV',
						'email' => 'info@loser.test',
						'partyKind' => 'person',
						'primaryParty' => true,
						'validFrom' => '2026-01-02',
						'validUntil' => null,
						'note' => 'note',
						'linkedBy' => 'alice',
					],
				],
			],
			json_decode((string)$held->getMetadata(), true)
		);
	}//end testADuplicateLinkIsAbsorbedAndDeleted()

	/**
	 * Every loser is carried in turn and its addresses are offered to the union.
	 *
	 * @return void
	 */
	public function testEveryLoserIsCarriedAndUnited(): void {
		$asked = [];
		$survivor = new ObjectEntity();
		$this->parties->method('find')->willReturnCallback(
			static function (string $uuid) use (&$asked, $survivor): ?ObjectEntity {
				$asked[] = $uuid;
				return $uuid === 'surv' ? $survivor : null;
			}
		);
		$this->parties->method('definitionFor')->willReturn(new PartyDefinition());
		$this->links->expects($this->exactly(2))->method('findByPartyUuid')
			->willReturnCallback(static fn (string $uuid): array => in_array($uuid, ['a', 'b'], true) ? [] : ['unexpected']);

		$this->carry()->apply(new ObjectsMergedEvent('surv', ['a', 'b'], 'op-1'));

		$this->assertSame(['surv', 'surv', 'a', 'surv', 'b'], $asked);
	}//end testEveryLoserIsCarriedAndUnited()
}//end class
