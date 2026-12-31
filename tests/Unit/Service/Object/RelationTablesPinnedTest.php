<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of RelationTables' pinned-table side: an unpinned lookup
 * loads nothing, a pinned one loads register and schema with RBAC and
 * tenancy off, a failure is kept on the result and logged at debug for
 * uses and at warning for used-by, and object groups per register/schema.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\RelationLookup;
use OCA\OpenRegister\Service\Object\RelationTables;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\RelationTables::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RelationLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class RelationTablesPinnedTest extends TestCase {

	private function catalog(bool $schemaExists = true): SchemaCatalogInterface {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(function (string|int $id, bool $rbac = true, bool $tenancy = true): Register {
			$this->assertSame([3, false, false], [$id, $rbac, $tenancy]);
			$register = new Register();
			$register->setId(3);
			return $register;
		});
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(function (string|int $id, ?array $extend = [], bool $rbac = true, bool $tenancy = true) use (
			$schemaExists
		): Schema {
			$this->assertSame([9, false, false], [$id, $rbac, $tenancy]);
			if ($schemaExists === false) {
				throw new DoesNotExistException('schema 9 is gone');
			}

			$schema = new Schema();
			$schema->setId(9);
			return $schema;
		});
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		return $catalog;
	}//end catalog()

	public function testAnUnpinnedLookupLoadsNothing(): void {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->expects($this->never())->method('registers');
		$tables = new RelationTables($catalog, $this->createMock(LoggerInterface::class));

		foreach ([new RelationLookup('o-1'), (new RelationLookup('o-1'))->pinnedTo(3, null), (new RelationLookup('o-1'))->pinnedTo(null, 9)] as $lookup) {
			$pinned = $tables->pinnedForUses($lookup);
			$this->assertSame([null, null, null], [$pinned->register, $pinned->schema, $pinned->failure]);
		}
	}//end testAnUnpinnedLookupLoadsNothing()

	public function testAPinnedLookupLoadsRegisterAndSchema(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method($this->anything());
		$tables = new RelationTables($this->catalog(), $logger);

		foreach (['pinnedForUses', 'pinnedForUsedBy'] as $method) {
			$pinned = $tables->$method((new RelationLookup('o-1'))->pinnedTo(3, 9));
			$this->assertSame(3, $pinned->register?->getId());
			$this->assertSame(9, $pinned->schema?->getId());
			$this->assertNull($pinned->failure);
		}
	}//end testAPinnedLookupLoadsRegisterAndSchema()

	public function testAFailureIsKeptAndLoggedAtDebugForUses(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$logger->expects($this->once())->method('debug')->with(
			'[RelationHandler::getUses] Could not load register/schema for magic table lookup',
			$this->callback(
				static fn (array $context): bool => [$context['registerId'], $context['schemaId'], $context['error']] === [3, 9, 'schema 9 is gone']
			)
		);

		$pinned = (new RelationTables($this->catalog(false), $logger))->pinnedForUses((new RelationLookup('o-1'))->pinnedTo(3, 9));
		$this->assertInstanceOf(DoesNotExistException::class, $pinned->failure);
		$this->assertSame(3, $pinned->register?->getId());
		$this->assertNull($pinned->schema);
	}//end testAFailureIsKeptAndLoggedAtDebugForUses()

	public function testAFailureIsLoggedAtWarningForUsedBy(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('debug');
		$logger->expects($this->once())->method('warning')->with(
			'[RelationHandler] Failed to load register/schema for getUsedBy magic table support',
			$this->callback(static fn (array $context): bool => $context['error'] === 'schema 9 is gone')
		);

		$pinned = (new RelationTables($this->catalog(false), $logger))->pinnedForUsedBy((new RelationLookup('o-1'))->pinnedTo(3, 9));
		$this->assertInstanceOf(DoesNotExistException::class, $pinned->failure);
	}//end testAFailureIsLoggedAtWarningForUsedBy()

	public function testObjectsGroupPerRegisterAndSchema(): void {
		$object = static function (mixed $register, mixed $schema, string $uuid): ObjectEntity {
			$entity = new ObjectEntity();
			$entity->setRegister($register);
			$entity->setSchema($schema);
			$entity->setUuid($uuid);
			return $entity;
		};

		$groups = (new RelationTables($this->createMock(SchemaCatalogInterface::class), $this->createMock(LoggerInterface::class)))->groups([
			$object('3', '9', 'a'),
			$object('3', '10', 'b'),
			$object('3', '9', 'c'),
			$object(null, '9', 'd'),
			$object('3', 'zaak', 'e'),
		]);

		$this->assertSame(
			[
				['registerId' => 3, 'schemaId' => 9, 'uuids' => ['a', 'c']],
				['registerId' => 3, 'schemaId' => 10, 'uuids' => ['b']],
			],
			$groups
		);
	}//end testObjectsGroupPerRegisterAndSchema()
}//end class
