<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MagicMapper::deleteObjects asks the delete guards before it writes.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-a-frozen-record-cannot-be-deleted
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\HookStoppedException::class)]
class MagicMapperDeleteObjectsGuardTest extends TestCase {

	/**
	 * A mapper finding every uuid but `gone`, and refusing `kept`.
	 *
	 * @return MagicMapper
	 */
	private function mapper(): MagicMapper {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);

		$mapper = $this->createPartialMock(
			MagicMapper::class,
			['findAcross', 'assertDeletable', 'deleteObjectsByUuids']
		);
		$mapper->method('findAcross')->willReturnCallback(
			static function (MagicIdentifierFind $find) use ($register, $schema): array {
				$identifier = (string) $find->identifier;
				if ($identifier === 'gone') {
					throw new DoesNotExistException('gone');
				}

				$object = new ObjectEntity();
				$object->setUuid($identifier);

				return ['object' => $object, 'register' => $register, 'schema' => $schema];
			}
		);
		$mapper->method('assertDeletable')->willReturnCallback(
			static function (ObjectEntity $entity): void {
				if ($entity->getUuid() === 'kept') {
					throw new HookStoppedException(message: 'kept');
				}
			}
		);

		return $mapper;
	}//end mapper()

	public function testARefusedRowStopsTheDeleteBeforeAnyRowIsWritten(): void {
		$mapper = $this->mapper();
		$mapper->expects($this->never())->method('deleteObjectsByUuids');

		$this->expectException(HookStoppedException::class);

		$mapper->deleteObjects(uuids: ['free', 'kept']);
	}//end testARefusedRowStopsTheDeleteBeforeAnyRowIsWritten()

	public function testAMissingRowIsStillSkipped(): void {
		$mapper = $this->mapper();
		$mapper->expects($this->once())->method('deleteObjectsByUuids')->willReturn(1);

		$results = $mapper->deleteObjects(uuids: ['gone', 'free']);

		$this->assertSame([['count' => 1, 'uuids' => ['free']]], $results);
	}//end testAMissingRowIsStillSkipped()

	/**
	 * Objects of one register but two schemas are deleted per table, each table once.
	 *
	 * @return void
	 */
	public function testObjectsAreDeletedPerRegisterAndSchema(): void {
		$register = new Register();
		$register->setId(1);
		$tasks = new Schema();
		$tasks->setId(2);
		$notes = new Schema();
		$notes->setId(3);
		$schemaOf = ['t1' => $tasks, 'n1' => $notes, 't2' => $tasks];

		$mapper = $this->createPartialMock(MagicMapper::class, ['findAcross', 'assertDeletable', 'deleteObjectsByUuids']);
		$mapper->method('findAcross')->willReturnCallback(
			static function (MagicIdentifierFind $find) use ($register, $schemaOf): array {
				$identifier = (string) $find->identifier;
				$object = new ObjectEntity();
				$object->setUuid($identifier);
				return ['object' => $object, 'register' => $register, 'schema' => $schemaOf[$identifier]];
			}
		);
		$calls = [];
		$mapper->method('deleteObjectsByUuids')->willReturnCallback(
			static function (Register $register, Schema $schema, array $uuids, bool $hardDelete) use (&$calls): int {
				$calls[] = [$schema->getId(), $uuids, $hardDelete];
				return count($uuids);
			}
		);

		$results = $mapper->deleteObjects(uuids: ['t1', 'n1', 't2'], hardDelete: true);

		$this->assertSame([[2, ['t1', 't2'], true], [3, ['n1'], true]], $calls);
		$this->assertSame([['count' => 2, 'uuids' => ['t1', 't2']], ['count' => 1, 'uuids' => ['n1']]], $results);
	}//end testObjectsAreDeletedPerRegisterAndSchema()
}//end class
