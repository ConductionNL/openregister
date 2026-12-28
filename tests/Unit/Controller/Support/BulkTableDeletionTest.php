<?php

/**
 * Unit tests for BulkTableDeletion, the whole-table deletions of the bulk endpoints.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\Support\BulkTableDeletion;
use OCA\OpenRegister\Controller\Support\BulkTableIds;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkTableDeletionTest extends TestCase {

	/**
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $objects;

	/**
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemas;

	/**
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface $registers;

	protected function setUp(): void {
		$this->objects   = $this->createMock(ObjectOperationsInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
	}

	private function deletion(): BulkTableDeletion {
		return new BulkTableDeletion(
			objects: $this->objects,
			ids: new BulkTableIds(schemas: $this->schemas, registers: $this->registers)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function deleted(): array {
		return ['deleted_count' => 2, 'deleted_uuids' => ['a', 'b'], 'schema_id' => 7];
	}

	public function testASchemaIsSoftDeletedOnItsTable(): void {
		$this->objects->expects($this->once())->method('deleteObjectsOfTable')
			->with($this->callback(static fn (RegisterSchemaRef $t): bool => $t->register === 3 && $t->schema === 7))
			->willReturn(self::deleted());
		$this->objects->expects($this->never())->method('hardDeleteObjectsOfTable');
		$this->objects->expects($this->once())->method('setRegister')->with('3');
		$this->objects->expects($this->once())->method('setSchema')->with('7');

		$response = $this->deletion()->deleteSchema(table: ['register' => '3', 'schema' => '7'], hardDelete: false);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(2, $response->getData()['deleted_count']);
		$this->assertSame(7, $response->getData()['schema_id']);
		$this->assertFalse($response->getData()['hard_delete']);
	}

	public function testAHardDeleteRemovesTheTablePermanently(): void {
		$this->objects->expects($this->once())->method('hardDeleteObjectsOfTable')->willReturn(self::deleted());
		$this->objects->expects($this->never())->method('deleteObjectsOfTable');

		$response = $this->deletion()->deleteSchema(table: ['register' => '3', 'schema' => '7'], hardDelete: true);

		$this->assertTrue($response->getData()['hard_delete']);
	}

	public function testANonNumericSchemaIdIsRefusedBeforeAnyLookup(): void {
		$this->schemas->expects($this->never())->method('find');
		$this->objects->expects($this->never())->method('deleteObjectsOfTable');

		$response = $this->deletion()->deleteSchema(table: ['register' => '3', 'schema' => 'people'], hardDelete: false);

		$this->assertSame(400, $response->getStatus());
	}

	public function testAMissingSchemaAnswers404AndDeletesNothing(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->objects->expects($this->never())->method('deleteObjectsOfTable');

		$response = $this->deletion()->deleteSchema(table: ['register' => '3', 'schema' => '99'], hardDelete: false);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $response->getData());
	}

	public function testAResolvedTableAnswersWithItsRegisterId(): void {
		$this->objects->expects($this->once())->method('deleteObjectsOfTable')
			->with($this->callback(static fn (RegisterSchemaRef $t): bool => $t->register === 3 && $t->schema === 7))
			->willReturn(self::deleted());

		$response = $this->deletion()->deleteSchemaObjects(resolved: ['register' => 3, 'schema' => 7], hardDelete: false);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(3, $response->getData()['register_id']);
		$this->assertSame(7, $response->getData()['schema_id']);
	}

	public function testAResolvedTableWithAMissingSchemaAnswers404(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->objects->expects($this->never())->method('deleteObjectsOfTable');

		$response = $this->deletion()->deleteSchemaObjects(resolved: ['register' => 3, 'schema' => 7], hardDelete: true);

		$this->assertSame(404, $response->getStatus());
	}

	public function testARegisterIsDeletedWithTheHardDeleteFlagPassedOn(): void {
		$this->objects->expects($this->once())->method('setRegister')->with('5');
		$this->objects->expects($this->once())->method('deleteObjectsByRegister')->with(5, true)
			->willReturn(['deleted_count' => 4, 'deleted_uuids' => [], 'register_id' => 5]);

		$response = $this->deletion()->deleteRegister(register: '5', hardDelete: true);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(4, $response->getData()['deleted_count']);
	}

	public function testANonNumericOrMissingRegisterIsRefused(): void {
		$this->registers->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->objects->expects($this->never())->method('deleteObjectsByRegister');

		$this->assertSame(400, $this->deletion()->deleteRegister(register: 'main', hardDelete: false)->getStatus());
		$missing = $this->deletion()->deleteRegister(register: '5', hardDelete: false);
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Register not found'], $missing->getData());
	}

	public function testRefusalsByTheObjectsStateKeepTheirStatus(): void {
		$deletion = $this->deletion();

		$this->assertSame(ObjectStateWriteException::HTTP_STATUS, $deletion->refusedByState(exception: new ObjectStateWriteException())->getStatus());
		$locked = $deletion->refusedByState(exception: new LockedException('held by bob'));
		$this->assertSame(LockedException::HTTP_STATUS, $locked->getStatus());
		$this->assertSame(['error' => 'held by bob'], $locked->getData());
		$this->assertSame(403, $deletion->refusedByState(exception: new ArchivalImmutableException(schemaIdentifier: 'dossier'))->getStatus());
	}

	public function testAnyOtherFailureIsLeftToTheController(): void {
		$this->assertNull($this->deletion()->refusedByState(exception: new Exception('database down')));
	}
}
