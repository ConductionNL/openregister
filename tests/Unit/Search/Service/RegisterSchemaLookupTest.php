<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Service\RegisterSchemaLookup;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * The register and schema reads the dashboard and search services share.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class RegisterSchemaLookupTest extends TestCase {

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()

	private function register(array $schemaIds): Register {
		$register = new Register();
		$register->setId(3);
		$register->setSchemas($schemaIds);
		return $register;
	}//end register()

	public function testAPairIsReadWithoutRbacOrTenancy(): void {
		$register = $this->register([7]);
		$schema = $this->schema(7);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->with(3, false, false)->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with(7, [], false, false)->willReturn($schema);

		$pair = (new RegisterSchemaLookup($registers, $schemas))->pair(3, 7);
		$this->assertSame($register, $pair->register);
		$this->assertSame($schema, $pair->schema);
	}//end testAPairIsReadWithoutRbacOrTenancy()

	public function testNoRegisterIdIsNoRegister(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('find');
		$this->assertNull((new RegisterSchemaLookup($registers, $this->createMock(SchemaMapperInterface::class)))->fetchRegister(null));
	}//end testNoRegisterIdIsNoRegister()

	public function testARegisterIsReadWithTheCallersAccess(): void {
		$register = $this->register([]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->with(3, false, true)->willReturn($register);
		$this->assertSame($register, (new RegisterSchemaLookup($registers, $this->createMock(SchemaMapperInterface::class)))->fetchRegister(3));
	}//end testARegisterIsReadWithTheCallersAccess()

	public function testAMissingRegisterSaysSoWithTheCause(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new DoesNotExistException('no row 3'));
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Register not found: no row 3');
		(new RegisterSchemaLookup($registers, $this->createMock(SchemaMapperInterface::class)))->fetchRegister(3);
	}//end testAMissingRegisterSaysSoWithTheCause()

	public function testNoSchemaIdIsNoSchema(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');
		$this->assertNull((new RegisterSchemaLookup($this->createMock(RegisterMapperInterface::class), $schemas))->fetchOptionalSchema(null, null));
	}//end testNoSchemaIdIsNoSchema()

	public function testASchemaOfTheRegisterOrWithoutARegisterIsReturned(): void {
		$schema = $this->schema(7);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->with(7)->willReturn($schema);
		$lookup = new RegisterSchemaLookup($this->createMock(RegisterMapperInterface::class), $schemas);

		$this->assertSame($schema, $lookup->fetchSchema(7, $this->register([5, 7])));
		$this->assertSame($schema, $lookup->fetchSchema(7, null));
		$this->assertSame($schema, $lookup->fetchOptionalSchema(7, $this->register([7])));
	}//end testASchemaOfTheRegisterOrWithoutARegisterIsReturned()

	public function testASchemaOfAnotherRegisterIsRefused(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($this->schema(7));
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Schema not found or invalid: Schema does not belong to the specified register');
		(new RegisterSchemaLookup($this->createMock(RegisterMapperInterface::class), $schemas))->fetchOptionalSchema(7, $this->register([5]));
	}//end testASchemaOfAnotherRegisterIsRefused()

	public function testAMissingSchemaSaysSoWithTheCause(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('no row 7'));
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Schema not found or invalid: no row 7');
		(new RegisterSchemaLookup($this->createMock(RegisterMapperInterface::class), $schemas))->fetchSchema(7, null);
	}//end testAMissingSchemaSaysSoWithTheCause()
	public function testAMissingRegisterOrSchemaKeepsTheMappersMissAsItsCause(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new DoesNotExistException('no row 3'));
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('no row 7'));
		$lookup = new RegisterSchemaLookup($registers, $schemas);

		foreach ([fn () => $lookup->fetchRegister(3), fn () => $lookup->fetchSchema(7, null)] as $read) {
			try {
				$read();
				$this->fail('A missing row must throw');
			} catch (Exception $e) {
				$this->assertInstanceOf(DoesNotExistException::class, $e->getPrevious());
			}
		}
	}//end testAMissingRegisterOrSchemaKeepsTheMappersMissAsItsCause()
}//end class
