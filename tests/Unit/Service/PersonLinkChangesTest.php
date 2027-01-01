<?php

/**
 * Tests for reading and changing the person links of an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\PersonLinkChanges;
use OCA\OpenRegister\Service\PersonLinkRef;
use OCA\OpenRegister\Service\PersonLinkTargets;
use OCA\OpenRegister\Service\UserLinkWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unlink targets, validity, note and role of the person links on an object.
 *
 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-can-be-updated-and-removed-per-role
 */
#[CoversClass(PersonLinkChanges::class)]
#[UsesClass(PersonLinkRef::class)]
#[UsesClass(PersonLinkTargets::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
final class PersonLinkChangesTest extends TestCase {

	/**
	 * The link rows.
	 *
	 * @var ContactLinkMapperInterface&MockObject
	 */
	private ContactLinkMapperInterface&MockObject $links;

	/**
	 * The CardDAV side of a contact link.
	 *
	 * @var ContactService&MockObject
	 */
	private ContactService&MockObject $contacts;

	/**
	 * The changes under test.
	 *
	 * @var PersonLinkChanges
	 */
	private PersonLinkChanges $changes;

	/**
	 * Build the changes over mocked link rows and contacts; update hands the link back.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->links    = $this->createMock(ContactLinkMapperInterface::class);
		$this->contacts = $this->createMock(ContactService::class);
		$this->changes  = new PersonLinkChanges(
			links: $this->links,
			targets: new PersonLinkTargets(contacts: $this->contacts, userLinks: $this->createMock(UserLinkWriter::class))
		);
	}//end setUp()

	/**
	 * A link of a contact in a role.
	 *
	 * @param string      $contactUid The contact.
	 * @param string|null $role       The role.
	 * @param int         $id         The link id.
	 *
	 * @return ContactLink The link.
	 */
	private static function link(string $contactUid, ?string $role=null, int $id=1): ContactLink {
		$link = new ContactLink();
		$link->setId($id);
		$link->setContactUid($contactUid);
		$link->setRole($role);

		return $link;
	}//end link()

	/**
	 * Unlinking a named role removes only that role's link.
	 *
	 * @return void
	 */
	public function testUnlinkingANamedRoleTargetsThatLinkOnly(): void {
		$ref  = new PersonLinkRef(objectUuid: 'obj-1', contactUid: 'c-1', role: 'applicant');
		$link = self::link(contactUid: 'c-1', role: 'applicant');
		$this->links->expects($this->once())->method('findByObjectContactAndRole')->with($ref)->willReturn($link);
		$this->links->expects($this->never())->method('findByObjectUuid');

		self::assertSame([$link], $this->changes->unlinkTargets(ref: $ref));
	}//end testUnlinkingANamedRoleTargetsThatLinkOnly()

	/**
	 * Unlinking without a role removes every link of that person on the object, and no one else's.
	 *
	 * @return void
	 */
	public function testUnlinkingWithoutARoleTargetsEveryLinkOfThePerson(): void {
		$first  = self::link(contactUid: 'c-1', role: 'applicant', id: 1);
		$other  = self::link(contactUid: 'c-2', role: 'applicant', id: 2);
		$second = self::link(contactUid: 'c-1', role: 'witness', id: 3);
		$this->links->method('findByObjectUuid')->with('obj-1')->willReturn([$first, $other, $second]);

		$targets = $this->changes->unlinkTargets(ref: new PersonLinkRef(objectUuid: 'obj-1', contactUid: 'c-1', role: null));

		self::assertSame([$first, $second], $targets);
	}//end testUnlinkingWithoutARoleTargetsEveryLinkOfThePerson()

	/**
	 * Unlinking a person with no links, or a role with no link, is a 404.
	 *
	 * @return void
	 */
	public function testUnlinkingNothingIsNotFound(): void {
		$this->links->method('findByObjectUuid')->willReturn([self::link(contactUid: 'c-2')]);
		try {
			$this->changes->unlinkTargets(ref: new PersonLinkRef(objectUuid: 'obj-1', contactUid: 'c-1', role: null));
			self::fail('no link of the person must be a 404');
		} catch (Exception $e) {
			self::assertSame(404, $e->getCode());
		}

		$this->links->method('findByObjectContactAndRole')->willReturn(null);
		$this->expectExceptionCode(404);
		$this->changes->unlinkTargets(ref: new PersonLinkRef(objectUuid: 'obj-1', contactUid: 'c-1', role: 'witness'));
	}//end testUnlinkingNothingIsNotFound()

