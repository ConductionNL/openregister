<?php

/**
 * Six flow, run and sequence mappers against their migrated tables.
 *
 * AutomationRecordMapper, FlowDefinitionMapper, FlowStateMapper,
 * FlowStreamMapper, SchemaRunEntryMapper and SequenceMapper were only reached
 * through mocked query builders or the services above them. These tests run
 * their queries as SQL on the tables the migrations create: automation records
 * filtered by kind, key prefix, schema, object and time window, paged newest
 * first and pruned before a cutoff; flow definitions stored once per hash;
 * a flow's state put, overwritten on the unique flow id and deleted; a run's
 * streams in ordinal order, one stream by id and its sequence handed out;
 * schema run entries per run, filtered by outcome and paged, created from an
 * array and deleted per run; a sequence found, incremented and raised per
 * scope.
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
use DateTimeZone;
use OCA\OpenRegister\Db\AutomationRecord;
use OCA\OpenRegister\Db\AutomationRecordFilter;
use OCA\OpenRegister\Db\AutomationRecordPage;
use OCA\OpenRegister\Db\AutomationRecordScope;
use OCA\OpenRegister\Db\AutomationRecordWindow;
use OCA\OpenRegister\Db\AutomationRecordMapper;
use OCA\OpenRegister\Db\FlowDefinition;
use OCA\OpenRegister\Db\FlowDefinitionMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapper;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Db\SchemaRunEntry;
use OCA\OpenRegister\Db\SchemaRunEntryMapper;
use OCA\OpenRegister\Db\Sequence;
use OCA\OpenRegister\Db\SequenceMapper;
use OCA\OpenRegister\Service\SequenceScope;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\AutomationRecordMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowDefinitionMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowStateMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowStreamMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaRunEntryMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\SequenceMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AutomationRecord::class)]
#[UsesClass(\OCA\OpenRegister\Db\AutomationRecordFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\AutomationRecordPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\AutomationRecordScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\AutomationRecordWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowState::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowStream::class)]
#[UsesClass(\OCA\OpenRegister\Db\OutcomeFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaRunEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\Sequence::class)]
#[UsesClass(\OCA\OpenRegister\Service\SequenceScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\RunScopedRowsTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class AutomationFlowRunSequenceMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			[
				'openregister_automation_records',
				'openregister_flow_defs',
				'openregister_flow_state',
				'openregister_flow_streams',
				'openregister_schema_run_entries',
				'openregister_sequences',
			]
		);
	}//end setUp()

	/**
	 * Store one automation record.
	 *
	 * @param AutomationRecordMapper $mapper The mapper.
	 * @param string                 $kind   The record kind.
	 * @param string                 $key    The automation key.
	 * @param string                 $schema The schema id.
	 * @param string                 $object The object uuid.
	 * @param string                 $at     The UTC time it was recorded.
	 *
	 * @return void
	 */
	private static function record(AutomationRecordMapper $mapper, string $kind, string $key, string $schema, string $object, string $at): void {
		$row = new AutomationRecord();
		$row->setKind($kind);
		$row->setAutomationKey($key);
		$row->setName($key);
		$row->setSchemaId($schema);
		$row->setObjectUuid($object);
		$row->setOutcome('sent');
		$row->setRecordedAt(new DateTime($at, new DateTimeZone('UTC')));
		$mapper->insert($row);
	}//end record()

	/**
	 * Records filter on each field and on the window, page newest first, and are pruned before a cutoff.
	 *
	 * @return void
	 */
	public function testAutomationRecordsFilteredPagedAndPruned(): void {
		$mapper = new AutomationRecordMapper(db: $this->database->idbConnection());
		$note   = AutomationRecord::KIND_NOTIFICATION;
		$life   = AutomationRecord::KIND_LIFECYCLE_ACTION;
		self::record($mapper, $note, 'mail_a', 's1', 'o1', '2026-01-01 10:00:00');
		self::record($mapper, $note, 'mail_b', 's1', 'o2', '2026-01-02 10:00:00');
		self::record($mapper, $life, 'close', 's2', 'o1', '2026-01-03 10:00:00');
		self::record($mapper, $note, 'mailXc', 's2', 'o1', '2026-01-04 10:00:00');

		$keys = static fn (array $rows): array => array_map(static fn (AutomationRecord $row): string => $row->getAutomationKey(), $rows);

		self::assertSame(['mailXc', 'close', 'mail_b', 'mail_a'], $keys($mapper->findFiltered(filter: new AutomationRecordFilter())));
		self::assertSame(['mailXc', 'mail_b', 'mail_a'], $keys($mapper->findFiltered(filter: new AutomationRecordFilter(scope: new AutomationRecordScope(kind: $note)))));
		self::assertSame(['mail_b', 'mail_a'], $keys($mapper->findFiltered(filter: new AutomationRecordFilter(scope: new AutomationRecordScope(keyPrefix: 'mail_')))));
		self::assertSame(['mailXc', 'close'], $keys($mapper->findFiltered(filter: new AutomationRecordFilter(scope: new AutomationRecordScope(schema: 's2')))));
		self::assertSame(['mailXc', 'close', 'mail_a'], $keys($mapper->findFiltered(filter: new AutomationRecordFilter(scope: new AutomationRecordScope(object: 'o1')))));
		self::assertSame(
			['close', 'mail_b'],
			$keys($mapper->findFiltered(filter: new AutomationRecordFilter(window: new AutomationRecordWindow(since: new DateTime('2026-01-02 10:00:00', new DateTimeZone('UTC')), until: new DateTime('2026-01-03 10:00:00', new DateTimeZone('UTC'))))))
		);
		self::assertSame(
			['mail_b'],
			$keys($mapper->findFiltered(filter: new AutomationRecordFilter(window: new AutomationRecordWindow(since: new DateTime('2026-01-02 11:00:00', new DateTimeZone('Europe/Amsterdam')), until: new DateTime('2026-01-02 11:00:00', new DateTimeZone('Europe/Amsterdam'))))))
		);
		self::assertSame(['close', 'mail_b'], $keys($mapper->findFiltered(filter: new AutomationRecordFilter(page: new AutomationRecordPage(limit: 2, offset: 1)))));

		self::assertSame(2, $mapper->deleteOlderThan(cutoff: new DateTime('2026-01-03 10:00:00', new DateTimeZone('UTC'))));
		self::assertSame(['mailXc', 'close'], $keys($mapper->findFiltered(filter: new AutomationRecordFilter())));
	}//end testAutomationRecordsFilteredPagedAndPruned()

	/**
	 * A definition is stored once per hash, stamped; a blank hash finds nothing.
	 *
	 * @return void
	 */
	public function testFlowDefinitionsStoredOncePerHash(): void {
		$mapper = new FlowDefinitionMapper(db: $this->database->idbConnection());
		$define = static function (string $hash, string $body): FlowDefinition {
			$row = new FlowDefinition();
			$row->setHash($hash);
			$row->setFlowUuid('flow-1');
			$row->setDefinition($body);
			return $row;
		};

		$first = $mapper->store(definition: $define('h1', '{"v":1}'));
		self::assertNotNull($first->getId());
		self::assertNotNull($first->getCreated());
		$again = $mapper->store(definition: $define('h1', '{"v":"other"}'));
		self::assertSame((int) $first->getId(), (int) $again->getId());
		self::assertSame('{"v":1}', $again->getDefinition());
		$mapper->store(definition: $define('h2', '{"v":2}'));

		self::assertSame('{"v":2}', $mapper->findByHash(hash: 'h2')->getDefinition());
		self::assertNull($mapper->findByHash(hash: 'h3'));
		self::assertNull($mapper->findByHash(hash: '  '));

		// A blank hash is never looked up, even when such a row exists.
		$mapper->store(definition: $define('  ', '{"v":"blank"}'));
		self::assertNull($mapper->findByHash(hash: '  '));
		self::assertSame(3, (int) $this->database->connection()->fetchOne('SELECT COUNT(*) FROM openregister_flow_defs'));
	}//end testFlowDefinitionsStoredOncePerHash()

	/**
	 * Put inserts a flow's state; a second put loses the insert on the unique flow id and overwrites; delete removes it.
	 *
	 * @return void
	 */
	public function testFlowStatePutOverwrittenAndDeleted(): void {
		$this->database->nameTheIndexInUniqueErrors();
		$mapper = new FlowStateMapper(db: $this->database->idbConnection());

		$mapper->put(flowId: 'flow-1', state: ['count' => 1]);
		$mapper->put(flowId: 'flow-2', state: ['count' => 9]);
		self::assertSame(['count' => 1], $mapper->findByFlow(flowId: 'flow-1')->getState());

		$overwritten = $mapper->put(flowId: 'flow-1', state: ['count' => 2]);
		self::assertSame(['count' => 2], $overwritten->getState());
		self::assertSame(['count' => 2], $mapper->findByFlow(flowId: 'flow-1')->getState());
		self::assertSame(2, (int) $this->database->connection()->fetchOne('SELECT COUNT(*) FROM openregister_flow_state'));

		// A blank flow id is never looked up, even when such a row exists.
		$mapper->put(flowId: '', state: ['blank' => true]);
		self::assertNull($mapper->findByFlow(flowId: ''));
		self::assertSame(3, (int) $this->database->connection()->fetchOne('SELECT COUNT(*) FROM openregister_flow_state'));
		self::assertNull($mapper->findByFlow(flowId: 'flow-9'));

		$mapper->deleteByFlow(flowId: 'flow-1');
		$mapper->deleteByFlow(flowId: 'flow-9');
		self::assertNull($mapper->findByFlow(flowId: 'flow-1'));
		self::assertSame(['count' => 9], $mapper->findByFlow(flowId: 'flow-2')->getState());
	}//end testFlowStatePutOverwrittenAndDeleted()

	/**
	 * A run's streams list by ordinal path; one stream is found by id; its sequence is handed out one by one.
	 *
	 * @return void
	 */
	public function testFlowStreamsOrderedFoundAndSequenced(): void {
		$mapper = new FlowStreamMapper(db: $this->database->idbConnection());
		$stream = static function (string $run, string $id, string $path) use ($mapper): void {
			$row = new FlowStream();
			$row->setRunUuid($run);
			$row->setStreamId($id);
			$row->setOrdinalPath($path);
			$row->setStatus('active');
			$row->setNextSequence(1);
			$mapper->insert($row);
		};
		$stream('run-1', 'b', '0.2');
		$stream('run-1', 'a', '0.1');
		$stream('run-1', 'c', '0.1.1');
		$stream('run-2', 'a', '0');

		$ids = array_map(static fn (FlowStream $row): string => $row->getStreamId(), $mapper->findByRun(runUuid: 'run-1'));
		self::assertSame(['a', 'c', 'b'], $ids);
		self::assertSame('0.2', $mapper->findByRunAndStream(runUuid: 'run-1', streamId: 'b')->getOrdinalPath());
		self::assertNull($mapper->findByRunAndStream(runUuid: 'run-2', streamId: 'b'));

		self::assertSame(1, $mapper->allocateNextSequence(runUuid: 'run-1', streamId: 'a'));
		self::assertSame(2, $mapper->allocateNextSequence(runUuid: 'run-1', streamId: 'a'));
		self::assertSame(1, $mapper->allocateNextSequence(runUuid: 'run-2', streamId: 'a'));
		self::assertSame(0, $mapper->allocateNextSequence(runUuid: 'run-1', streamId: 'z'));
		self::assertSame(3, $mapper->findByRunAndStream(runUuid: 'run-1', streamId: 'a')->getNextSequence());
		self::assertSame(1, $mapper->findByRunAndStream(runUuid: 'run-1', streamId: 'b')->getNextSequence());
	}//end testFlowStreamsOrderedFoundAndSequenced()

	/**
	 * Entries are created from arrays, listed per run by id, filtered by outcome and paged, and deleted per run.
	 *
	 * @return void
	 */
	public function testSchemaRunEntriesListedFilteredAndDeleted(): void {
		$mapper = new SchemaRunEntryMapper(db: $this->database->idbConnection());
		foreach ([[1, 'o1', 'migrated'], [1, 'o2', 'failed'], [1, 'o3', 'migrated'], [2, 'o4', 'migrated']] as [$run, $object, $outcome]) {
			$created = $mapper->createFromArray(data: ['runId' => $run, 'objectUuid' => $object, 'outcome' => $outcome, 'preData' => ['name' => $object]]);
			self::assertNotNull($created->getId());
		}

		$objects = static fn (array $rows): array => array_map(static fn (SchemaRunEntry $row): string => (string) $row->getObjectUuid(), $rows);
		self::assertSame(['o1', 'o2', 'o3'], $objects($mapper->findByRun(runId: 1)));
		self::assertSame(['name' => 'o2'], $mapper->findByRun(runId: 1)[1]->getPreData());
		self::assertSame(['o1', 'o3'], $objects($mapper->findByRun(runId: 1, filter: new OutcomeFilter(outcome: 'migrated'))));
		self::assertSame(['o3'], $objects($mapper->findByRun(runId: 1, filter: new OutcomeFilter(outcome: 'migrated', page: new QueryPage(limit: 1, offset: 1)))));
		self::assertSame(['o2', 'o3'], $objects($mapper->findByRun(runId: 1, filter: new OutcomeFilter(page: new QueryPage(limit: null, offset: 1)))));

		self::assertSame(3, $mapper->deleteByRun(runId: 1));
		self::assertSame([], $mapper->findByRun(runId: 1));
		self::assertSame(['o4'], $objects($mapper->findByRun(runId: 2)));
	}//end testSchemaRunEntriesListedFilteredAndDeleted()

	/**
	 * A sequence is found per register, schema and scope key; increments and raises touch only that scope.
	 *
	 * @return void
	 */
	public function testSequencesFoundIncrementedAndRaisedPerScope(): void {
		$mapper = new SequenceMapper(db: $this->database->idbConnection());
		foreach ([[1, 2, ''], [1, 2, '2026'], [1, 3, ''], [4, 2, '']] as [$register, $schema, $scope]) {
			$row = new Sequence();
			$row->setRegisterId($register);
			$row->setSchemaId($schema);
			$row->setScopeKey($scope);
			$row->setNextValue(5);
			$mapper->insert($row);
		}

		$value = static fn (int $register, int $schema, string $scope): ?int => $mapper->findForScope(scope: new SequenceScope($register, $schema, $scope))?->getNextValue();

		self::assertSame(5, $value(1, 2, ''));
		self::assertNull($value(1, 2, '2027'));

		self::assertSame(1, $mapper->incrementScope(scope: new SequenceScope(1, 2, '2026')));
		self::assertSame(0, $mapper->incrementScope(scope: new SequenceScope(9, 2, '')));
		self::assertSame(6, $value(1, 2, '2026'));
		self::assertSame(5, $value(1, 2, ''));

		self::assertSame(1, $mapper->raiseTo(scope: new SequenceScope(1, 3, ''), minNextValue: 20));
		self::assertSame(0, $mapper->raiseTo(scope: new SequenceScope(1, 3, ''), minNextValue: 20));
		self::assertSame(0, $mapper->raiseTo(scope: new SequenceScope(1, 3, ''), minNextValue: 10));
		self::assertSame(20, $value(1, 3, ''));
		self::assertSame(5, $value(4, 2, ''));
		self::assertSame(5, $value(1, 2, ''));
	}//end testSequencesFoundIncrementedAndRaisedPerScope()
}//end class
