<?php

/**
 * SchemaMagicTables finds a schema's per-register tables, counts what a cascade would delete and drops them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Service\SchemaDefinitionMappers;
use OCA\OpenRegister\Service\SchemaDeletionStores;
use OCA\OpenRegister\Service\SchemaObjectPorts;
use OCA\OpenRegister\Service\SchemaMagicTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(SchemaMagicTables::class)]
#[UsesClass(SchemaDeletionStores::class)]
#[UsesClass(Schema::class)]
#[UsesClass(Register::class)]
#[UsesClass(RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\SchemaDefinitionMappers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\SchemaObjectPorts::class)]
class SchemaMagicTablesTest extends TestCase {

	private ObjectTablesInterface&MockObject $tables;

	private ObjectReaderInterface&MockObject $reader;

	private RegisterMapperInterface&MockObject $registers;

	private LoggerInterface&MockObject $logger;

	private function tables(): SchemaMagicTables {
		$this->tables = $this->createMock(ObjectTablesInterface::class);
		$this->reader = $this->createMock(ObjectReaderInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new SchemaMagicTables(
			new SchemaDeletionStores(
				new SchemaObjectPorts($this->tables, $this->reader, $this->createMock(ObjectAccessInterface::class)),
				new SchemaDefinitionMappers($this->registers, $this->createMock(SchemaMapperInterface::class)),
				$this->createMock(AuditTrailMapper::class)
			),
			$this->logger
		);
	}

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}

	public function testOnlyTheTablesOfThisSchemaAreListedWithTheirRegister(): void {
		$subject = $this->tables();
		$register = new Register();
		$register->setId(3);
		$this->tables->method('getAllRegisterSchemaPairs')->willReturn(
			[['registerId' => 3, 'schemaId' => 9], ['registerId' => 4, 'schemaId' => 10], ['registerId' => 5, 'schemaId' => '9']]
		);
		$this->registers->method('find')->willReturnCallback(
			static fn (int $id): Register => ($id === 3) ? $register : throw new Exception('gone')
		);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('no register entity'));

		$found = $subject->forSchema($this->schema(9));

		$this->assertSame([3, 5], array_column($found, 'registerId'));
		$this->assertSame($register, $found[0]['register']);
		$this->assertNull($found[1]['register'], 'a table whose register is gone is still listed, without it');
		$this->assertSame(ObjectTablesInterface::TABLE_PREFIX . '3_9', $found[0]['tableName']);
	}

	public function testTheCascadeCountComesFromTheTableIncludingDeletedRows(): void {
		$subject = $this->tables();
		$register = new Register();
		$register->setId(3);
		$this->reader->expects($this->once())->method('countIn')->with(
			$this->callback(static fn (RegisterSchema $table): bool => $table->register === $register),
			['_rbac' => false, '_multitenancy' => false, '_includeDeleted' => true]
		)->willReturn(12);

		$this->assertSame(12, $subject->rowsCascadeWouldDelete(['register' => $register], $this->schema(9)));
	}

	public function testATableWithoutARegisterOrOneThatCannotBeCountedCountsAsNotEmpty(): void {
		$subject = $this->tables();
		$this->assertSame(1, $subject->rowsCascadeWouldDelete(['register' => null], $this->schema(9)));

		$subject = $this->tables();
		$this->reader->method('countIn')->willThrowException(new Exception('table unreadable'));

		$this->assertSame(1, $subject->rowsCascadeWouldDelete(['register' => new Register()], $this->schema(9)));
	}

	public function testADropFailureIsLoggedAndTheOtherTablesAreStillDropped(): void {
		$subject = $this->tables();
		$dropped = [];
		$this->tables->method('dropTable')->willReturnCallback(
			function (string $name) use (&$dropped): void {
				if ($name === 'bad') {
					throw new Exception('DDL refused');
				}

				$dropped[] = $name;
			}
		);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('Could not drop magic table'));

		$this->assertFalse($subject->drop(['first', 'bad', 'last'], 9));
		$this->assertSame(['first', 'last'], $dropped);

		$clean = $this->tables();
		$this->assertTrue($clean->drop(['one'], 9));
		$this->assertTrue($clean->drop([], 9));
	}
}
