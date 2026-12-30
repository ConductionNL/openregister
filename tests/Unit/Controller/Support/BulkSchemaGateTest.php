<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BulkControllerServices;
use OCA\OpenRegister\Controller\Support\BulkPlatform;
use OCA\OpenRegister\Controller\Support\BulkSchemaGate;
use OCA\OpenRegister\Controller\Support\BulkStore;
use OCA\OpenRegister\Controller\Support\SessionPrincipal;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ObjectStreamingSaveInterface;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The schema gate BulkController delegates its refusals to.
 */
class BulkSchemaGateTest extends TestCase {
	private SchemaManageGateInterface&MockObject $manage;
	private SchemaMapperInterface&MockObject $schemas;
	private RegisterMapperInterface&MockObject $registers;
	private ObjectStreamingSaveInterface&MockObject $objects;
	private BulkSchemaGate $gate;

	protected function setUp(): void {
		$this->manage    = $this->createMock(originalClassName: SchemaManageGateInterface::class);
		$this->schemas   = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$this->registers = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$this->objects   = $this->createMock(originalClassName: ObjectStreamingSaveInterface::class);
		$services        = new BulkControllerServices(
			store: new BulkStore(
				registerMapper: $this->registers,
				schemaMapper: $this->schemas,
				objectService: $this->objects,
				schemaManageGate: $this->manage,
			),
			platform: new BulkPlatform(
				principal: new SessionPrincipal(
					userSession: $this->createMock(originalClassName: IUserSession::class),
					groupManager: $this->createMock(originalClassName: IGroupManager::class)
				),
				db: $this->createMock(originalClassName: IDBConnection::class),
			),
		);
		$this->gate      = new BulkSchemaGate(services: $services);
	}

	public function testAnAdministratorMayEmptyWholeTables(): void {
		$this->manage->method('callerIsAdministrator')->willReturn(true);

		$this->assertTrue(condition: $this->gate->callerIsAdministrator());
		$this->assertNull(actual: $this->gate->wholeTableDeleteRefusal());
	}

	public function testAnyoneElseIsRefusedWithA403(): void {
		$this->manage->method('callerIsAdministrator')->willReturn(false);

		$this->assertFalse(condition: $this->gate->callerIsAdministrator());
		$this->assertSame(expected: 403, actual: $this->gate->wholeTableDeleteRefusal()->getStatus());
	}

	public function testAMixedSchemaBatchSkipsTheSingleSchemaGate(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->assertNull(actual: $this->gate->refusedSchema(schemaId: 0));
	}

	public function testASchemaTheCallerMayNotManageIsRefused(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->manage->method('mayManage')->willReturn(false);

		$this->assertSame(expected: 403, actual: $this->gate->refusedSchema(schemaId: 7)->getStatus());
	}

	public function testASchemaTheCallerMayManagePasses(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->manage->method('mayManage')->willReturn(true);

		$this->assertNull(actual: $this->gate->refusedSchema(schemaId: 7));
	}

	public function testAMissingSchemaIs404(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertSame(expected: 404, actual: $this->gate->refusedSchema(schemaId: 7)->getStatus());
	}

	public function testARowWithoutASchemaIsRefusedInAMixedBatch(): void {
		$this->manage->method('firstUnmanageableRowSchema')->willReturn(SchemaManageGateInterface::NO_SCHEMA);

		$this->assertNull(actual: $this->gate->refusedRowSchemas(isMixedSchema: false, objects: [[]]));
		$this->assertSame(expected: 400, actual: $this->gate->refusedRowSchemas(isMixedSchema: true, objects: [[]])->getStatus());
	}

	public function testARowNamingAnUnmanageableSchemaIsRefusedWithItsName(): void {
		$this->manage->method('firstUnmanageableRowSchema')->willReturn('people');

		$refusal = $this->gate->refusedRowSchemas(isMixedSchema: true, objects: [['@self' => ['schema' => 'people']]]);

		$this->assertSame(expected: 403, actual: $refusal->getStatus());
		$this->assertStringEndsWith(suffix: 'on schema people', string: $refusal->getData()['error']);
	}

	public function testASingleSchemaBatchKeepsItsRows(): void {
		$rows = [['title' => 'a']];

		$this->assertSame(expected: $rows, actual: $this->gate->scopedRows(objects: $rows, resolved: ['register' => 1, 'schema' => 2]));
	}
}
