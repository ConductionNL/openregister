<?php

/**
 * The contact link mapper against the table the app's migrations create.
 *
 * The services that link contacts and parties mock this mapper, so its queries
 * only ran on mocked query builders. These tests run them as SQL on the migrated
 * `openregister_contact_links` table: a contact's, user's and party's links
 * newest first, the link of an object and contact (and role, where no role
 * matches only no role), an object's parties oldest first, its primary party,
 * and the links an operation memo names in their metadata.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapper;
use OCA\OpenRegister\Service\PersonLinkRef;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ContactLinkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\PersonLinkRef::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ContactLinkMapperMigratedTest extends TestCase {

	private ContactLinkMapper $mapper;

	/**
	 * Link ids by label, as stored.
	 *
	 * @var array<string, int>
	 */
	private array $ids = [];

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_contact_links']);
		$this->mapper = new ContactLinkMapper(db: $database->idbConnection());

		// [label, object, contact, role, user, party, primary, linkedAt, metadata].
		$rows = [
			['c-1', 'obj-a', 'uid-1', null, 'ines', 'party-1', true, '2026-12-01 09:00:00', '{"op":"op-1"}'],
			['c-2', 'obj-a', 'uid-1', 'aanvrager', 'ines', null, false, '2026-12-03 09:00:00', null],
			['c-3', 'obj-a', 'uid-2', 'gemachtigde', null, 'party-2', false, '2026-11-30 09:00:00', '{"op":"op_2"}'],
			['c-4', 'obj-b', 'uid-1', null, 'karel', 'party-1', false, '2026-12-02 09:00:00', '{"op":"op-1"}'],
			['c-5', 'obj-b', 'uid-3', null, 'ines', null, true, '2026-12-04 09:00:00', '{"op":"opx2"}'],
		];
		foreach ($rows as [$label, $object, $contact, $role, $user, $party, $primary, $linkedAt, $metadata]) {
			$link = new ContactLink();
			$link->setDisplayName($label);
			$link->setObjectUuid($object);
			$link->setRegisterId(1);
			$link->setContactUid($contact);
			$link->setAddressbookId(1);
			$link->setContactUri($contact . '.vcf');
			$link->setRole($role);
			$link->setUserId($user);
			$link->setPartyUuid($party);
			$link->setPrimaryParty($primary);
			$link->setMetadata($metadata);
			$link->setLinkedBy('ines');
			$link->setLinkedAt(new DateTime($linkedAt));
			$this->ids[$label] = (int) $this->mapper->insert($link)->getId();
		}
	}//end setUp()

	/**
	 * The labels of the given links, in the order they came back.
	 *
	 * @param ContactLink[] $links The links.
	 *
	 * @return string[]
	 */
	private static function labels(array $links): array {
		return array_map(static fn (ContactLink $link): string => (string) $link->getDisplayName(), $links);
	}//end labels()

	/**
	 * A contact's, a user's and a party's links come back newest first.
	 *
	 * @return void
	 */
	public function testLinksNewestFirst(): void {
		$this->assertSame(['c-2', 'c-4', 'c-1'], self::labels($this->mapper->findByContactUid(contactUid: 'uid-1')));
		$this->assertSame(['c-5', 'c-2', 'c-1'], self::labels($this->mapper->findByUserId(userId: 'ines')));
		$this->assertSame(['c-4', 'c-1'], self::labels($this->mapper->findByPartyUuid(partyUuid: 'party-1')));
		$this->assertSame('c-3', $this->mapper->find(id: $this->ids['c-3'])->getDisplayName());
	}//end testLinksNewestFirst()

	/**
	 * The link of an object and contact, and of an object, contact and role.
	 *
	 * @return void
	 */
	public function testObjectContactAndRole(): void {
		$this->assertSame('c-3', $this->mapper->findByObjectAndContact(objectUuid: 'obj-a', contactUid: 'uid-2')?->getDisplayName());
		$this->assertNull($this->mapper->findByObjectAndContact(objectUuid: 'obj-b', contactUid: 'uid-2'));

		$this->assertSame(
			'c-2',
			$this->mapper->findByObjectContactAndRole(ref: new PersonLinkRef(objectUuid: 'obj-a', contactUid: 'uid-1', role: 'aanvrager'))?->getDisplayName()
		);
		$this->assertSame(
			'c-1',
			$this->mapper->findByObjectContactAndRole(ref: new PersonLinkRef(objectUuid: 'obj-a', contactUid: 'uid-1', role: null))?->getDisplayName()
		);
		$this->assertSame(
			'c-1',
			$this->mapper->findByObjectContactAndRole(ref: new PersonLinkRef(objectUuid: 'obj-a', contactUid: 'uid-1', role: ''))?->getDisplayName()
		);
		$this->assertNull(
			$this->mapper->findByObjectContactAndRole(ref: new PersonLinkRef(objectUuid: 'obj-a', contactUid: 'uid-2', role: null))
		);
		$this->assertNull(
			$this->mapper->findByObjectContactAndRole(ref: new PersonLinkRef(objectUuid: 'obj-a', contactUid: 'uid-1', role: 'other'))
		);
	}//end testObjectContactAndRole()

	/**
	 * An object's parties oldest first, and its primary party.
	 *
	 * @return void
	 */
	public function testPartiesOfAnObject(): void {
		$this->assertSame(['c-3', 'c-1'], self::labels($this->mapper->findPartiesForObject(objectUuid: 'obj-a')));
		$this->assertSame('c-1', $this->mapper->findPrimaryParty(objectUuid: 'obj-a')?->getDisplayName());
		$this->assertSame('c-5', $this->mapper->findPrimaryParty(objectUuid: 'obj-b')?->getDisplayName());
		$this->assertNull($this->mapper->findPrimaryParty(objectUuid: 'obj-none'));
	}//end testPartiesOfAnObject()

	/**
	 * The links whose metadata names an operation; LIKE wildcards in the id match literally.
	 *
	 * @return void
	 */
	public function testFindByOperationMemo(): void {
		$byId = static function (array $links): array {
			$labels = self::labels($links);
			sort($labels);
			return $labels;
		};

		$this->assertSame(['c-1', 'c-4'], $byId($this->mapper->findByOperationMemo(operationId: 'op-1')));
		$this->assertSame(['c-3'], $byId($this->mapper->findByOperationMemo(operationId: 'op_2')));
		$this->assertSame([], $this->mapper->findByOperationMemo(operationId: 'op-none'));
	}//end testFindByOperationMemo()
}//end class
