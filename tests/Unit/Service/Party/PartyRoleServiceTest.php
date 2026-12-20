<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use Exception;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Party\PartyDefinition;
use OCA\OpenRegister\Service\Party\PartyLinkRequest;
use OCA\OpenRegister\Service\Party\PartyLinkWriter;
use OCA\OpenRegister\Service\Party\PartyRoleRecords;
use OCA\OpenRegister\Service\Party\PartyHolding;
use OCA\OpenRegister\Service\Party\PartyRoleService;
use OCA\OpenRegister\Service\Party\PartyService;
use OCA\OpenRegister\Service\PersonLinkEvents;
use OCA\OpenRegister\Tests\Support\AuditTrailEvents;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A party on an object, in a role, and which one the object is filed against.
 *
 * @spec openspec/specs/party-model/spec.md
 */
class PartyRoleServiceTest extends TestCase {

	/**
	 * The link rows.
	 *
	 * @var ContactLinkMapper&MockObject
	 */
	private $links;

	/**
	 * Writes one party link.
	 *
	 * @var PartyLinkWriter&MockObject
	 */
	private $writer;

	/**
	 * The party records.
	 *
	 * @var PartyService&MockObject
	 */
	private $parties;

	/**
	 * The schemas.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private $schemas;

	/**
	 * The audit trail.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private $audit;

	/**
	 * The service under test.
	 *
	 * @var PartyRoleService
	 */
	private PartyRoleService $service;

	/**
	 * What was dispatched.
	 *
	 * @var array<int, Event>
	 */
	private array $dispatched = [];

	/**
	 * The rows this test's link table holds.
	 *
	 * @var array<int, ContactLink>
	 */
	private array $rows = [];

	/**
	 * Build the service on doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->links = $this->getMockBuilder(ContactLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findPartiesForObject', 'findPrimaryParty', 'update', 'delete'])
			->getMock();
		$this->writer = $this->createMock(PartyLinkWriter::class);
		$this->parties = $this->createMock(PartyService::class);
		$this->schemas = $this->getMockBuilder(SchemaMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['find'])
			->getMock();
		$this->audit = $this->getMockBuilder(AuditTrailMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['recordObjectEvent'])
			->getMock();

		$this->links->method('findPartiesForObject')->willReturnCallback(fn (): array => $this->rows);
		$this->links->method('update')->willReturnArgument(0);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->dispatched[] = $event;
			}
		);

		$this->service = new PartyRoleService(
			new PartyRoleRecords($this->links, $this->writer, $this->audit),
			$this->parties,
			$this->schemas,
			new PersonLinkEvents($dispatcher)
		);
	}//end setUp()

	/**
	 * A schema accepting one kind, with the roles that kind may hold.
	 *
	 * @param array<int, array<string, mixed>> $kinds The accepted kinds.
	 *
	 * @return void
	 */
	private function schemaAccepts(array $kinds): void {
		$schema = new Schema();
		$schema->setConfiguration(['partyKinds' => $kinds]);
		$this->schemas->method('find')->willReturn($schema);
	}//end schemaAccepts()

	/**
	 * A party of a kind the object layer will hand back.
	 *
	 * @param string $uuid The uuid.
	 * @param string $kind The kind.
	 *
	 * @return void
	 */
	private function partyOfKind(string $uuid, string $kind): void {
		$party = new ObjectEntity();
		$party->setUuid($uuid);
		$this->parties->method('find')->willReturn($party);
		$this->parties->method('definitionFor')->willReturn(new PartyDefinition(kind: $kind));
	}//end partyOfKind()

	/**
	 * The object a trusted import puts the party on.
	 *
	 * @param string $uuid The object uuid.
	 * @param int $registerId The register id.
	 * @param int|string|null $schemaId The object's schema id.
	 *
	 * @return ObjectEntity The object.
	 */
	private function objectOn(string $uuid, int $registerId, int|string|null $schemaId): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister((string) $registerId);
		if ($schemaId !== null) {
			$object->setSchema((string) $schemaId);
		}

