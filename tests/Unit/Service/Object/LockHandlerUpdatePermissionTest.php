<?php

/**
 * A user lock needs update permission on the object.
 *
 * A lock refuses every other writer, and one taken without a duration holds
 * until it is unlocked, so a reader who may only read the object must not be
 * able to take it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectLock;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRunStep;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\AdvisoryLockStore;
use OCA\OpenRegister\Service\Object\LockAuthorization;
use OCA\OpenRegister\Service\Object\LockHandler;
use OCA\OpenRegister\Service\Object\LockStores;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\LockHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\LockRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\LockRunStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\LockAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\LockStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Contract\LockRequest::class)]
#[UsesClass(\OCA\OpenRegister\Contract\LockRunStep::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
final class LockHandlerUpdatePermissionTest extends TestCase {

	private const OBJ = 'obj-11111111-2222-3333-4444-555555555555';

	/**
	 * The mapper that resolves and locks the object.
	 *
	 * @var MagicMapper
	 */
	private MagicMapper $magic;

	/**
	 * The RBAC check under test.
	 *
	 * @var PermissionHandler
	 */
	private PermissionHandler $permissions;

	/**
	 * The object's schema.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * The object asked for.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $object;

	/**
	 * Wire a handler over mocks that resolves one object.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->magic = $this->createMock(MagicMapper::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->schema = new Schema();

		$this->object = new ObjectEntity();
		$this->object->setUuid(self::OBJ);
		$this->object->setOwner('owner-uid');

		$this->magic->method('findAcross')->willReturn(
			[
				'object' => $this->object,
				'register' => new Register(),
				'schema' => $this->schema,
			]
		);
	}//end setUp()

	/**
	 * The handler under test.
	 *
	 * @return LockHandler The handler.
	 */
	private function handler(): LockHandler {
		return new LockHandler(
			stores: new LockStores(
				magicMapper: $this->magic,
				auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				advisory: $this->createMock(AdvisoryLockStore::class),
				runLocks: null
			),
			logger: $this->createMock(LoggerInterface::class),
			authorization: new LockAuthorization(
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class),
				schemaMapper: $this->createMock(SchemaMapper::class),
				permissionHandler: $this->permissions
			)
		);
	}//end handler()

	/**
	 * A reader without update permission is refused, and nothing is locked.
	 *
	 * @return void
	 */
	public function testAReaderWithoutUpdatePermissionCannotLock(): void {
		$this->permissions->expects($this->once())
			->method('checkPermission')
			->with(
				$this->schema,
				'update',
				new PermissionCheckOptions(objectOwner: 'owner-uid', object: $this->object),
				true
			)
			->willThrowException(new NotAuthorizedException(message: 'No update permission'));
		$this->magic->expects($this->never())->method('lockIn');

		$this->expectException(NotAuthorizedException::class);
		$this->handler()->lock(
			request: new LockRequest(identifier: self::OBJ, process: null, duration: null, runStep: new LockRunStep(runUuid: null, nodeId: null))
		);
	}//end testAReaderWithoutUpdatePermissionCannotLock()

	/**
	 * A user who may update the object takes the lock.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/lock-needs-update-permission/spec.md#scenario-a-handler-locks-a-finished-ticket
	 */
	public function testAWriterTakesTheLock(): void {
		$this->permissions->expects($this->once())->method('checkPermission');
		// No duration asked: the lock is taken without one, so it holds until unlocked.
		$this->magic->expects($this->once())
			->method('lockIn')
			->with(
				$this->isInstanceOf(RegisterSchema::class),
				$this->callback(fn (MagicObjectLock $lock): bool => $lock->entity === $this->object && $lock->duration === null)
			)
			->willReturn($this->object);

		$result = $this->handler()->lock(
			request: new LockRequest(identifier: self::OBJ, process: null, duration: null, runStep: new LockRunStep(runUuid: null, nodeId: null))
		);

		$this->assertSame(self::OBJ, $result['uuid']);
	}//end testAWriterTakesTheLock()

	/**
	 * A Default Organisation row the caller reads only as shipped configuration
	 * is not locked, even with update permission.
	 *
	 * @return void
	 */
	public function testShippedConfigurationOfAnotherOrganisationIsNotLocked(): void {
		$this->permissions->expects($this->once())->method('checkPermission');
		$this->magic->method('readsOnlyAsShippedConfiguration')->with($this->object)->willReturn(true);
		$this->magic->expects($this->never())->method('lockIn');

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('You may not lock this object.');
		$this->handler()->lock(
			request: new LockRequest(identifier: self::OBJ, process: null, duration: null, runStep: new LockRunStep(runUuid: null, nodeId: null))
		);
	}//end testShippedConfigurationOfAnotherOrganisationIsNotLocked()

	/**
	 * A flow run authorizes at its own call site, so the handler does not ask.
	 *
	 * @return void
	 */
	public function testARunWithoutUpdatePermissionCannotLock(): void {
		$this->permissions->expects($this->once())
			->method('checkPermission')
			->with(
				$this->schema,
				'update',
				new PermissionCheckOptions(objectOwner: 'owner-uid', object: $this->object),
				true
			)
			->willThrowException(new NotAuthorizedException(message: 'No update permission'));
		$this->magic->expects($this->never())->method('lockIn');

		$this->expectException(NotAuthorizedException::class);
		$this->handler()->lock(
			request: new LockRequest(identifier: self::OBJ, process: null, duration: null, runStep: new LockRunStep(runUuid: 'run-1', nodeId: null))
		);
	}//end testARunWithoutUpdatePermissionCannotLock()
}//end class
