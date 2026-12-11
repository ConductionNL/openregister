<?php

/**
 * A revert where the container answers something that is not the current-run
 * port: it reads as a person writing, so a run lock refuses (fail closed).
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
 *
 * @spec openspec/specs/run-scoped-object-locking/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\RevertHandler;
use OCA\OpenRegister\Service\Object\RevertPoint;
use OCA\OpenRegister\Service\Object\RevertStores;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCP\EventDispatcher\IEventDispatcher;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\ObjectUpdateOptions;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

#[CoversClass(RevertHandler::class)]
#[UsesClass(RevertStores::class)]
#[UsesClass(RevertPoint::class)]
#[UsesClass(PermissionCheckOptions::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(ObjectUpdateOptions::class)]
#[UsesClass(ObjectRef::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(LockedException::class)]
#[UsesClass(Schema::class)]
#[UsesClass(Register::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(StatisticsScope::class)]
final class RevertHandlerForeignRunPortTest extends TestCase {

	public function testAForeignRunPortReadsAsAPersonAndARunLockRefuses(): void {
		$register = new Register();
		$register->setId(5);
		$schema = new Schema();
		$schema->setId(7);
		$object = new ObjectEntity();
		$object->setId(11);
		$object->setUuid('obj-1');
		$object->setRegister('5');
		$object->setSchema('7');
		$object->setLocked(['kind' => ObjectEntity::LOCK_KIND_RUN, 'runUuid' => 'run-1', 'user' => 'alice', 'expiration' => (new \DateTime('+1 hour'))->format('c')]);

		$magic = $this->createMock(MagicMapper::class);
		$magic->method('findAcrossAllSources')->willReturn(['object' => $object, 'register' => $register, 'schema' => $schema]);
		$save = $this->createMock(SaveObject::class);
		$save->expects($this->never())->method('updateObject');
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('hasPermission')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => match ($id) {
				'userId' => 'alice',
				CurrentFlowRunInterface::class => new stdClass(),
			}
		);

		$handler = new RevertHandler(
			stores: new RevertStores(
				auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				objectEntityMapper: $magic,
				validateHandler: $this->createMock(ValidateObject::class),
				saveObject: $save,
			),
			container: $container,
			eventDispatcher: $this->createMock(IEventDispatcher::class),
			permissionHandler: $permissions,
		);

		$this->expectException(LockedException::class);
		$handler->revert(register: '5', schema: '7', id: 'obj-1', point: new RevertPoint(until: '1.0.1'));
	}//end testAForeignRunPortReadsAsAPersonAndARunLockRefuses()
}//end class
