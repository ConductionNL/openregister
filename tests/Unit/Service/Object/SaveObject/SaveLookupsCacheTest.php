<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of SaveLookups' caches: schemas and registers are looked up
 * once per id (an int and its string share the entry), remembered entities
 * are never looked up, schemaWithId remembers a passed schema, and clear()
 * forgets everything.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\SaveLookups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SaveLookupsCacheTest extends TestCase {

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()

	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}//end register()

	public function testSchemasAreLookedUpOncePerId(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->exactly(2))->method('find')->willReturnCallback(fn (string|int $id): Schema => $this->schema((int)$id));
		$lookups = new SaveLookups($schemas, $this->createMock(RegisterMapperInterface::class));

		$first = $lookups->schema(5);
		$this->assertSame($first, $lookups->schema('5'));
		$this->assertSame(6, $lookups->schema(6)->getId());
		$this->assertSame($first, $lookups->schema(5));
	}//end testSchemasAreLookedUpOncePerId()

	public function testRegistersAreLookedUpOncePerId(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->with(3)->willReturnCallback(fn (string|int $id): Register => $this->register((int)$id));
		$lookups = new SaveLookups($this->createMock(SchemaMapperInterface::class), $registers);

		$this->assertSame($lookups->register(3), $lookups->register('3'));
	}//end testRegistersAreLookedUpOncePerId()

	public function testRememberedEntitiesAreNeverLookedUp(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('find');
		$lookups = new SaveLookups($schemas, $registers);

		$schema = $this->schema(5);
		$register = $this->register(3);
		$lookups->rememberSchema($schema);
		$lookups->rememberRegister($register);
		$this->assertSame($schema, $lookups->schema('5'));
		$this->assertSame($register, $lookups->register(3));

		$other = $this->schema(8);
		$this->assertSame([$other, 8], $lookups->schemaWithId($other));
		$this->assertSame($other, $lookups->schema(8));
	}//end testRememberedEntitiesAreNeverLookedUp()

	public function testClearForgetsEverything(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->willReturnCallback(fn (string|int $id): Schema => $this->schema((int)$id));
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->willReturnCallback(fn (string|int $id): Register => $this->register((int)$id));
		$lookups = new SaveLookups($schemas, $registers);

		$lookups->rememberSchema($this->schema(5));
		$lookups->rememberRegister($this->register(3));
		$lookups->clear();
		$lookups->schema(5);
		$lookups->register(3);
	}//end testClearForgetsEverything()
}//end class
