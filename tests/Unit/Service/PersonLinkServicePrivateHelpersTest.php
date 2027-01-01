<?php

/**
 * PersonLinkService: a role move stored on the link itself, a missing link, and payload dates.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\PersonLinkChanges;
use OCA\OpenRegister\Service\PersonLinkEvents;
use OCA\OpenRegister\Service\PersonLinkRef;
use OCA\OpenRegister\Service\PersonLinkService;
use OCA\OpenRegister\Service\PersonLinkTargets;
use OCA\OpenRegister\Service\UserLinkWriter;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\PersonLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Service\PersonLinkTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\PersonLinkEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\PersonLinkRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PersonLinkChanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PersonLinkContactWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PersonLinkRoles::class)]
final class PersonLinkServicePrivateHelpersTest extends TestCase {

	/**
	 * The link mapper double.
	 *
	 * @var ContactLinkMapper&MockObject
	 */
	private ContactLinkMapper&MockObject $links;

	/**
	 * The contact service double.
	 *
	 * @var ContactService&MockObject
	 */
	private ContactService&MockObject $contacts;

	/**
	 * The service under test.
	 *
	 * @var PersonLinkService
	 */
	private PersonLinkService $service;

	/**
	 * Build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->links = $this->getMockBuilder(ContactLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findByObjectAndContact', 'findByObjectContactAndRole', 'update'])
			->getMock();
		$this->contacts = $this->createMock(ContactService::class);

		$this->service = new PersonLinkService(
			$this->links,
			new PersonLinkTargets($this->contacts, $this->createMock(UserLinkWriter::class)),
			$this->getMockBuilder(SchemaMapper::class)->disableOriginalConstructor()->getMock(),
			new PersonLinkEvents($this->createMock(IEventDispatcher::class))
		);
	}//end setUp()

	/**
	 * Invoke a private method of the service.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		// The link lookup and change helpers moved to PersonLinkChanges, which the service builds itself.
		$owner = $this->service;
		$class = PersonLinkService::class;
		if (method_exists(PersonLinkService::class, $method) === false) {
			$property = new \ReflectionProperty(PersonLinkService::class, 'changes');
			$owner    = $property->getValue($this->service);
			$class    = PersonLinkChanges::class;
		}

		return (new \ReflectionMethod($class, $method))->invokeArgs($owner, $args);
	}//end call()

	/**
	 * A user link moves role on the link row itself; the vCard path is not taken.
	 *
	 * @return void
	 */
	public function testAUserLinkMovesRoleOnTheLinkRow(): void {
		$link = new ContactLink();
		$link->setUserId('alice');
		$link->setRole('applicant');

		$this->contacts->expects($this->never())->method('updateRole');
		$this->links->expects($this->once())->method('update')
			->with($this->callback(static fn (ContactLink $stored): bool => $stored->getRole() === 'handler'))
			->willReturnArgument(0);

		$this->assertSame($link, $this->call('applyRole', [$link, 'handler']));
	}//end testAUserLinkMovesRoleOnTheLinkRow()

	/**
	 * A contact link whose role is cleared is stored on the link row too.
	 *
	 * @return void
	 */
	public function testAContactLinkWithoutRoleIsStoredOnTheLinkRow(): void {
		$link = new ContactLink();
		$link->setRole('applicant');

		$this->contacts->expects($this->never())->method('updateRole');
		$this->links->expects($this->once())->method('update')->willReturnArgument(0);

		$this->assertNull($this->call('applyRole', [$link, null])->getRole());
	}//end testAContactLinkWithoutRoleIsStoredOnTheLinkRow()

	/**
	 * No link for the person, with or without a role, is a 404.
	 *
	 * @return void
	 */
	public function testAMissingLinkIsA404(): void {
		$this->links->method('findByObjectContactAndRole')->willReturn(null);
		$this->links->method('findByObjectAndContact')->willReturn(null);

		foreach (['owner', null] as $role) {
			try {
				$this->call('findLink', [new PersonLinkRef(objectUuid: 'obj-1', contactUid: 'c-1', role: $role)]);
				$this->fail('A missing link was not refused.');
			} catch (Exception $e) {
				$this->assertSame('Contact link not found', $e->getMessage());
				$this->assertSame(404, $e->getCode());
			}
		}
	}//end testAMissingLinkIsA404()

	/**
	 * An empty or unreadable payload date is null; a readable one is that date.
	 *
	 * @return void
	 */
	public function testPayloadDates(): void {
		$this->assertNull($this->call('dateOrNull', ['  ']));
		$this->assertNull($this->call('dateOrNull', [null]));
		$this->assertNull($this->call('dateOrNull', ['not a date at all']));

		$date = $this->call('dateOrNull', ['2026-03-04']);
		$this->assertInstanceOf(DateTime::class, $date);
		$this->assertSame('2026-03-04', $date->format('Y-m-d'));
	}//end testPayloadDates()
}//end class
