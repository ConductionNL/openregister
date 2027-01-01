<?php

/**
 * A grant's share is measured in the register's objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Hardening\GrantShare;
use PHPUnit\Framework\TestCase;

/**
 * Register grants reach everything; schema grants reach their schema's objects.
 */
class GrantShareTest extends TestCase {

	/**
	 * A schema with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}//end schema()

	/**
	 * The share over two registers: one holding 40 of 100 objects in schema 7, one empty.
	 *
	 * @return GrantShare The measure.
	 */
	private function share(): GrantShare {
		$full = new Register();
		$full->setId(1);
		$empty = new Register();
		$empty->setId(2);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturn([1, 2]);
		$registers->method('find')->willReturnCallback(static fn (int|string $id): Register => ((int) $id === 1) ? $full : $empty);
		$registers->method('getSchemasOfRegister')->willReturnCallback(
			fn (Register $register): array => ($register->getId() === 1) ? [$this->schema(7), $this->schema(8)] : [$this->schema(7)]
		);

		$objects = $this->createMock(MagicTableRowReaderInterface::class);
		$objects->method('countObjectsInRegisterSchemaTable')->willReturnCallback(
			static function (array $query, Register $register, Schema $schema): int {
				if ($register->getId() === 2) {
					return 0;
				}

				return ($schema->getId() === 7) ? 40 : 60;
			}
		);

		return new GrantShare(registers: $registers, objects: $objects);
	}//end share()

	/**
	 * A schema holding 40 of the register's 100 objects reaches 40 per cent; the empty register adds nothing.
	 *
	 * @return void
	 */
	public function testASchemaGrantReachesItsShareOfTheRegister(): void {
		$this->assertEqualsWithDelta(40.0, $this->share()->ofSchema(schema: $this->schema(7)), 0.001);
	}//end testASchemaGrantReachesItsShareOfTheRegister()

	/**
	 * A register grant reaches all of a register with objects and nothing of an empty one.
	 *
	 * @return void
	 */
	public function testARegisterGrantReachesTheWholeRegister(): void {
		$full = new Register();
		$full->setId(1);
		$empty = new Register();
		$empty->setId(2);

		$this->assertSame(100.0, $this->share()->ofRegister(register: $full));
		$this->assertSame(0.0, $this->share()->ofRegister(register: $empty));
	}//end testARegisterGrantReachesTheWholeRegister()

	/**
	 * A register that can no longer be read adds nothing, and the registers that can be read still count.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterAddsNothing(): void {
		$readable = new Register();
		$readable->setId(1);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturn([9, 1]);
		$registers->method('find')->willReturnCallback(
			static function (int|string $id) use ($readable): Register {
				if ((int) $id === 9) {
					throw new \RuntimeException('gone');
				}

				return $readable;
			}
		);
		$registers->method('getSchemasOfRegister')->willReturn([$this->schema(7), $this->schema(8)]);

		$objects = $this->createMock(MagicTableRowReaderInterface::class);
		$objects->method('countObjectsInRegisterSchemaTable')->willReturnCallback(
			static fn (array $query, Register $register, Schema $schema): int => ($schema->getId() === 7) ? 25 : 75
		);

		$share = new GrantShare(registers: $registers, objects: $objects);

		$this->assertEqualsWithDelta(25.0, $share->ofSchema(schema: $this->schema(7)), 0.001);
	}//end testAnUnreadableRegisterAddsNothing()
}//end class
