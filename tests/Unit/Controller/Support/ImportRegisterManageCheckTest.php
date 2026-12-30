<?php

/**
 * Unit tests for ImportRegisterManageCheck.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ImportPreviewMappers;
use OCA\OpenRegister\Controller\Support\ImportPreviewPlatform;
use OCA\OpenRegister\Controller\Support\ImportRegisterManageCheck;
use OCA\OpenRegister\Controller\Support\SessionPrincipal;
use OCA\OpenRegister\Db\ImportPreviewMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ImportRegisterManageCheck::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SessionPrincipal::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ImportRegisterManageCheckTest extends TestCase {

	private RegisterMapperInterface&MockObject $registerMapper;

	private IUserSession&MockObject $userSession;

	private IGroupManager&MockObject $groupManager;

	private ImportRegisterManageCheck $check;

	/**
	 * Build the check over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registerMapper = $this->createMock(RegisterMapperInterface::class);
		$this->userSession    = $this->createMock(IUserSession::class);
		$this->groupManager   = $this->createMock(IGroupManager::class);

		$this->check = new ImportRegisterManageCheck(
			mappers: new ImportPreviewMappers(
				previewMapper: $this->createMock(ImportPreviewMapperInterface::class),
				rowMapper: $this->createMock(ImportPreviewRowMapperInterface::class),
				registerMapper: $this->registerMapper,
			),
			platform: new ImportPreviewPlatform(
				principal: new SessionPrincipal(userSession: $this->userSession, groupManager: $this->groupManager),
				jobList: $this->createMock(IJobList::class),
			),
		);
	}//end setUp()

	/**
	 * Sign in a user.
	 *
	 * @param bool $admin Whether the user is an administrator.
	 *
	 * @return IUser&MockObject
	 */
	private function signIn(bool $admin = false): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with('alice')->willReturn($admin);

		return $user;
	}//end signIn()

	/**
	 * A register carrying the given authorization.
	 *
	 * @param array<string, mixed>|null $authorization The register's authorization.
	 *
	 * @return Register
	 */
	private function registerWith(?array $authorization): Register {
		$register = new Register();
		$register->setAuthorization($authorization);

		return $register;
	}//end registerWith()

	/**
	 * Null and the empty string name no register, and the mapper is never asked.
	 *
	 * @return void
	 */
	public function testEmptyReferenceResolvesToNothing(): void {
		$this->registerMapper->expects(self::never())->method('find');

		self::assertNull($this->check->register(null));
		self::assertNull($this->check->register(''));
	}//end testEmptyReferenceResolvesToNothing()

	/**
	 * A reference the mapper resolves returns that register.
	 *
	 * @return void
	 */
	public function testKnownReferenceReturnsTheRegister(): void {
		$register = new Register();
		$this->registerMapper->method('find')->with('zaken')->willReturn($register);

		self::assertSame($register, $this->check->register('zaken'));
	}//end testKnownReferenceReturnsTheRegister()

	/**
	 * A lookup that throws resolves to nothing instead of leaking the error.
	 *
	 * @return void
	 */
	public function testFailingLookupResolvesToNothing(): void {
		$this->registerMapper->method('find')->willThrowException(new \RuntimeException('gone'));

		self::assertNull($this->check->register('zaken'));
	}//end testFailingLookupResolvesToNothing()

	/**
	 * Nobody signed in may manage anything.
	 *
	 * @return void
	 */
	public function testAnonymousCallerMayNotManage(): void {
		$this->userSession->method('getUser')->willReturn(null);

		self::assertFalse($this->check->mayManage($this->registerWith(['manage' => ['staff']])));
	}//end testAnonymousCallerMayNotManage()

	/**
	 * An administrator may manage a register that declares no rule at all.
	 *
	 * @return void
	 */
	public function testAdministratorMayManageAnyRegister(): void {
		$this->signIn(admin: true);

		self::assertTrue($this->check->mayManage($this->registerWith(null)));
	}//end testAdministratorMayManageAnyRegister()

	/**
	 * Default-secure: no manage rule means only administrators.
	 *
	 * @return void
	 */
	public function testRegisterWithoutManageRuleRefusesNonAdmins(): void {
		$user = $this->signIn();
		$this->groupManager->method('getUserGroupIds')->with($user)->willReturn(['staff']);

		self::assertFalse($this->check->mayManage($this->registerWith(null)));
		self::assertFalse($this->check->mayManage($this->registerWith([])));
		self::assertFalse($this->check->mayManage($this->registerWith(['read' => ['staff']])));
	}//end testRegisterWithoutManageRuleRefusesNonAdmins()

	/**
	 * A member of a group named as a bare id may manage.
	 *
	 * @return void
	 */
	public function testMemberOfBareGroupIdMayManage(): void {
		$user = $this->signIn();
		$this->groupManager->method('getUserGroupIds')->with($user)->willReturn(['sales', 'staff']);

		self::assertTrue($this->check->mayManage($this->registerWith(['manage' => ['staff']])));
	}//end testMemberOfBareGroupIdMayManage()

	/**
	 * A group named as `{group: id}` counts too.
	 *
	 * @return void
	 */
	public function testMemberOfGroupObjectMayManage(): void {
		$user = $this->signIn();
		$this->groupManager->method('getUserGroupIds')->with($user)->willReturn(['staff']);

		self::assertTrue($this->check->mayManage($this->registerWith(['manage' => [['group' => 'staff', 'read' => true]]])));
	}//end testMemberOfGroupObjectMayManage()

	/**
	 * A user in none of the named groups is refused.
	 *
	 * @return void
	 */
	public function testNonMemberMayNotManage(): void {
		$user = $this->signIn();
		$this->groupManager->method('getUserGroupIds')->with($user)->willReturn(['sales']);

		self::assertFalse($this->check->mayManage($this->registerWith(['manage' => ['staff', ['group' => 'ops'], 42, ['team' => 'sales']]])));
	}//end testNonMemberMayNotManage()

	/**
	 * A group lookup that fails is a refusal.
	 *
	 * @return void
	 */
	public function testFailingGroupLookupIsARefusal(): void {
		$user = $this->signIn();
		$this->groupManager->method('getUserGroupIds')->with($user)->willThrowException(new \RuntimeException('backend down'));

		self::assertFalse($this->check->mayManage($this->registerWith(['manage' => ['staff']])));
	}//end testFailingGroupLookupIsARefusal()
}//end class
