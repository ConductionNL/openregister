<?php

/**
 * ObjectActionElevationEntries turns an action's `elevate` entries into register and schema ids.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationEntries;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(ObjectActionElevationEntries::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ObjectActionElevationEntriesTest extends TestCase {

	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	private ObjectActionElevationEntries $entries;

	protected function setUp(): void {
		parent::setUp();
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->entries = new ObjectActionElevationEntries(registers: $this->registers, schemas: $this->schemas);
	}

	public function testNoEntriesResolveToNothing(): void {
		$this->assertSame([], $this->entries->resolve(entries: []));
	}

	public function testAnEntryResolvesToTheIdsOfItsRegisterAndSchemaAndKeepsItsVerbs(): void {
		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(4);
		$this->registers->method('find')->with('zaken')->willReturn($register);
		$this->schemas->method('find')->with('persoon')->willReturn($schema);

		$resolved = $this->entries->resolve(entries: [['register' => 'zaken', 'schema' => 'persoon', 'verbs' => ['read', 'update']]]);

		$this->assertSame([['register' => '7', 'schema' => '4', 'verbs' => ['read', 'update']]], $resolved);
	}

	public function testAnEntryWhoseRegisterIsGoneIsDropped(): void {
		$this->registers->method('find')->willThrowException(new DoesNotExistException('no register'));

		$resolved = $this->entries->resolve(entries: [['register' => 'gone', 'schema' => 'persoon', 'verbs' => ['read']]]);

		$this->assertSame([], $resolved);
	}

	public function testOneUnknownEntryDoesNotDropTheOthers(): void {
		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(4);
		$this->registers->method('find')->willReturn($register);
		$this->schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($schema) {
				if ($id === 'missing') {
					throw new DoesNotExistException('no schema');
				}

				return $schema;
			}
		);

		$resolved = $this->entries->resolve(
			entries: [
				['register' => 'zaken', 'schema' => 'missing', 'verbs' => ['read']],
				['register' => 'zaken', 'schema' => 'persoon', 'verbs' => ['delete']],
			]
		);

		$this->assertSame([['register' => '7', 'schema' => '4', 'verbs' => ['delete']]], $resolved);
	}
}
