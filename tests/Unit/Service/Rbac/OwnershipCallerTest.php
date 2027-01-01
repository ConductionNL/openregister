<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\GrantCaller;
use OCA\OpenRegister\Service\Rbac\GrantedPrincipal;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\OwnershipCaller;
use OCA\OpenRegister\Service\Rbac\OwnershipGuards;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Who the caller of an ownership change is, and the checks that refuse one.
 */
final class OwnershipCallerTest extends TestCase {
	private IUserSession&MockObject $session;

	private IGroupManager&MockObject $groups;

	private IUserManager&MockObject $users;

	private GrantManageGuard&MockObject $grantManage;

	protected function setUp(): void {
		$this->session     = $this->createMock(IUserSession::class);
		$this->groups      = $this->createMock(IGroupManager::class);
		$this->users       = $this->createMock(IUserManager::class);
		$this->grantManage = $this->createMock(GrantManageGuard::class);
	}

	private function caller(): OwnershipCaller {
		return new OwnershipCaller(
			guards: new OwnershipGuards(
				userSession: $this->session,
				grantManage: $this->grantManage,
				permissions: $this->createMock(PermissionHandlerInterface::class),
			),
			sources: new OwnershipSources(
				directory: new PrincipalDirectory(userManager: $this->users, groupManager: $this->groups),
				lookup: (new ReflectionClass(ObjectLookup::class))->newInstanceWithoutConstructor(),
			),
		);
	}

	private function signedIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}

	public function testUidIsTheSignedInUserOrNull(): void {
		$this->assertNull($this->caller()->uid());

		$this->signedIn(uid: 'alice');
		$this->assertSame('alice', $this->caller()->uid());
	}

	public function testAnAdministratorPassesRequireAdmin(): void {
		$this->signedIn(uid: 'root-' . uniqid());
		$this->groups->method('isAdmin')->willReturn(true);

		$this->assertTrue($this->caller()->isAdministrator());
		$this->caller()->requireAdmin();
	}

	public function testANonAdministratorIsRefused(): void {
		$this->signedIn(uid: 'bob-' . uniqid());
		$this->groups->method('isAdmin')->willReturn(false);

		$this->assertFalse($this->caller()->isAdministrator());
		$this->expectException(NotAuthorizedException::class);
		$this->caller()->requireAdmin();
	}

	public function testWithoutASessionNobodyIsAdministrator(): void {
		$this->groups->expects($this->never())->method('isAdmin');

		$this->assertFalse($this->caller()->isAdministrator());
	}

	public function testRequireExistingUserRefusesAnEmptyOrUnknownUid(): void {
		// The directory would accept an empty uid: the refusal must come from the check itself.
		$this->users->method('userExists')->willReturnCallback(fn (string $uid): bool => in_array($uid, ['carol', ''], true));

		$this->caller()->requireExistingUser(uid: 'carol');
		$this->assertTrue($this->caller()->userExists(uid: 'carol'));

		foreach (['', 'dave'] as $uid) {
			try {
				$this->caller()->requireExistingUser(uid: $uid);
				$this->fail('No refusal for "' . $uid . '"');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('No such user: ' . $uid, $e->getMessage());
			}
		}
	}

	public function testOnlyTheOwnerOrAnAdministratorMayNameTheOwnerGroup(): void {
		$this->signedIn(uid: 'erin');
		$this->grantManage->method('admittedAs')->willReturn(null);

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('Only the owner or an administrator may change who owns this record');
		$this->caller()->requireMayNameOwnerGroup(object: new ObjectEntity(), group: 'team');
	}

	public function testAManagerMayNotNameTheirOwnGroup(): void {
		$this->signedIn(uid: 'erin');
		$this->groups->method('getUserGroupIds')->willReturn(['team']);
		$this->grantManage->method('admittedAs')->willReturn('manager');
		$this->grantManage->expects($this->once())->method('letsItselfIn')
			->with(
				'manager',
				$this->callback(fn (GrantCaller $c): bool => $c->userId === 'erin' && $c->userGroups === ['team']),
				$this->callback(fn (GrantedPrincipal $p): bool => $p->group === 'team')
			)
			->willReturn(true);

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('does not let its holder name its own group');
		$this->caller()->requireMayNameOwnerGroup(object: new ObjectEntity(), group: 'team');
	}

	public function testWithoutASessionTheCallerHasNoUserAndNoGroups(): void {
		$this->groups->expects($this->never())->method('getUserGroupIds');
		$this->grantManage->expects($this->once())->method('admittedAs')
			->with($this->callback(fn (GrantCaller $c): bool => $c->userId === null && $c->userGroups === []), $this->anything())
			->willReturn(null);

		$this->expectException(NotAuthorizedException::class);
		$this->caller()->requireMayNameOwnerGroup(object: new ObjectEntity(), group: 'team');
	}

	public function testAnAdmittedCallerMayNameAnotherGroup(): void {
		$this->signedIn(uid: 'erin');
		$this->groups->method('getUserGroupIds')->willReturn(['team']);
		$this->grantManage->method('admittedAs')->willReturn('owner');
		$this->grantManage->method('letsItselfIn')->willReturn(false);

		$this->caller()->requireMayNameOwnerGroup(object: new ObjectEntity(), group: 'other');
		$this->addToAssertionCount(1);
	}
}