		return $object;
	}//end objectOn()

	/**
	 * A stored party link.
	 *
	 * @param string $partyUuid The party.
	 * @param string|null $role The role.
	 * @param bool $primary Whether it is the primary party.
	 *
	 * @return ContactLink The link.
	 */
	private function storedLink(string $partyUuid, ?string $role, bool $primary = false): ContactLink {
		$link = new ContactLink();
		$link->setObjectUuid('case-1');
		$link->setContactUid(ContactLink::partyUid(partyUuid: $partyUuid));
		$link->setPartyUuid($partyUuid);
		$link->setPartyKind('person');
		$link->setRole($role);
		$link->setPrimaryParty($primary);
		$link->setDisplayName('Party ' . $partyUuid);

		return $link;
	}//end storedLink()

	/**
	 * Two parties hold the same role on one case, and reading the object
	 * returns both, each with its own period.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function testTwoGemachtigdenOnOneCase(): void {
		$first = $this->storedLink(partyUuid: 'party-a', role: 'gemachtigde');
		$first->setValidFrom(new \DateTime('2026-01-01'));
		$second = $this->storedLink(partyUuid: 'party-b', role: 'gemachtigde');
		$second->setValidFrom(new \DateTime('2026-06-01'));
		$this->rows = [$first, $second];

		$listing = $this->service->listForObject(objectUuid: 'case-1', schemaId: null);

		$this->assertSame(2, $listing['total']);
		$this->assertCount(2, $listing['byRole']['gemachtigde']);
		$this->assertSame('2026-01-01', $listing['byRole']['gemachtigde'][0]['validFrom']);
		$this->assertSame('2026-06-01', $listing['byRole']['gemachtigde'][1]['validFrom']);
		$this->assertNull($listing['primary']);
	}//end testTwoGemachtigdenOnOneCase()

	/**
	 * The trusted path passes the named linker to the writer, with the period and note,
	 * and the API path passes none, so a request can never name its own linker.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
	 */
	public function testImportNamesTheLinkerAndAddDoesNot(): void {
		$linkers = [];
		$this->writer->method('write')->willReturnCallback(
			function (PartyLinkRequest $request) use (&$linkers): ContactLink {
				$linkers[] = $request->linkedBy;
				return $this->storedLink(partyUuid: $request->partyUuid, role: (string) $request->role);
			}
		);

		$link = $this->service->importParty(
			object: $this->objectOn(uuid: 'case-1', registerId: 3, schemaId: null),
			payload: ['partyUuid' => 'party-a', 'role' => 'gemachtigde', 'validUntil' => '2026-12-31', 'note' => 'Awb 2:1'],
			linkedBy: 'dossiq'
		);
		$this->service->addParty(objectUuid: 'case-1', registerId: 3, schemaId: null, payload: ['partyUuid' => 'party-b', 'role' => 'gemachtigde', 'linkedBy' => 'spoofed']);

		$this->assertSame(['dossiq', null], $linkers);
		$this->assertSame('2026-12-31', $link->getValidUntil()?->format('Y-m-d'));
		$this->assertSame('Awb 2:1', $link->getNote());
	}//end testImportNamesTheLinkerAndAddDoesNot()

	/**
	 * A link without a role is listed under "other", and the primary party is named.
	 *
	 * @return void
	 */
	public function testALinkWithoutARoleIsListedAsOtherAndThePrimaryIsNamed(): void {
		$this->rows = [
			$this->storedLink(partyUuid: 'party-a', role: null),
			$this->storedLink(partyUuid: 'party-b', role: 'aanvrager', primary: true),
		];

		$listing = $this->service->listForObject(objectUuid: 'case-1', schemaId: null);

		$this->assertSame(['other', 'aanvrager'], array_keys($listing['byRole']));
		$this->assertSame('party-a', $listing['byRole']['other'][0]['partyUuid']);
		$this->assertSame('party-b', $listing['primary']);
	}//end testALinkWithoutARoleIsListedAsOtherAndThePrimaryIsNamed()

	/**
	 * A link that names no party is refused with a 400 before anything is read.
	 *
	 * @return void
	 */
	public function testALinkNamingNoPartyIsRefused(): void {
		$this->parties->expects($this->never())->method('find');
		$this->writer->expects($this->never())->method('write');

		try {
			$this->service->addParty(objectUuid: 'case-1', registerId: 3, schemaId: null, payload: ['partyUuid' => '   ', 'role' => 'aanvrager']);
			$this->fail('expected a refusal');
		} catch (\Exception $e) {
			$this->assertSame('partyUuid is required', $e->getMessage());
			$this->assertSame(400, $e->getCode());
		}
	}//end testALinkNamingNoPartyIsRefused()

	/**
	 * An empty or unreadable date clears the period end, and a note that is no text clears the note.
	 *
	 * @return void
	 */
	public function testAnEmptyOrUnreadableValueClearsThePeriodAndTheNote(): void {
		$this->writer->method('write')->willReturnCallback(
			function (PartyLinkRequest $request): ContactLink {
				$link = $this->storedLink(partyUuid: $request->partyUuid, role: (string) $request->role);
				$link->setValidFrom(new \DateTime('2026-01-01'));
				$link->setValidUntil(new \DateTime('2026-12-31'));
				$link->setNote('was set');
				return $link;
			}
		);

		$link = $this->service->importParty(
			object: $this->objectOn(uuid: 'case-1', registerId: 3, schemaId: null),
			payload: [
				'partyUuid' => 'party-a',
				'role' => 'gemachtigde',
				'validFrom' => '  ',
				'validUntil' => 'the end of next year',
				'note' => ['not', 'text'],
			],
			linkedBy: 'dossiq'
		);

		$this->assertNull($link->getValidFrom(), 'an empty date clears');
		$this->assertNull($link->getValidUntil(), 'an unreadable date clears rather than guessing');
		$this->assertNull($link->getNote(), 'a note that is not text clears');
	}//end testAnEmptyOrUnreadableValueClearsThePeriodAndTheNote()

	/**
	 * The trusted import (an occ example-set install, no user) finds the party
	 * without RBAC; a request's addParty still reads it with the caller's rights.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-install-agrees-with-the-store/specs/example-sets/spec.md
	 */
	public function testTheTrustedImportFindsAPartyTheCallerCouldNotRead(): void {
		$this->schemaAccepts(kinds: [['key' => 'person', 'label' => 'Persoon']]);
		$party = new ObjectEntity();
		$party->setUuid('party-a');
		$this->parties->method('find')->willReturn(null);
		$this->parties->method('findUnscoped')->willReturn($party);
		$this->parties->method('definitionFor')->willReturn(new PartyDefinition(kind: 'person'));
		$this->writer->method('write')->willReturn($this->storedLink(partyUuid: 'party-a', role: 'aanvrager'));

		$link = $this->service->importParty(
			object: $this->objectOn(uuid: 'case-1', registerId: 1, schemaId: 7),
			payload: ['partyUuid' => 'party-a', 'role' => 'aanvrager'],
			linkedBy: 'portaliq'
		);
		$this->assertSame('party-a', $link->getPartyUuid());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Party not found');
		$this->service->addParty(objectUuid: 'case-1', registerId: 1, schemaId: 7, payload: ['partyUuid' => 'party-a', 'role' => 'aanvrager']);
	}//end testTheTrustedImportFindsAPartyTheCallerCouldNotRead()

	/**
	 * A party of a kind the schema does not accept is refused, and the
	 * message names the kind.
	 *
	 * @spec openspec/specs/party-model/spec.md#scenario-an-undeclared-party-kind-is-refused
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function testAnUndeclaredPartyKindIsRefusedNamingTheKind(): void {
		$this->schemaAccepts(kinds: [['key' => 'organisation', 'label' => 'Organisatie']]);
		$this->partyOfKind(uuid: 'party-a', kind: 'person');
		$this->writer->expects($this->never())->method('write');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Party kind "person" is not one of: organisation');

		$this->service->addParty(
			objectUuid: 'case-1',
			registerId: 1,
			schemaId: 7,
			payload: ['partyUuid' => 'party-a', 'role' => 'aanvrager']
		);
	}//end testAnUndeclaredPartyKindIsRefusedNamingTheKind()

	/**
	 * A kind naming its roles holds only those, and the refusal names them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function testARoleOutsideTheKindsRolesIsRefused(): void {
		$this->schemaAccepts(
			kinds: [['key' => 'person', 'label' => 'Persoon', 'roles' => ['aanvrager', 'gemachtigde']]]
		);
		$this->partyOfKind(uuid: 'party-a', kind: 'person');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('holds only the roles: aanvrager, gemachtigde');

		$this->service->addParty(
			objectUuid: 'case-1',
			registerId: 1,
			schemaId: 7,
			payload: ['partyUuid' => 'party-a', 'role' => 'toeschouwer']
		);
	}//end testARoleOutsideTheKindsRolesIsRefused()

	/**
	 * A schema that declares no party kinds accepts every kind, which is what
	 * keeps a register written before the party model behaving as it did.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function testASchemaDeclaringNoKindsAcceptsAnyParty(): void {
		$this->schemaAccepts(kinds: []);
		$this->partyOfKind(uuid: 'party-a', kind: 'anything-at-all');
		$this->writer->expects($this->once())
			->method('write')
			->willReturn($this->storedLink(partyUuid: 'party-a', role: 'aanvrager'));

		$link = $this->service->addParty(
			objectUuid: 'case-1',
			registerId: 1,
			schemaId: 7,
			payload: ['partyUuid' => 'party-a', 'role' => 'aanvrager']
		);

		$this->assertSame('party-a', $link->getPartyUuid());
		$this->assertCount(1, $this->dispatched);
	}//end testASchemaDeclaringNoKindsAcceptsAnyParty()

	/**
	 * Replacing the party a case is filed against writes exactly one audit
	 * entry, naming the party that went, the party that came and the role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function testReplacingThePrimaryPartyIsRecorded(): void {
		$this->schemaAccepts(kinds: []);
		$this->partyOfKind(uuid: 'party-b', kind: 'person');

		$previous = $this->storedLink(partyUuid: 'party-a', role: 'aanvrager', primary: true);
		$this->rows = [$previous];
		$this->links->method('findPrimaryParty')->willReturn($previous);
		$this->writer->method('write')->willReturn($this->storedLink(partyUuid: 'party-b', role: 'aanvrager'));

		$recorded = [];
		$this->audit->expects($this->once())
			->method('recordObjectEvent')
			->willReturnCallback(AuditTrailEvents::positional(
				function (ObjectEntity $object, string $action, array $context) use (&$recorded): AuditTrail {
					$recorded = ['action' => $action, 'context' => $context];

					return new AuditTrail();
				}
			));

		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setRegister('1');
		$object->setSchema('7');

		$link = $this->service->replacePrimaryParty(object: $object, partyUuid: 'party-b', role: 'aanvrager');

		$this->assertTrue($link->getPrimaryParty());
		$this->assertFalse($previous->getPrimaryParty());
		$this->assertSame(PartyRoleService::PRIMARY_REPLACED_ACTION, $recorded['action']);
		$this->assertSame('party-a', $recorded['context']['from']);
		$this->assertSame('party-b', $recorded['context']['to']);
		$this->assertSame('aanvrager', $recorded['context']['role']);
	}//end testReplacingThePrimaryPartyIsRecorded()

	/**
	 * Making a party primary demotes only the party that was primary: a link that
	 * was never primary, and the stored row of the new link itself, are not written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function testOnlyThePreviousPrimaryPartyIsDemoted(): void {
		$this->schemaAccepts(kinds: []);
		$this->partyOfKind(uuid: 'party-b', kind: 'person');

		$previous = $this->storedLink(partyUuid: 'party-a', role: 'aanvrager', primary: true);
		$bystander = $this->storedLink(partyUuid: 'party-c', role: 'gemachtigde');
		$sameRow = $this->storedLink(partyUuid: 'party-b', role: 'aanvrager', primary: true);
		$this->rows = [$bystander, $sameRow, $previous];
		$this->links->method('findPrimaryParty')->willReturn($previous);
		$this->writer->method('write')->willReturn($this->storedLink(partyUuid: 'party-b', role: 'aanvrager'));
		$written = [];
		$this->links->expects($this->exactly(count: 2))->method('update')->willReturnCallback(
			static function (ContactLink $row) use (&$written): ContactLink {
				$written[] = $row;

				return $row;
			}
		);
		$this->audit->method('recordObjectEvent')->willReturn(new AuditTrail());

		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setRegister('1');
		$object->setSchema('7');

		$link = $this->service->replacePrimaryParty(object: $object, partyUuid: 'party-b', role: 'aanvrager');

		$this->assertTrue(condition: $link->getPrimaryParty());
		$this->assertFalse(condition: $previous->getPrimaryParty());
		$this->assertFalse(condition: $bystander->getPrimaryParty());
		$this->assertTrue(condition: $sameRow->getPrimaryParty());
		$this->assertSame(expected: [$previous, $link], actual: $written);
	}//end testOnlyThePreviousPrimaryPartyIsDemoted()

	/**
	 * Taking a party off an object removes only the role named.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function testOneRoleGoesAndTheOtherStays(): void {
		$kept = $this->storedLink(partyUuid: 'party-a', role: 'aanvrager');
		$this->rows = [$kept, $this->storedLink(partyUuid: 'party-a', role: 'gemachtigde')];

		$deleted = [];
		$this->links->method('delete')->willReturnCallback(
			function (ContactLink $link) use (&$deleted): ContactLink {
				$deleted[] = $link->getRole();

				return $link;
			}
		);

		$removed = $this->service->removeParty(objectUuid: 'case-1', holding: new PartyHolding(partyUuid: 'party-a', role: 'gemachtigde'));

		$this->assertSame(1, $removed);
		$this->assertSame(['gemachtigde'], $deleted);
	}//end testOneRoleGoesAndTheOtherStays()

	/**
	 * A party that holds no such role is a 404, and nothing is removed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function testRemovingAPartyThatIsNotThereIs404(): void {
		$this->rows = [];
		$this->links->expects($this->never())->method('delete');

		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);

		$this->service->removeParty(objectUuid: 'case-1', holding: new PartyHolding(partyUuid: 'party-a'));
	}//end testRemovingAPartyThatIsNotThereIs404()
}//end class
