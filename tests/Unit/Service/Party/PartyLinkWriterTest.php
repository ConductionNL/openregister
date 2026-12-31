<?php

/**
 * The party link writer records who linked a party: the signed-in user, or
 * the named linker when nobody is signed in, and refuses when neither is there.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use Exception;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Party\PartyDefinition;
use OCA\OpenRegister\Service\Party\PartyLinkRequest;
use OCA\OpenRegister\Service\Party\PartyLinkTarget;
use OCA\OpenRegister\Service\Party\PartyLinkWriter;
use OCA\OpenRegister\Service\Party\PartyService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Party\PartyLinkWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyAddressSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyLinkRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyLinkTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyMergeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyPropertyNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\PersonLinkRef::class)]
class PartyLinkWriterTest extends TestCase {

	/**
	 * A writer over one person party, with the given signed-in user.
	 *
	 * @param string|null $signedIn    The signed-in uid, or null for none.
	 * @param bool        $rbacSeesIt  Whether the RBAC-scoped find returns the party.
	 *
	 * @return PartyLinkWriter
	 */
	private function writer(?string $signedIn, bool $rbacSeesIt=true): PartyLinkWriter {
		$party = new ObjectEntity();
		$party->setUuid('party-a');

		$parties = $this->createMock(PartyService::class);
		$scoped  = null;
		if ($rbacSeesIt === true) {
			$scoped = $party;
		}

		$parties->method('find')->willReturn($scoped);
		$parties->method('findUnscoped')->willReturn($party);
		$parties->method('definitionFor')->willReturn(new PartyDefinition(kind: 'person'));
		$parties->method('addressesOfKind')->willReturn([]);
		$parties->method('addresses')->willReturn([]);

		$links = $this->getMockBuilder(ContactLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findByObjectContactAndRole', 'insert', 'update'])
			->getMock();
		$links->method('findByObjectContactAndRole')->willReturn(null);
		$links->method('insert')->willReturnArgument(0);

		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($signedIn !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($signedIn);
		}

		$session->method('getUser')->willReturn($user);

		return new PartyLinkWriter(links: $links, parties: $parties, session: $session);
	}//end writer()

	/**
	 * Nobody signed in: the named linker is recorded.
	 *
	 * @return void
	 */
	public function testTheNamedLinkerIsRecordedWhenNobodyIsSignedIn(): void {
		$writer = $this->writer(signedIn: null);
		$link   = $writer->write(request: new PartyLinkRequest(target: new PartyLinkTarget(objectUuid: 'case-1', registerId: 3, schemaId: 9), partyUuid: 'party-a', role: 'gemachtigde', linkedBy: 'dossiq'));

		$this->assertSame('dossiq', $link->getLinkedBy());
	}//end testTheNamedLinkerIsRecordedWhenNobodyIsSignedIn()

	/**
	 * Somebody signed in: they are the linker, whatever name is passed.
	 *
	 * @return void
	 */
	public function testTheSignedInUserWins(): void {
		$writer = $this->writer(signedIn: 'pieter');
		$link   = $writer->write(request: new PartyLinkRequest(target: new PartyLinkTarget(objectUuid: 'case-1', registerId: 3, schemaId: 9), partyUuid: 'party-a', role: 'gemachtigde', linkedBy: 'dossiq'));

		$this->assertSame('pieter', $link->getLinkedBy());
	}//end testTheSignedInUserWins()

	/**
	 * Nobody signed in and nobody named: refused with 401.
	 *
	 * @return void
	 */
	public function testNoLinkerIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionCode(401);

		$this->writer(signedIn: null)->write(request: new PartyLinkRequest(target: new PartyLinkTarget(objectUuid: 'case-1', registerId: 3, schemaId: 9), partyUuid: 'party-a', role: 'gemachtigde'));
	}//end testNoLinkerIsRefused()

	/**
	 * A trusted import (nobody signed in, a linker named) links a party that
	 * the RBAC-scoped read does not return to "Anonymous".
	 *
	 * @return void
	 */
	public function testATrustedImportFindsThePartyWithoutRbac(): void {
		$writer = $this->writer(signedIn: null, rbacSeesIt: false);
		$link   = $writer->write(request: new PartyLinkRequest(target: new PartyLinkTarget(objectUuid: 'case-1', registerId: 3, schemaId: 9), partyUuid: 'party-a', role: 'gemachtigde', linkedBy: 'dossiq'));

		$this->assertSame('dossiq', $link->getLinkedBy());
	}//end testATrustedImportFindsThePartyWithoutRbac()

	/**
	 * A signed-in caller reads with their own rights: a party they cannot
	 * see is not found, even when a linker is named.
	 *
	 * @return void
	 */
	public function testASignedInCallerFindsThePartyWithTheirRights(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);

		$writer = $this->writer(signedIn: 'pieter', rbacSeesIt: false);
		$writer->write(request: new PartyLinkRequest(target: new PartyLinkTarget(objectUuid: 'case-1', registerId: 3, schemaId: 9), partyUuid: 'party-a', role: 'gemachtigde', linkedBy: 'dossiq'));
	}//end testASignedInCallerFindsThePartyWithTheirRights()
}//end class
