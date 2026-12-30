<?php

/**
 * The audit rows an object create, update and delete leave, read back from the table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-mutation-must-produce-an-immutable-audit-trail-entry
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
final class AuditTrailMapperObjectChangeEntryTest extends TestCase {

	/**
	 * A create writes a `create` row naming the signed-in user, the object and a server-side moment.
	 *
	 * @return void
	 */
	public function testACreateWritesACreateRowForTheSignedInUser(): void {
		$rows = $this->writeThreeChanges();

		$this->assertSame('create', $rows[0]['action']);
		$this->assertSame('behandelaar-1', $rows[0]['user']);
		$this->assertSame('melding-1', $rows[0]['object_uuid']);
		$this->assertSame(1, (int)$rows[0]['register']);
		$this->assertSame(2, (int)$rows[0]['schema']);
		$this->assertNotEmpty($rows[0]['created'], 'the moment is set by the server, not by the caller');
	}//end testACreateWritesACreateRowForTheSignedInUser()

	/**
	 * A create keeps the full new state as its changes, every field old null.
	 *
	 * @return void
	 */
	public function testACreateRowHoldsTheFullNewState(): void {
		$changed = json_decode($this->writeThreeChanges()[0]['changed'], true);

		$this->assertSame(['old' => null, 'new' => 'Overlast'], $changed['title']);
		$this->assertSame(['old' => null, 'new' => 'melding-1'], $changed['id']);
		$this->assertSame('melding-1', $changed['@self']['new']['id']);
	}//end testACreateRowHoldsTheFullNewState()

	/**
	 * An update row holds exactly the changed field, with its old and new value.
	 *
	 * @return void
	 */
	public function testAnUpdateRowHoldsOnlyTheChangedFieldWithOldAndNew(): void {
		$rows = $this->writeThreeChanges();

		$this->assertSame('update', $rows[1]['action']);
		$this->assertSame(['title' => ['old' => 'Overlast', 'new' => 'Geluidsoverlast']], json_decode($rows[1]['changed'], true));
	}//end testAnUpdateRowHoldsOnlyTheChangedFieldWithOldAndNew()

	/**
	 * A delete row keeps the values the object held before the deletion.
	 *
	 * @return void
	 */
	public function testADeleteRowKeepsTheValuesBeforeTheDeletion(): void {
		$rows = $this->writeThreeChanges();

		$this->assertSame('delete', $rows[2]['action']);
		$this->assertSame(
			['id' => ['old' => 'melding-1', 'new' => null], 'title' => ['old' => 'Geluidsoverlast', 'new' => null]],
			json_decode($rows[2]['changed'], true)
		);
	}//end testADeleteRowKeepsTheValuesBeforeTheDeletion()

	/**
	 * Every change is its own row, numbered in order, so no change overwrites another.
	 *
	 * @return void
	 */
	public function testEveryChangeIsItsOwnRowNumberedInOrder(): void {
		$rows = $this->writeThreeChanges();

		$this->assertSame([1, 2, 3], array_map(static fn (array $row): int => (int)$row['id'], $rows));
		$this->assertCount(3, array_unique(array_column($rows, 'uuid')));
	}//end testEveryChangeIsItsOwnRowNumberedInOrder()

	/**
	 * Every create, update and delete row names who acted, from where, on which object, with the diff and a moment.
	 *
	 * @spec openspec/specs/production-observability/spec.md#scenario-every-data-mutation-is-audit-logged
	 *
	 * @return void
	 */
	public function testEveryMutationRowCarriesTheActorTheOriginAndTheObject(): void {
		$rows = $this->writeThreeChanges();

		$this->assertSame(['create', 'update', 'delete'], array_column($rows, 'action'));
		foreach ($rows as $row) {
			$this->assertSame('behandelaar-1', $row['user']);
			$this->assertSame('Behandelaar 1', $row['user_name']);
			$this->assertSame('melding-1', $row['object_uuid']);
			$this->assertSame(1, (int)$row['register']);
			$this->assertSame(2, (int)$row['schema']);
			$this->assertNotEmpty(json_decode((string)$row['changed'], true), 'the row carries the diff');
			$this->assertSame('127.0.0.1', $row['ip_address']);
			$this->assertSame('req-1', $row['request']);
			$this->assertArrayHasKey('session', $row);
			$this->assertNotEmpty($row['created']);
		}
	}//end testEveryMutationRowCarriesTheActorTheOriginAndTheObject()

	/**
	 * Create, update and delete one object and read every row back.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function writeThreeChanges(): array {
		$database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		$mapper = $this->mapper(database: $database);
		$mapper->createAuditTrail(old: null, new: $this->melding(title: 'Overlast'));
		$mapper->createAuditTrail(old: $this->melding(title: 'Overlast'), new: $this->melding(title: 'Geluidsoverlast'));
		$mapper->createAuditTrail(old: $this->melding(title: 'Geluidsoverlast'), new: null);

		return $database->connection()->fetchAllAssociative('SELECT * FROM openregister_audit_trails ORDER BY id');
	}//end writeThreeChanges()

	/**
	 * A melding object.
	 *
	 * @param string $title The title.
	 *
	 * @return ObjectEntity
	 */
	private function melding(string $title): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('melding-1');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => $title]);
		return $object;
	}//end melding()

	/**
	 * A mapper over the migrated table, signed in as behandelaar-1.
	 *
	 * @param MigratedSqliteDatabase $database The database.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(MigratedSqliteDatabase $database): AuditTrailMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id): mixed {
				throw new \RuntimeException('not registered: ' . $id);
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar-1');
		$user->method('getDisplayName')->willReturn('Behandelaar 1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		return new AuditTrailMapper($database->idbConnection(), new AuditTrailMapperServices($container, new NullLogger(), $session, $request));
	}//end mapper()
}//end class
