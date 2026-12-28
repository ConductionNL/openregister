<?php

/**
 * Tests for WrittenRuleAdmission, which asks whether a schema's own written rule admits the caller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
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
 * A written rule admits only when the schema has a rule for the verb, a group of the caller passes it,
 * and the ordinary permission check agrees; anything unresolvable admits nobody.
 */
final class WrittenRuleAdmissionBranchTest extends TestCase {

	/**
	 * The permission handler.
	 *
	 * @var PermissionHandlerInterface&MockObject
	 */
	private PermissionHandlerInterface&MockObject $handler;

	/**
	 * The admission under test, for caller alice in group "editors".
	 *
	 * @var WrittenRuleAdmission
	 */
	private WrittenRuleAdmission $admission;

	/**
	 * An admission for alice, a member of "editors".
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->handler = $this->createMock(originalClassName: PermissionHandlerInterface::class);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn(value: 'alice');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(value: $user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(value: ['editors']);

		$this->admission = new WrittenRuleAdmission(caller: new CallerContext(userSession: $session, groupManager: $groups));
	}//end setUp()

	/**
	 * A run of the update verb on an object owned by bob.
	 *
	 * @return WrittenRuleRun The run.
	 */
	private function updateRun(): WrittenRuleRun {
		$object = new ObjectEntity();
		$object->setOwner('bob');

		return new WrittenRuleRun(handler: $this->handler, schema: new Schema(), action: 'update', object: $object);
	}//end updateRun()

	/**
	 * With a rule for the verb, a passing group and an agreeing permission check, the caller is admitted.
	 *
	 * @return void
	 */
	public function testAdmitsWhenAGroupPassesAndPermissionAgrees(): void {
		$this->handler->method('resolveAuthorization')->willReturn(value: ['update' => ['editors'], 'read' => ['public']]);
		$asked = [];
		$this->handler->method('hasGroupPermission')->willReturnCallback(
			function (GroupRuleRequest $request) use (&$asked): bool {
				$asked[] = $request->groupId;
				self::assertSame(expected: ['update' => ['editors']], actual: $request->authorization);
				self::assertSame(expected: 'alice', actual: $request->userId);
				return $request->groupId === 'editors';
			}
		);
		$this->handler->expects($this->once())->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask): bool {
				self::assertSame(expected: 'update', actual: $ask->action);
				self::assertSame(expected: 'alice', actual: $ask->userId);
				self::assertSame(expected: 'bob', actual: $ask->objectOwner);
				return true;
			}
		);

		self::assertTrue(condition: $this->admission->admits(run: $this->updateRun()));
		self::assertSame(expected: ['authenticated', 'editors'], actual: $asked);
	}//end testAdmitsWhenAGroupPassesAndPermissionAgrees()

	/**
	 * When no group of the caller passes the rule, the permission check is not even asked.
	 *
	 * @return void
	 */
	public function testRefusesWhenNoGroupPasses(): void {
		$this->handler->method('resolveAuthorization')->willReturn(value: ['update' => ['managers']]);
		$this->handler->method('hasGroupPermission')->willReturn(value: false);
		$this->handler->expects($this->never())->method('hasPermission');

		self::assertFalse(condition: $this->admission->admits(run: $this->updateRun()));
	}//end testRefusesWhenNoGroupPasses()

	/**
	 * A passing group is not enough when the ordinary permission check refuses.
	 *
	 * @return void
	 */
	public function testRefusesWhenPermissionDisagrees(): void {
		$this->handler->method('resolveAuthorization')->willReturn(value: ['update' => ['editors']]);
		$this->handler->method('hasGroupPermission')->willReturn(value: true);
		$this->handler->method('hasPermission')->willReturn(value: false);

		self::assertFalse(condition: $this->admission->admits(run: $this->updateRun()));
	}//end testRefusesWhenPermissionDisagrees()

	/**
	 * No rule for the verb, a malformed rule, or rules that cannot be resolved admit nobody.
	 *
	 * @return void
	 */
	public function testFailsClosedWithoutAUsableRule(): void {
		$this->handler->method('hasGroupPermission')->willReturn(value: true);
		$this->handler->method('hasPermission')->willReturn(value: true);
		$this->handler->method('resolveAuthorization')->willReturnOnConsecutiveCalls(
			['read' => ['public']],
			['update' => []],
			['update' => 'editors'],
			null,
			$this->throwException(exception: new RuntimeException(message: 'broken rule'))
		);

		for ($i = 0; $i < 5; $i++) {
			self::assertFalse(condition: $this->admission->admits(run: $this->updateRun()), message: 'case '.$i);
		}
	}//end testFailsClosedWithoutAUsableRule()
}//end class
