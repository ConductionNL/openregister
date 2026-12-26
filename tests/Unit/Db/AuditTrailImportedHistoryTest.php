<?php

/**
 * AuditTrailMapper::recordImportedHistory(): an imported history entry becomes an audit row that
 * names its own author and original moment, marked as brought in by the import job.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Db\AuditTrailMapper
 */
final class AuditTrailImportedHistoryTest extends TestCase {

	/**
	 * The row keeps the entry's author, changes and original moment; created is the write moment.
	 *
	 * @return void
	 */
	public function testAnImportedEntryNamesItsAuthorAndOriginalMoment(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		$mapper = $this->mapper(database: $database);
		$mapper->setRequestImportJobId(importJobId: 'job-1');

		$before = new DateTime();
		$row = $mapper->recordImportedHistory(
			object: $this->object(),
			entry: [
				'action' => 'update',
				'user' => 'bob',
				'userName' => 'Bob Builder',
				'changed' => ['status' => ['old' => 'open', 'new' => 'closed']],
				'occurredAt' => new DateTime('2024-03-04T05:06:07+00:00'),
			]
		);

		$stored = $database->connection()->fetchAssociative(
			'SELECT action, user, user_name, occurred_at, cause, import_job_id, object_uuid, created FROM openregister_audit_trails WHERE id = ?',
			[$row->getId()]
		);
		$this->assertSame(['update', 'bob', 'Bob Builder', 'import', 'job-1', 'obj-1'], [
			$stored['action'], $stored['user'], $stored['user_name'], $stored['cause'], $stored['import_job_id'], $stored['object_uuid'],
		]);
		$this->assertSame('2024-03-04 05:06:07', substr((string) $stored['occurred_at'], 0, 19));
		$this->assertGreaterThanOrEqual($before->format('Y-m-d'), substr((string) $stored['created'], 0, 10));
		$this->assertSame('2024-03-04T05:06:07+00:00', $mapper->find($row->getId())->jsonSerialize()['occurredAt']);
	}//end testAnImportedEntryNamesItsAuthorAndOriginalMoment()

	/**
	 * A tampered original moment changes the canonical form the chain seals.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/audit-trail-immutable/spec.md#requirement-an-audit-row-records-when-the-change-happened-apart-from-when-it-was-written
	 *
	 * @return void
	 */
	public function testATamperedMomentChangesTheSealedForm(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		$mapper = $this->mapper(database: $database);
		$row = $mapper->recordImportedHistory(
			object: $this->object(),
			entry: ['action' => 'create', 'user' => null, 'userName' => null, 'changed' => [], 'occurredAt' => new DateTime('2023-01-01T00:00:00+00:00')]
		);
		$hashes = new \ReflectionClass(AuditHashService::class);
		$service = $hashes->newInstanceWithoutConstructor();
		$sealed = $service->getCanonicalJson($mapper->find($row->getId()));

		$database->connection()->update('openregister_audit_trails', ['occurred_at' => '2023-01-02 00:00:00'], ['id' => $row->getId()]);

		$this->assertNotSame($sealed, $service->getCanonicalJson($mapper->find($row->getId())));
		$this->assertSame(['system', 'System'], [$row->getUser(), $row->getUserName()]);
	}//end testATamperedMomentChangesTheSealedForm()

	/**
	 * A date sort puts imported history at its original moment, before a row written earlier in this instance.
	 *
	 * @return void
	 */
	public function testADateSortPlacesImportedHistoryAtItsOriginalMoment(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		$mapper = $this->mapper(database: $database);
		$entry = ['action' => 'update', 'user' => 'bob', 'userName' => 'Bob', 'changed' => [], 'occurredAt' => new DateTime('2021-01-01T00:00:00+00:00')];

		$native = $mapper->recordImportedHistory(object: $this->object(), entry: $entry);
		$database->connection()->update('openregister_audit_trails', ['occurred_at' => null], ['id' => $native->getId()]);
		$imported = $mapper->recordImportedHistory(object: $this->object(), entry: $entry);

		$oldestFirst = array_map(
			static fn ($row): int => (int) $row->getId(),
			$mapper->findTrail(ListQuery::unbounded([], ['created' => 'ASC']))
		);

		$this->assertSame([$imported->getId(), $native->getId()], $oldestFirst);
	}//end testADateSortPlacesImportedHistoryAtItsOriginalMoment()

