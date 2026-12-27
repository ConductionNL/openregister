<?php

/**
 * OrganisationSourceAccess decides who may read and write an organisation exposed as an object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-projection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use Exception;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCA\OpenRegister\Service\ObjectSource\OrganisationActingUser;
use OCA\OpenRegister\Service\ObjectSource\OrganisationPublication;
use OCA\OpenRegister\Service\ObjectSource\OrganisationSourceAccess;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(OrganisationSourceAccess::class)]
#[UsesClass(OrganisationActingUser::class)]
#[UsesClass(Organisation::class)]
#[UsesClass(OrganisationPublication::class)]
#[UsesClass(OrganisationPublicationRequestedEvent::class)]
class OrganisationSourceAccessTest extends TestCase {

	private IUserSession&MockObject $session;

	private IGroupManager&MockObject $groups;

	private OrganisationServiceInterface&MockObject $service;

	private LoggerInterface&MockObject $logger;

	private function access(?string $uid, ?OrganisationPublication $publication = null): OrganisationSourceAccess {
		$this->session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$this->session->method('getUser')->willReturn($user);
		$this->groups = $this->createMock(IGroupManager::class);
		$this->service = $this->createMock(OrganisationServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new OrganisationSourceAccess(new OrganisationActingUser($this->session, $this->groups), $this->service, $this->logger, $publication);
	}

	private function organisation(array $users = []): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid('org-1');
		$organisation->setUsers($users);

		return $organisation;
	}

	public function testOnlyASignedInOrganisationAdminMayWrite(): void {
		$anonymous = $this->access(uid: null);
		$this->service->method('isOrganisationAdmin')->willReturn(true);
		$this->assertFalse($anonymous->mayWrite($this->organisation()), 'nobody signed in is never a writer');

		$access = $this->access(uid: 'anna');
		$this->service->method('isOrganisationAdmin')->with('org-1')->willReturn(true);
		$this->assertTrue($access->mayWrite($this->organisation()));

		$access = $this->access(uid: 'bram');
		$this->service->method('isOrganisationAdmin')->willReturn(false);
		$this->assertFalse($access->mayWrite($this->organisation()));
	}

	public function testAnAuthorityCheckThatFailsDeniesAndIsLogged(): void {
		$access = $this->access(uid: 'anna');
		$this->service->method('isOrganisationAdmin')->willThrowException(new Exception('db down'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not check write authority: db down'));

		$this->assertFalse($access->mayWrite($this->organisation()));
	}

	public function testAMemberAndANextcloudAdminMayReadButAStrangerMayNot(): void {
		$member = $this->access(uid: 'anna');
		$this->groups->method('isAdmin')->willReturn(false);
		$this->assertTrue($member->mayRead($this->organisation(users: ['anna'])));

		$stranger = $this->access(uid: 'carl');
		$this->groups->method('isAdmin')->willReturn(false);
		$this->assertFalse($stranger->mayRead($this->organisation(users: ['anna'])));

		$admin = $this->access(uid: 'root');
		$this->groups->method('isAdmin')->with('root')->willReturn(true);
		$this->assertTrue($admin->mayRead($this->organisation()));
	}

	/**
	 * The real publication question, answered by an app that publishes the given uuids.
	 *
	 * @param array<int, string> $published The uuids the asked app publishes.
	 */
	private function publication(array $published): OrganisationPublication {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (OrganisationPublicationRequestedEvent $event) use ($published): void {
				foreach ($published as $uuid) {
					$event->publish($uuid);
				}
			}
		);

		return new OrganisationPublication($this->createMock(OrganisationMapperInterface::class), $dispatcher, $this->createMock(LoggerInterface::class));
	}

	public function testAnAnonymousCallerReadsOnlyAPublishedOrganisation(): void {
		$this->assertFalse($this->access(uid: null)->mayRead($this->organisation()), 'no publication source, nothing is published');
		$this->assertTrue($this->access(uid: null, publication: $this->publication(['org-1']))->mayRead($this->organisation()));
		$this->assertFalse($this->access(uid: null, publication: $this->publication(['org-2']))->mayRead($this->organisation()));
	}

	public function testAFailingMembershipCheckFallsThroughToPublication(): void {
		$access = $this->access(uid: 'anna', publication: $this->publication(['org-1']));
		$this->groups->method('isAdmin')->willThrowException(new Exception('ldap down'));

		$this->assertTrue($access->mayRead($this->organisation()));
	}
}
