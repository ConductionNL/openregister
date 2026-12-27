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
use OCA\OpenRegister\Controller\Support\BulkTableDeletes;
use OCA\OpenRegister\Controller\Support\SessionPrincipal;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\ObjectStreamingSaveInterface;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The gate and the whole-table deletes that BulkController delegates to.
 */
class BulkSchemaGateAndTableDeletesTest extends TestCase {
	private SchemaManageGateInterface&MockObject $manage;
	private SchemaMapperInterface&MockObject $schemas;
	private RegisterMapperInterface&MockObject $registers;
	private ObjectStreamingSaveInterface&MockObject $objects;
	private BulkSchemaGate $gate;
	private BulkTableDeletes $deletes;

	protected function setUp(): void {
		$this->manage    = $this->createMock(SchemaManageGateInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->objects   = $this->createMock(ObjectStreamingSaveInterface::class);
		$services        = new BulkControllerServices(
			store: new BulkStore(
				registerMapper: $this->registers,
				schemaMapper: $this->schemas,
				objectService: $this->objects,
				schemaManageGate: $this->manage,
			),
			platform: new BulkPlatform(
				principal: new SessionPrincipal(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class)
				),
				db: $this->createMock(IDBConnection::class),
			),
		);
		$this->gate      = new BulkSchemaGate(services: $services);
		$this->deletes   = new BulkTableDeletes(services: $services, gate: $this->gate);
	}

	public function testAnAdministratorPassesTheAdminOnlyGates(): void {
		$this->manage->method('callerIsAdministrator')->willReturn(true);

		$this->assertNull($this->gate->adminOnly(error: 'no'));
		$this->assertNull($this->gate->wholeTableDeleteRefusal());
	}

	public function testAnyoneElseIsRefusedWithA403(): void {
		$this->manage->method('callerIsAdministrator')->willReturn(false);

		$this->assertSame(403, $this->gate->adminOnly(error: 'only admins')->getStatus());
		$this->assertSame(['error' => 'only admins'], array_intersect_key($this->gate->adminOnly(error: 'only admins')->getData(), ['error' => 1]));
		$this->assertSame(403, $this->gate->wholeTableDeleteRefusal()->getStatus());
	}

	public function testAMixedSchemaBatchSkipsTheSingleSchemaGate(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->assertNull($this->gate->refusedSchema(schemaId: 0));
	}

	public function testASchemaTheCallerMayNotManageIsRefused(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->manage->method('mayManage')->willReturn(false);

		$this->assertSame(403, $this->gate->refusedSchema(schemaId: 7)->getStatus());
	}

	public function testAMissingSchemaIs404(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertSame(404, $this->gate->refusedSchema(schemaId: 7)->getStatus());
		$this->assertSame(404, $this->gate->schemaNotFound(schemaId: 7)->getStatus());
	}

	public function testARowWithoutASchemaIsRefusedInAMixedBatch(): void {
		$this->manage->method('firstUnmanageableRowSchema')->willReturn(SchemaManageGateInterface::NO_SCHEMA);

		$this->assertNull($this->gate->refusedRowSchemas(isMixedSchema: false, objects: [[]]));
		$this->assertSame(400, $this->gate->refusedRowSchemas(isMixedSchema: true, objects: [[]])->getStatus());
	}

	public function testASingleSchemaBatchKeepsItsRows(): void {
		$rows = [['title' => 'a']];

		$this->assertSame($rows, $this->gate->scopedRows(objects: $rows, resolved: ['register' => 1, 'schema' => 2]));
	}

	public function testAMissingRegisterIs404(): void {
		$this->registers->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertSame(404, $this->gate->registerNotFound(registerId: 3)->getStatus());
		$this->assertSame(404, $this->deletes->deleteRegister(register: '3', hardDelete: false)->getStatus());
	}

	public function testANonNumericIdIsRefusedBeforeAnyLookup(): void {
		$this->schemas->expects($this->never())->method('find');
		$this->registers->expects($this->never())->method('find');

		$this->assertSame(400, $this->deletes->deleteSchema(target: new RegisterSchemaRef(register: '1', schema: 'abc'), hardDelete: false)->getStatus());
		$this->assertSame(400, $this->deletes->deleteRegister(register: 'abc', hardDelete: false)->getStatus());
		$this->assertSame(400, $this->deletes->validateSchema(schema: 'abc')->getStatus());
	}

	public function testAHardDeleteOfASchemaDeletesForGood(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->objects->expects($this->once())->method('setRegister')->with('4');
		$this->objects->expects($this->once())->method('setSchema')->with('9');
		$this->objects->expects($this->never())->method('deleteObjectsOfTable');
		$this->objects->expects($this->once())->method('hardDeleteObjectsOfTable')
			->with($this->callback(static fn (RegisterSchemaRef $table): bool => $table->register === 4 && $table->schema === 9))
			->willReturn(['deleted_count' => 2, 'deleted_uuids' => ['a', 'b'], 'schema_id' => 9]);

		$response = $this->deletes->deleteSchema(target: new RegisterSchemaRef(register: '4', schema: '9'), hardDelete: true);

		$this->assertSame(200, $response->getStatus());
	}

	public function testASoftDeleteOfResolvedObjectsReportsTheRegister(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->objects->expects($this->never())->method('hardDeleteObjectsOfTable');
		$this->objects->expects($this->once())->method('deleteObjectsOfTable')->willReturn(['deleted_count' => 1, 'deleted_uuids' => ['a'], 'schema_id' => 9]);

		$response = $this->deletes->deleteSchemaObjects(resolved: ['register' => 4, 'schema' => 9], hardDelete: false);

		$this->assertSame(200, $response->getStatus());
		$this->assertStringContainsString('4', json_encode($response->getData()));
	}

	public function testALockedObjectAnswers423AndOtherFailuresAreLeftToTheController(): void {
		$this->assertSame(423, $this->deletes->refusal(exception: new LockedException())->getStatus());
		$this->assertNull($this->deletes->refusal(exception: new RuntimeException('boom')));
	}
}
