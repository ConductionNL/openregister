<?php

/**
 * ContactLinkActions tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ContactLinkActions;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ContactPlacement;
use OCA\OpenRegister\Service\ContactServiceInterface;
use OCA\OpenRegister\Service\PersonLinkChange;
use OCA\OpenRegister\Service\PersonLinkRef;
use OCA\OpenRegister\Service\PersonLinkServiceInterface;
use OCA\OpenRegister\Service\PersonLinkTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The contact-link actions of an object: list, link, create, change and remove.
 */
final class ContactLinkActionsTest extends TestCase {

	/**
	 * The contact service.
	 *
	 * @var ContactServiceInterface&MockObject
	 */
	private ContactServiceInterface&MockObject $contacts;

	/**
	 * The person-link service.
	 *
	 * @var PersonLinkServiceInterface&MockObject
	 */
	private PersonLinkServiceInterface&MockObject $links;

	/**
	 * The actions under test.
	 *
	 * @var ContactLinkActions
	 */
	private ContactLinkActions $actions;

	/**
	 * Build the actions around two mocked services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->contacts = $this->createMock(ContactServiceInterface::class);
		$this->links    = $this->createMock(PersonLinkServiceInterface::class);
		$this->actions  = new ContactLinkActions($this->contacts, $this->links);
	}//end setUp()

	/**
	 * An object in a register and, optionally, a schema.
	 *
	 * @param string|null $uuid   The object's uuid.
	 * @param string|null $schema The object's schema reference.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $uuid='obj-1', ?string $schema='7'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('3');
		$object->setSchema($schema);

		return $object;
	}//end object()

	/**
	 * Listing passes the object's uuid and its numeric schema id.
	 *
	 * @return void
	 */
	public function testListingAsksForTheObjectsLinksWithItsSchemaId(): void {
		$this->links->expects($this->once())->method('listForObject')
			->with('obj-1', 7)
			->willReturn([['contactUid' => 'c-1']]);

		$response = $this->actions->listFor($this->object());

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['contactUid' => 'c-1']], $response->getData());
	}//end testListingAsksForTheObjectsLinksWithItsSchemaId()

	/**
	 * A schema reference that is not a number, or none at all, is passed as no schema.
	 *
	 * @return void
	 */
	public function testANonNumericOrMissingSchemaIsPassedAsNone(): void {
		$this->links->expects($this->exactly(2))->method('listForObject')
			->with('obj-1', null)
			->willReturn([]);

		$this->actions->listFor($this->object(schema: 'persons'));
		$this->actions->listFor($this->object(schema: null));
	}//end testANonNumericOrMissingSchemaIsPassedAsNone()

	/**
	 * A contact's objects come straight from the contact service.
	 *
	 * @return void
	 */
	public function testAContactsObjectsComeFromTheContactService(): void {
		$this->contacts->expects($this->once())->method('getObjectsForContact')
			->with('c-1')
			->willReturn([['uuid' => 'obj-1']]);

		$this->assertSame([['uuid' => 'obj-1']], $this->actions->objectsOf('c-1'));
	}//end testAContactsObjectsComeFromTheContactService()

	/**
	 * Linking a named person links that person to the object and answers 201.
	 *
	 * @return void
	 */
	public function testLinkingANamedPersonLinksThatPerson(): void {
		$link    = new ContactLink();
		$payload = ['userId' => 'alice', 'role' => 'owner'];
		$this->contacts->expects($this->never())->method('createAndLinkContact');
		$this->links->expects($this->once())->method('linkPerson')
			->with(
				$this->callback(fn (PersonLinkTarget $t): bool => $t->objectUuid === 'obj-1' && $t->registerId === 3 && $t->schemaId === 7),
				$payload
			)
			->willReturn($link);

		$response = $this->actions->link($this->object(), $payload);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame($link, $response->getData());
	}//end testLinkingANamedPersonLinksThatPerson()

	/**
	 * An address-book contact counts as a named person, even when a name is given too.
	 *
	 * @return void
	 */
	public function testAnAddressBookContactWithANameIsLinkedNotCreated(): void {
		$payload = ['addressbookId' => 'ab', 'contactUri' => 'x.vcf', 'fullName' => 'Bob'];
		$this->contacts->expects($this->never())->method('createAndLinkContact');
		$this->links->expects($this->once())->method('linkPerson')->willReturn(new ContactLink());

		$this->assertSame(201, $this->actions->link($this->object(), $payload)->getStatus());
	}//end testAnAddressBookContactWithANameIsLinkedNotCreated()

	/**
	 * Only a name and no person: a new contact is created and linked in the object's place.
	 *
	 * @return void
	 */
	public function testLinkingOnlyANameCreatesTheContact(): void {
		$created = new ContactLink();
		$this->links->expects($this->never())->method('linkPerson');
		$this->contacts->expects($this->once())->method('createAndLinkContact')
			->with(
				$this->callback(
					fn (ContactPlacement $p): bool => $p->objectUuid === 'obj-1' && $p->registerId === 3
						&& $p->schemaId === 7 && $p->role === 'witness'
				),
				['displayName' => 'Bob', 'role' => 'witness']
			)
			->willReturn($created);

		$response = $this->actions->link($this->object(), ['displayName' => 'Bob', 'role' => 'witness']);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame($created, $response->getData());
	}//end testLinkingOnlyANameCreatesTheContact()

	/**
	 * Creating refuses an existing contact and a missing name, without calling a service.
	 *
	 * @return void
	 */
	public function testCreatingRefusesAnExistingContactOrNoName(): void {
		$this->contacts->expects($this->never())->method('createAndLinkContact');

		$existing = $this->actions->createNew($this->object(), ['contactUri' => 'x.vcf', 'displayName' => 'Bob']);
		$this->assertSame(400, $existing->getStatus());
		$this->assertSame(['error' => 'Use POST /contacts to link an existing contact'], $existing->getData());

		$blank = $this->actions->createNew($this->object(), ['displayName' => '   ']);
		$this->assertSame(400, $blank->getStatus());
		$this->assertSame(['error' => 'displayName is required'], $blank->getData());
	}//end testCreatingRefusesAnExistingContactOrNoName()

	/**
	 * Creating with a full name only is enough; no role is passed as none.
	 *
	 * @return void
	 */
	public function testCreatingWithAFullNameCreatesTheContact(): void {
		$this->contacts->expects($this->once())->method('createAndLinkContact')
			->with($this->callback(fn (ContactPlacement $p): bool => $p->role === null), ['fullName' => 'Bob Builder'])
			->willReturn(new ContactLink());

		$this->assertSame(201, $this->actions->createNew($this->object(), ['fullName' => 'Bob Builder'])->getStatus());
	}//end testCreatingWithAFullNameCreatesTheContact()

	/**
	 * A change passes only the role, dates and note, under the link's current role.
	 *
	 * @return void
	 */
	public function testAChangePassesOnlyTheEditableFields(): void {
		$changed = new ContactLink();
		$this->links->expects($this->once())->method('changeLink')
			->with($this->callback(function (PersonLinkChange $c): bool {
				return $c->ref->objectUuid === 'obj-1'
					&& $c->ref->contactUid === 'c-1'
					&& $c->ref->role === 'owner'
					&& $c->schemaId === 7
					&& $c->changes === ['role' => 'witness', 'note' => 'n'];
			}))
			->willReturn($changed);

		$response = $this->actions->change($this->object(), 'c-1', ['role' => 'witness', 'note' => 'n', 'objectUuid' => 'other'], 'owner');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($changed, $response->getData());
	}//end testAChangePassesOnlyTheEditableFields()

	/**
	 * A numeric contact id is a link id: it is unlinked from this object only.
	 *
	 * @return void
	 */
	public function testANumericIdRemovesThatOneLink(): void {
		$this->links->expects($this->never())->method('removeLinks');
		$this->contacts->expects($this->once())->method('unlinkContact')->with(42, 'obj-1');

		$response = $this->actions->remove($this->object(), '42', null);

		$this->assertSame(['success' => true], $response->getData());
	}//end testANumericIdRemovesThatOneLink()

	/**
	 * A contact uid removes that contact's links, with the role, and reports how many went.
	 *
	 * @return void
	 */
	public function testAContactUidRemovesItsLinksAndCountsThem(): void {
		$this->contacts->expects($this->never())->method('unlinkContact');
		$this->links->expects($this->once())->method('removeLinks')
			->with($this->callback(fn (PersonLinkRef $r): bool => $r->objectUuid === 'obj-1' && $r->contactUid === 'c-1' && $r->role === 'owner'))
			->willReturn(2);

		$response = $this->actions->remove($this->object(), 'c-1', 'owner');

		$this->assertSame(['success' => true, 'removed' => 2], $response->getData());
	}//end testAContactUidRemovesItsLinksAndCountsThem()

	/**
	 * An object without a uuid owns no links: removing answers 404 and touches nothing.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAUuidRemovesNothing(): void {
		$this->contacts->expects($this->never())->method('unlinkContact');
		$this->links->expects($this->never())->method('removeLinks');

		foreach ([null, ''] as $uuid) {
			$response = $this->actions->remove($this->object(uuid: $uuid), '42', null);
			$this->assertSame(404, $response->getStatus());
			$this->assertSame(['error' => 'Contact link not found'], $response->getData());
		}
	}//end testAnObjectWithoutAUuidRemovesNothing()
}//end class