	/**
	 * Without a role, findLink answers the person's first link on the object.
	 *
	 * @return void
	 */
	public function testFindLinkWithoutARoleReadsThePersonsLink(): void {
		$link = self::link(contactUid: 'c-1');
		$this->links->expects($this->once())->method('findByObjectAndContact')->with('obj-1', 'c-1')->willReturn($link);

		self::assertSame($link, $this->changes->findLink(ref: new PersonLinkRef(objectUuid: 'obj-1', contactUid: 'c-1', role: null)));
	}//end testFindLinkWithoutARoleReadsThePersonsLink()

	/**
	 * Dates and a trimmed note in the payload are set and stored; null or '' clears; an unreadable date clears.
	 *
	 * @return void
	 */
	public function testPeriodAndNoteAreSetClearedAndStored(): void {
		$link = self::link(contactUid: 'c-1');
		$link->setValidUntil(new \DateTime('2030-01-01'));
		$this->links->expects($this->once())->method('update')->with($link)->willReturnArgument(0);

		$stored = $this->changes->applyPeriodAndNote(link: $link, payload: ['validFrom' => '2026-02-03', 'validUntil' => '', 'note' => '  rep  ']);

		self::assertSame('2026-02-03', $stored->getValidFrom()?->format('Y-m-d'));
		self::assertNull($stored->getValidUntil());
		self::assertSame('rep', $stored->getNote());

		$again = self::link(contactUid: 'c-1');
		$again->setNote('old');
		$links = $this->createMock(ContactLinkMapperInterface::class);
		$links->method('update')->willReturnArgument(0);
		$changes = new PersonLinkChanges(
			links: $links,
			targets: new PersonLinkTargets(contacts: $this->contacts, userLinks: $this->createMock(UserLinkWriter::class))
		);
		$cleared = $changes->applyPeriodAndNote(link: $again, payload: ['validFrom' => 'not a date', 'note' => null]);

		self::assertNull($cleared->getValidFrom());
		self::assertNull($cleared->getNote());
	}//end testPeriodAndNoteAreSetClearedAndStored()

	/**
	 * A payload without validity or note keys leaves the link alone and does not write.
	 *
	 * @return void
	 */
	public function testAPayloadWithoutTheKeysDoesNotWrite(): void {
		$link = self::link(contactUid: 'c-1');
		$link->setNote('keep');
		$this->links->expects($this->never())->method('update');

		self::assertSame($link, $this->changes->applyPeriodAndNote(link: $link, payload: ['role' => 'x']));
		self::assertSame('keep', $link->getNote());
	}//end testAPayloadWithoutTheKeysDoesNotWrite()

	/**
	 * A contact link moving to a role goes through the contact service, so its vCard follows.
	 *
	 * @return void
	 */
	public function testAContactLinksRoleMovesThroughTheContactService(): void {
		$link  = self::link(contactUid: 'c-1', role: 'applicant', id: 9);
		$moved = self::link(contactUid: 'c-1', role: 'witness', id: 9);
		$this->contacts->expects($this->once())->method('updateRole')->with(9, 'witness')->willReturn($moved);
		$this->links->expects($this->never())->method('update');

		self::assertSame($moved, $this->changes->applyRole(link: $link, role: 'witness'));
	}//end testAContactLinksRoleMovesThroughTheContactService()

	/**
	 * A user link's role, and any link's cleared role, is set on the row and stored.
	 *
	 * @return void
	 */
	public function testAUserLinkOrAClearedRoleIsStoredOnTheRow(): void {
		$user = self::link(contactUid: 'u-1', role: 'applicant');
		$user->setUserId('alice');
		$contact = self::link(contactUid: 'c-1', role: 'applicant');
		$this->contacts->expects($this->never())->method('updateRole');
		$this->links->expects($this->exactly(2))->method('update')->willReturnArgument(0);

		self::assertSame('witness', $this->changes->applyRole(link: $user, role: 'witness')->getRole());
		self::assertNull($this->changes->applyRole(link: $contact, role: null)->getRole());
	}//end testAUserLinkOrAClearedRoleIsStoredOnTheRow()
}//end class
