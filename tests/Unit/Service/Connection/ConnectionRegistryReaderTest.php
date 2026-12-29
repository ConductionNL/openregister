<?php

/**
 * Unit tests for ConnectionRegistryReader: which register and schema it reads, what it passes
 * to the object search, how it shapes the rows, and when it refuses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Connection\ConnectionRegistryMissingException;
use OCA\OpenRegister\Service\Connection\ConnectionRegistryReader;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The reader finds the integriq register, the schema by slug among that register's schemas,
 * and returns the found rows as arrays.
 */
#[CoversClass(ConnectionRegistryReader::class)]
#[UsesClass(ConnectionRegistryMissingException::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
final class ConnectionRegistryReaderTest extends TestCase {

	/**
	 * The register mapper.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The object operations.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}//end setUp()

	/**
	 * The reader under test.
	 *
	 * @return ConnectionRegistryReader
	 */
	private function reader(): ConnectionRegistryReader {
		return new ConnectionRegistryReader(registers: $this->registers, schemas: $this->schemas, objects: $this->objects);
	}//end reader()

	/**
	 * A register that holds the given schema ids.
	 *
	 * @param array<int, int> $schemaIds The schema ids.
	 *
	 * @return Register
	 */
	private function register(array $schemaIds): Register {
		$register = new Register();
		$register->setSchemas($schemaIds);
		return $register;
	}//end register()

	/**
	 * The integriq register is looked up by its slug, without RBAC or multitenancy, and the
	 * schema is looked up by slug among that register's own schemas.
	 *
	 * @return void
	 */
	public function testItLooksUpTheIntegriqRegisterAndTheSchemaAmongItsSchemas(): void {
		$this->registers->expects($this->once())->method('find')
			->with('integriq', false, false)
			->willReturn($this->register([3, 7]));
		$this->schemas->expects($this->once())->method('findBySlugInIds')
			->with('synchronization_run', [3, 7])
			->willReturn(null);
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->reader()->rows('synchronization_run', 5));
	}//end testItLooksUpTheIntegriqRegisterAndTheSchemaAmongItsSchemas()

	/**
	 * The limit and sort reach the object search, scoped to the register and schema found.
	 *
	 * @return void
	 */
	public function testLimitAndSortReachTheSearchOnTheFoundRegisterAndSchema(): void {
		$register = $this->register([4]);
		$schema = new Schema();
		$this->registers->method('find')->willReturn($register);
		$this->schemas->method('findBySlugInIds')->willReturn($schema);
		$this->objects->expects($this->once())->method('setRegister')->with($register)->willReturnSelf();
		$this->objects->expects($this->once())->method('setSchema')->with($schema)->willReturnSelf();
		$this->objects->expects($this->once())->method('findAll')
			->with(['limit' => 25, 'sort' => ['created' => 'DESC']])
			->willReturn([]);

		$this->assertSame([], $this->reader()->rows('synchronization_run', 25, ['created' => 'DESC']));
	}//end testLimitAndSortReachTheSearchOnTheFoundRegisterAndSchema()

	/**
	 * Without a sort, an empty sort is passed.
	 *
	 * @return void
	 */
	public function testTheSortDefaultsToEmpty(): void {
		$this->registers->method('find')->willReturn($this->register([4]));
		$this->schemas->method('findBySlugInIds')->willReturn(new Schema());
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$this->objects->expects($this->once())->method('findAll')
			->with(['limit' => 1, 'sort' => []])
			->willReturn([]);

		$this->reader()->rows('endpoint', 1);
	}//end testTheSortDefaultsToEmpty()

	/**
	 * Array rows are kept in order, and rows that are neither arrays nor serialisable are dropped.
	 *
	 * @return void
	 */
	public function testArrayRowsAreKeptAndOtherRowsDropped(): void {
		$this->registers->method('find')->willReturn($this->register([4]));
		$this->schemas->method('findBySlugInIds')->willReturn(new Schema());
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$this->objects->method('findAll')->willReturn([
			['id' => 'a'],
			'not a row',
			42,
			new \stdClass(),
			['id' => 'b'],
		]);

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $this->reader()->rows('synchronization_run', 10));
	}//end testArrayRowsAreKeptAndOtherRowsDropped()

	/**
	 * Without the integriq register the reader refuses with its own exception.
	 *
	 * @return void
	 */
	public function testAMissingRegisterIsRefused(): void {
		$this->registers->method('find')->willThrowException(new DoesNotExistException('no register'));
		$this->schemas->expects($this->never())->method('findBySlugInIds');

		$this->expectException(ConnectionRegistryMissingException::class);
		$this->expectExceptionMessage('integriq is not installed');

		$this->reader()->rows('synchronization_run', 10);
	}//end testAMissingRegisterIsRefused()
}//end class
