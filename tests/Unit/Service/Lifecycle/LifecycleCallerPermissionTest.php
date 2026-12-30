<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\TransitionGate;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The lifecycle's permission check asks the handler for the caller, the owner and the action.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleCallerPermissionTest extends TestCase
{
	/**
	 * The ask carries the action, the caller's uid and the object's owner; the answer is passed through.
	 *
	 * @return void
	 */
	public function testAsksTheHandlerForTheCallerAndAction(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$asks    = [];
		$handler = $this->createMock(originalClassName: ObjectAccessInterface::class);
		$handler->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask) use (&$asks): bool {
				$asks[] = $ask;
				return $ask->action === 'read';
			}
		);

		$object = new ObjectEntity();
		$object->setOwner('bob');
		$check = new LifecycleCallerPermission(permissionHandler: $handler, userSession: $session);

		$this->assertTrue(condition: $check->may(schema: new Schema(), object: $object, action: 'read'));
		$this->assertFalse(condition: $check->may(schema: new Schema(), object: $object, action: 'reopen'));
		$this->assertSame(expected: ['read', 'reopen'], actual: array_map(static fn (PermissionAsk $a): string => $a->action, $asks));
		$this->assertSame(expected: 'alice', actual: $asks[0]->userId);
		$this->assertSame(expected: 'bob', actual: $asks[0]->objectOwner);
		$this->assertSame(expected: $object, actual: $asks[0]->object);
	}//end testAsksTheHandlerForTheCallerAndAction()

	/**
	 * Without a signed-in user the ask carries no uid.
	 *
	 * @return void
	 */
	public function testAnonymousCallerAsksWithoutUid(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$handler = $this->createMock(originalClassName: ObjectAccessInterface::class);
		$handler->expects($this->once())->method('hasPermission')
			->with($this->callback(callback: static fn (PermissionAsk $ask): bool => $ask->userId === null))
			->willReturn(true);

		$check = new LifecycleCallerPermission(permissionHandler: $handler, userSession: $session);
		$this->assertTrue(condition: $check->may(schema: new Schema(), object: new ObjectEntity(), action: 'update'));
	}//end testAnonymousCallerAsksWithoutUid()

	/**
	 * A move without an `authorization` list, or with an empty one, is open to every caller without asking the handler.
	 *
	 * @return void
	 */
	public function testAMoveWithoutAnAuthorizationListIsOpen(): void {
		$handler = $this->createMock(originalClassName: ObjectAccessInterface::class);
		$handler->expects($this->never())->method('isTransitionAuthorized');
		$check = new LifecycleCallerPermission(permissionHandler: $handler, userSession: $this->createMock(originalClassName: IUserSession::class));

		$this->assertTrue(condition: $check->mayMove(spec: ['from' => ['open'], 'to' => 'closed'], schema: new Schema()));
		$this->assertTrue(condition: $check->mayMove(spec: ['from' => ['open'], 'to' => 'closed', 'authorization' => []], schema: new Schema()));
		$this->assertTrue(condition: $check->mayMove(spec: ['authorization' => 'hr'], schema: new Schema()));
	}//end testAMoveWithoutAnAuthorizationListIsOpen()

	/**
	 * A move's `authorization` list is asked for the caller and the schema, and the handler's answer is returned.
	 *
	 * @return void
	 */
	public function testAMoveWithAnAuthorizationListAsksTheHandler(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('teacher');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$schema  = new Schema();
		$asked   = [];
		$handler = $this->createMock(originalClassName: ObjectAccessInterface::class);
		$handler->method('isTransitionAuthorized')->willReturnCallback(
			static function (TransitionGate $gate, ?string $userId) use (&$asked, $schema): bool {
				$asked[] = [$gate->authorizationList, $gate->schema === $schema, $userId];
				return $gate->authorizationList === ['hr'];
			}
		);
		$check = new LifecycleCallerPermission(permissionHandler: $handler, userSession: $session);

		$this->assertTrue(condition: $check->mayMove(spec: ['authorization' => ['hr']], schema: $schema));
		$this->assertFalse(condition: $check->mayMove(spec: ['authorization' => ['compliance-officers']], schema: $schema));
		$this->assertSame(expected: [[['hr'], true, 'teacher'], [['compliance-officers'], true, 'teacher']], actual: $asked);
	}//end testAMoveWithAnAuthorizationListAsksTheHandler()
}//end class
