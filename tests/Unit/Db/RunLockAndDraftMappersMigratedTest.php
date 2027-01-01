<?php

/**
 * The run object lock and configuration draft mappers against their migrated tables.
 *
 * Both mappers were only reached through mocked query builders. These tests run
 * their queries as SQL on `openregister_run_object_locks` (with
 * `openregister_flow_runs` for the active-run subquery) and
 * `openregister_config_drafts`: a lock recorded twice refreshes in place, a run
 * or one object is forgotten, orphans are found by run state and by expiry, and
 * a draft is found at its address with or without a layer reference.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ConfigurationDraft;
use OCA\OpenRegister\Db\ConfigurationDraftMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\RunObjectLock;
use OCA\OpenRegister\Db\RunObjectLockMapper;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\RunObjectLockMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\ConfigurationDraftMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\RunObjectLock::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationDraft::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class RunLockAndDraftMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			[
				'openregister_run_object_locks',
				'openregister_flow_runs',
				'openregister_config_drafts',
			]
		);
	}//end setUp()

	/**
	 * A lock held by a run on an object.
	 *
	 * @param string      $run     The run uuid.
	 * @param string      $object  The object uuid.
	 * @param string|null $expires When it expires.
	 * @param string|null $node    The node holding it.
	 *
	 * @return RunObjectLock
	 */
	private static function lock(string $run, string $object, ?string $expires=null, ?string $node=null): RunObjectLock {
		$lock = new RunObjectLock();
		$lock->setRunUuid($run);
		$lock->setObjectUuid($object);
		$lock->setLockedAt(new DateTime('2026-01-01'));
		$lock->setNodeId($node);
		if ($expires !== null) {
			$lock->setExpiresAt(new DateTime($expires));
		}

		return $lock;
	}//end lock()

	/**
	 * The object uuids of the given locks, sorted.
	 *
	 * @param RunObjectLock[] $locks The locks.
	 *
	 * @return string[]
	 */
	private static function objects(array $locks): array {
		$objects = array_map(static fn (RunObjectLock $lock): string => $lock->getRunUuid().'/'.$lock->getObjectUuid(), $locks);
		sort($objects);
		return $objects;
	}//end objects()

	/**
	 * Recording the same run and object twice keeps one row and refreshes its expiry and node.
	 *
	 * @return void
	 */
	public function testRecordInsertsThenRefreshes(): void {
		$this->database->nameTheIndexInUniqueErrors();
		$mapper = new RunObjectLockMapper(db: $this->database->idbConnection());
		$mapper->record(lock: self::lock('run-a', 'obj-1', '2026-01-02', 'node-1'));
		$mapper->record(lock: self::lock('run-a', 'obj-2'));
		$mapper->record(lock: self::lock('run-a', 'obj-1', '2026-02-03', 'node-2'));
		$mapper->record(lock: self::lock('run-b', 'obj-1'));

		$rows = $mapper->findByRun(runUuid: 'run-a');
		self::assertSame(['run-a/obj-1', 'run-a/obj-2'], self::objects($rows));
		foreach ($rows as $row) {
			if ($row->getObjectUuid() === 'obj-1') {
				self::assertSame('node-2', $row->getNodeId());
				self::assertSame('2026-02-03', $row->getExpiresAt()->format('Y-m-d'));
			}
		}

		self::assertSame([], $mapper->findByRun(runUuid: 'run-z'));
	}//end testRecordInsertsThenRefreshes()

	/**
	 * Forgetting one object or a whole run deletes only those rows and counts them.
	 *
	 * @return void
	 */
	public function testForgetAndForgetRun(): void {
		$mapper = new RunObjectLockMapper(db: $this->database->idbConnection());
		foreach ([['run-a', 'obj-1'], ['run-a', 'obj-2'], ['run-a', 'obj-3'], ['run-b', 'obj-1']] as [$run, $object]) {
			$mapper->record(lock: self::lock($run, $object));
		}

		self::assertSame(1, $mapper->forget(runUuid: 'run-a', objectUuid: 'obj-1'));
		self::assertSame(0, $mapper->forget(runUuid: 'run-a', objectUuid: 'obj-1'));
		self::assertSame(['run-a/obj-2', 'run-a/obj-3'], self::objects($mapper->findByRun(runUuid: 'run-a')));
		self::assertSame(['run-b/obj-1'], self::objects($mapper->findByRun(runUuid: 'run-b')));

		self::assertSame(2, $mapper->forgetRun(runUuid: 'run-a'));
		self::assertSame([], $mapper->findByRun(runUuid: 'run-a'));
		self::assertCount(1, $mapper->findByRun(runUuid: 'run-b'));
	}//end testForgetAndForgetRun()

	/**
	 * Orphans are locks of runs that are not active plus expired locks, each once, capped.
	 *
	 * @return void
	 */
	public function testFindOrphaned(): void {
		$this->database->insert('openregister_flow_runs', ['uuid' => 'run-live', 'status' => FlowRun::ACTIVE[0]]);
		$this->database->insert('openregister_flow_runs', ['uuid' => 'run-parked', 'status' => FlowRun::ACTIVE[3]]);
		$this->database->insert('openregister_flow_runs', ['uuid' => 'run-done', 'status' => 'completed']);

		$mapper = new RunObjectLockMapper(db: $this->database->idbConnection());
		$mapper->record(lock: self::lock('run-live', 'obj-1', '2026-03-01'));
		$mapper->record(lock: self::lock('run-live', 'obj-2', '2026-01-01'));
		$mapper->record(lock: self::lock('run-parked', 'obj-3'));
		$mapper->record(lock: self::lock('run-done', 'obj-4', '2026-01-01'));
		$mapper->record(lock: self::lock('run-gone', 'obj-5'));

		$now = new DateTime('2026-02-01');
		self::assertSame(
			['run-done/obj-4', 'run-gone/obj-5', 'run-live/obj-2'],
			self::objects($mapper->findOrphaned(now: $now))
		);
		self::assertCount(2, $mapper->findOrphaned(now: $now, limit: 2));
	}//end testFindOrphaned()

	/**
	 * A draft in the given set at the given address.
	 *
	 * @param ConfigurationDraftMapper $mapper   The mapper.
	 * @param string                   $set      The set uuid.
	 * @param string|null              $layerRef The layer reference.
	 * @param string                   $key      The config key.
	 *
	 * @return ConfigurationDraft
	 */
	private static function draft(ConfigurationDraftMapper $mapper, string $set, ?string $layerRef, string $key): ConfigurationDraft {
		return $mapper->createFromArray(data: ['setUuid' => $set, 'layer' => 'tenant', 'layerRef' => $layerRef, 'configKey' => $key]);
	}//end draft()

	/**
	 * Drafts list per set in id order; found at an address with a null or a given layer reference.
	 *
	 * @return void
	 */
	public function testDraftReads(): void {
		$mapper  = new ConfigurationDraftMapper(db: $this->database->idbConnection());
		$global  = self::draft($mapper, 'set-1', null, 'theme');
		$scoped  = self::draft($mapper, 'set-1', 'org-1', 'theme');
		$other   = self::draft($mapper, 'set-2', null, 'theme');
		$another = self::draft($mapper, 'set-1', null, 'logo');

		$ids = static fn (array $rows): array => array_map(static fn (ConfigurationDraft $row): int => $row->getId(), $rows);
		self::assertSame([$global->getId(), $scoped->getId(), $another->getId()], $ids($mapper->findBySet(setUuid: 'set-1')));
		self::assertSame([], $mapper->findBySet(setUuid: 'set-9'));

		self::assertSame($global->getId(), $mapper->findAt(setUuid: 'set-1', address: new ConfigurationAddress('tenant', null, 'theme'))->getId());
		self::assertSame($scoped->getId(), $mapper->findAt(setUuid: 'set-1', address: new ConfigurationAddress('tenant', 'org-1', 'theme'))->getId());
		self::assertSame($other->getId(), $mapper->findAt(setUuid: 'set-2', address: new ConfigurationAddress('tenant', null, 'theme'))->getId());
		self::assertNull($mapper->findAt(setUuid: 'set-1', address: new ConfigurationAddress('tenant', 'org-2', 'theme')));
		self::assertNull($mapper->findAt(setUuid: 'set-1', address: new ConfigurationAddress('user', null, 'theme')));
		self::assertNull($mapper->findAt(setUuid: 'set-1', address: new ConfigurationAddress('tenant', null, 'menu')));

		self::assertSame($scoped->getId(), $mapper->findByUuid(uuid: (string) $scoped->getUuid())->getId());
		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid(uuid: 'missing');
	}//end testDraftReads()

	/**
	 * createFromArray fills a uuid and stamps and keeps given ones; save restamps updated.
	 *
	 * @return void
	 */
	public function testDraftWrites(): void {
		$mapper = new ConfigurationDraftMapper(db: $this->database->idbConnection());
		$fresh  = self::draft($mapper, 'set-1', null, 'theme');
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $fresh->getUuid());
		self::assertNotNull($fresh->getCreated());

		$given = $mapper->createFromArray(
			data: ['setUuid' => 's', 'layer' => 'tenant', 'configKey' => 'k', 'uuid' => 'given-uuid', 'created' => new DateTime('2026-01-02')]
		);
		self::assertSame('given-uuid', $given->getUuid());
		self::assertSame('2026-01-02', $given->getCreated()->format('Y-m-d'));

		$given->setUpdated(new DateTime('2000-01-01'));
		$given->setConfigKey('changed');
		$mapper->save(draft: $given);
		$saved = $mapper->findByUuid(uuid: 'given-uuid');
		self::assertSame('changed', $saved->getConfigKey());
		self::assertGreaterThan(2000, (int) $saved->getUpdated()->format('Y'));
	}//end testDraftWrites()
}//end class
