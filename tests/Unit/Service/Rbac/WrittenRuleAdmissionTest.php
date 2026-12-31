<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\CallerContext;
use OCA\OpenRegister\Service\Rbac\WrittenRuleAdmission;
use OCA\OpenRegister\Service\Rbac\WrittenRuleRun;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A written rule admits a caller only when the action has its own rule list,
 * one of the caller's groups passes it, and the full permission check agrees.
 */
final class WrittenRuleAdmissionTest extends TestCase {
	private PermissionHandlerInterface&MockObject $handler;

	private IUserSession&MockObject $session;

	private IGroupManager&MockObject $groups;

	protected function setUp(): void {
		$this->handler = $this->createMock(PermissionHandlerInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->groups  = $this->createMock(IGroupManager::class);
	}

	private function admits(string $action = 'update', ?ObjectEntity $object = null): bool {
		$admission = new WrittenRuleAdmission(caller: new CallerContext(userSession: $this->session, groupManager: $this->groups));

		return $admission->admits(run: new WrittenRuleRun(handler: $this->handler, schema: new Schema(), action: $action, object: $object));
	}

	private function signedIn(string $uid, array $groupIds): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
		$this->groups->method('getUserGroupIds')->willReturn($groupIds);
	}

	public function testAnActionWithoutItsOwnRuleListAdmitsNobody(): void {
		$this->signedIn(uid: 'alice', groupIds: ['editors']);
		$this->handler->method('resolveAuthorization')->willReturn(['read' => [['group' => 'editors']], 'update' => []]);
		$this->handler->expects($this->never())->method('hasGroupPermission');
		$this->handler->expects($this->never())->method('hasPermission');

		$this->assertFalse($this->admits(action: 'update'));
	}

	public function testRulesThatCannotBeResolvedAdmitNobody(): void {
		$this->handler->method('resolveAuthorization')->willThrowException(new RuntimeException('broken rule'));
		$this->handler->expects($this->never())->method('hasPermission');

		$this->assertFalse($this->admits());
	}

	public function testARuleListThatIsNotAListAdmitsNobody(): void {
		$this->signedIn(uid: 'alice', groupIds: ['editors']);
		$this->handler->method('resolveAuthorization')->willReturn(['update' => 'editors']);
		$this->handler->expects($this->never())->method('hasGroupPermission');
		$this->handler->expects($this->never())->method('hasPermission');

		$this->assertFalse($this->admits(action: 'update'));
	}

	public function testRulesResolvedToNothingAdmitNobody(): void {
		$this->signedIn(uid: 'alice', groupIds: ['editors']);
		$this->handler->method('resolveAuthorization')->willReturn(null);
		$this->handler->expects($this->never())->method('hasGroupPermission');
		$this->handler->expects($this->never())->method('hasPermission');

		$this->assertFalse($this->admits());
	}

	public function testNoGroupPassingTheRuleAdmitsNobody(): void {
		$this->signedIn(uid: 'alice', groupIds: ['editors']);
		$this->handler->method('resolveAuthorization')->willReturn(['update' => [['group' => 'admins']]]);
		$this->handler->method('hasGroupPermission')->willReturn(false);
		$this->handler->expects($this->never())->method('hasPermission');

		$this->assertFalse($this->admits());
	}

	public function testTheGroupsAreTriedAuthenticatedFirstWithOnlyTheActionsOwnRules(): void {
		$this->signedIn(uid: 'alice', groupIds: ['editors', 'staff']);
		$object = new ObjectEntity();
		$object->setOrganisation('org-1');
		$rules = ['read' => [['group' => 'public']], 'update' => [['group' => 'staff']]];
		$this->handler->method('resolveAuthorization')->willReturn($rules);
		$tried = [];
		$this->handler->method('hasGroupPermission')->willReturnCallback(
			function (GroupRuleRequest $request) use (&$tried): bool {
				$tried[] = $request->groupId;
				$this->assertSame(['update' => [['group' => 'staff']]], $request->authorization);
				$this->assertSame('update', $request->action);
				$this->assertSame('alice', $request->userId);
				$this->assertSame('org-1', $request->objectOrganisation);
				return $request->groupId === 'staff';
			}
		);
		$this->handler->method('hasPermission')->willReturn(true);

		$this->assertTrue($this->admits(action: 'update', object: $object));
		$this->assertSame(['authenticated', 'editors', 'staff'], $tried);
	}

	public function testThePermissionCheckHasTheLastWord(): void {
		$this->signedIn(uid: 'alice', groupIds: []);
		$object = new ObjectEntity();
		$object->setOwner('bob');
		$this->handler->method('resolveAuthorization')->willReturn(['update' => [['group' => 'authenticated']]]);
		$this->handler->method('hasGroupPermission')->willReturn(true);
		$this->handler->expects($this->once())->method('hasPermission')
			->with($this->callback(
				fn (PermissionAsk $ask): bool => $ask->action === 'update'
					&& $ask->check()->userId === 'alice'
					&& $ask->check()->objectOwner === 'bob'
					&& $ask->check()->object === $object
			))
			->willReturn(false);

		$this->assertFalse($this->admits(action: 'update', object: $object));
	}

	public function testWithoutASessionOnlyTheAuthenticatedRuleIsTried(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->groups->expects($this->never())->method('getUserGroupIds');
		$this->handler->method('resolveAuthorization')->willReturn(['update' => [['group' => 'staff']]]);
		$this->handler->expects($this->once())->method('hasGroupPermission')
			->with($this->callback(fn (GroupRuleRequest $r): bool => $r->groupId === 'authenticated' && $r->userId === null))
			->willReturn(false);

		$this->assertFalse($this->admits());
	}
}