	/**
	 * Rolling back an import tombstones only that job's imported history, proven in the ledger.
	 *
	 * @return void
	 */
	public function testARollbackTombstonesOnlyTheJobsImportedHistory(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		// The tombstone stamps purged_at with NOW(), which SQLite does not have.
		$native = $database->connection()->getNativeConnection();
		$now = static fn (): string => gmdate('Y-m-d H:i:s');
		if (method_exists($native, 'createFunction') === true) {
			$native->createFunction('NOW', $now, 0);
		} else {
			$native->sqliteCreateFunction('NOW', $now, 0);
		}
		$writer = $this->mapper(database: $database);
		$entry = [
			'action' => 'update',
			'user' => 'bob',
			'userName' => 'Bob',
			'changed' => ['a' => 1],
			'occurredAt' => new DateTime('2022-05-06T07:08:09+00:00'),
		];

		$writer->setRequestImportJobId(importJobId: 'job-1');
		$first = $writer->recordImportedHistory(object: $this->object(), entry: $entry);
		$second = $writer->recordImportedHistory(object: $this->object(), entry: $entry);
		$ownRow = $writer->recordImportedHistory(object: $this->object(), entry: $entry);
		$database->connection()->update('openregister_audit_trails', ['occurred_at' => null], ['id' => $ownRow->getId()]);
		$writer->setRequestImportJobId(importJobId: 'job-2');
		$other = $writer->recordImportedHistory(object: $this->object(), entry: $entry);

		$ledger = $this->createMock(AuditTombstoneLedgerInterface::class);
		$ledger->expects($this->once())->method('record')
			->with(
				$this->callback(static fn (array $hashes): bool => array_keys($hashes) === [$first->getId(), $second->getId()]),
				AuditTombstoneLedgerInterface::REASON_IMPORT_ROLLBACK
			)
			->willReturn(2);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($ledger);

		$this->assertSame(2, $this->mapper(database: $database, container: $container)->tombstoneImportedHistory(importJobId: 'job-1'));

		$purged = $database->connection()->fetchFirstColumn('SELECT id FROM openregister_audit_trails WHERE purged_at IS NOT NULL ORDER BY id');
		$this->assertSame([$first->getId(), $second->getId()], array_map('intval', $purged));
		$this->assertNotContains($ownRow->getId(), array_map('intval', $purged));
		$this->assertNotContains($other->getId(), array_map('intval', $purged));
	}//end testARollbackTombstonesOnlyTheJobsImportedHistory()

	/**
	 * A rollback of an import that brought no history never touches the ledger.
	 *
	 * @return void
	 */
	public function testARollbackWithoutImportedHistoryLeavesTheLedgerAlone(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertSame(0, $this->mapper(database: $database, container: $container)->tombstoneImportedHistory(importJobId: 'job-9'));
	}//end testARollbackWithoutImportedHistoryLeavesTheLedgerAlone()

	/**
	 * An object to record the history of.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('obj-1');
		$object->setRegister('3');
		$object->setSchema('4');

		return $object;
	}//end object()

	/**
	 * A mapper over the migrated database, with no signed-in user and no services in the container.
	 *
	 * @param MigratedSqliteDatabase  $database  The database.
	 * @param ContainerInterface|null $container The container, or null for one with no services.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(MigratedSqliteDatabase $database, ?ContainerInterface $container=null): AuditTrailMapper {
		if ($container === null) {
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willThrowException(new \RuntimeException('not registered'));
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		return new AuditTrailMapper($database->idbConnection(), new AuditTrailMapperServices($container, new NullLogger(), $session, $request));
	}//end mapper()
}//end class
