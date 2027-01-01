<?php

/**
 * SearchIndexSyncJobTest: the search index catches up with the object tables, in resumable chunks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\SearchIndexSyncJob;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexObjectTables;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The index state kept in memory instead of app config.
 */
final class InMemorySearchIndexState extends SearchIndexState {

	/**
	 * Whether the index is switched on.
	 *
	 * @var boolean
	 */
	public bool $on = true;

	/**
	 * Synced tables: key to the moment the sync started.
	 *
	 * @var array<string, int>
	 */
	public array $synced = [];

	/**
	 * The resume cursor.
	 *
	 * @var array{table: string, lastId: int, startedAt: int}|null
	 */
	public ?array $cursorValue = null;

	/**
	 * Every cursor written, in order.
	 *
	 * @var array<int, array<string, mixed>|null>
	 */
	public array $cursorWrites = [];

	/**
	 * The schemas last written as covered.
	 *
	 * @var array<int, int>
	 */
	public array $covered = [];

	/**
	 * The schemas marked as cut.
	 *
	 * @var array<int, int>
	 */
	public array $cut = [];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Unused app config.
	 */
	public function __construct(IAppConfig $appConfig) {
		parent::__construct(appConfig: $appConfig);
	}//end __construct()

	/**
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->on;
	}//end enabled()

	/**
	 * @return array<string, int>
	 */
	public function syncedTables(): array {
		return $this->synced;
	}//end syncedTables()

	/**
	 * @param array<string, int> $synced The synced tables.
	 *
	 * @return void
	 */
	public function setSyncedTables(array $synced): void {
		$this->synced = $synced;
	}//end setSyncedTables()

	/**
	 * @return array{table: string, lastId: int, startedAt: int}|null
	 */
	public function cursor(): ?array {
		return $this->cursorValue;
	}//end cursor()

	/**
	 * @param array<string, mixed>|null $cursor The cursor.
	 *
	 * @return void
	 */
	public function setCursor(?array $cursor): void {
		$this->cursorValue    = $cursor;
		$this->cursorWrites[] = $cursor;
	}//end setCursor()

	/**
	 * @param array<int, int> $schemaIds The covered schemas.
	 *
	 * @return void
	 */
	public function setCoveredSchemas(array $schemaIds): void {
		$this->covered = $schemaIds;
	}//end setCoveredSchemas()

	/**
	 * @param int $schemaId The schema.
	 *
	 * @return void
	 */
	public function markCut(int $schemaId): void {
		$this->cut[] = $schemaId;
	}//end markCut()
}//end class

#[CoversClass(\OCA\OpenRegister\BackgroundJob\SearchIndexSyncJob::class)]
#[CoversClass(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexObjectTables::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexText::class)]
class SearchIndexSyncJobTest extends TestCase {

	/**
	 * The object tables the database lists.
	 *
	 * @var array<int, string>
	 */
	private array $tables = [];

	/**
	 * Rows per table name.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Row counts per table name for the in-sync check; defaults to the number of rows.
	 *
	 * @var array<string, int>
	 */
	private array $counts = [];

	/**
	 * Whether the stale-row probe finds a row.
	 *
	 * @var boolean
	 */
	private bool $stale = false;

	/**
	 * Whether the stale-row probe fails.
	 *
	 * @var boolean
	 */
	private bool $probeFails = false;

	/**
	 * Tables whose row read fails.
	 *
	 * @var array<int, string>
	 */
	private array $unreadable = [];

	/**
	 * The `_id` cursors the row reads were asked for, per table.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $reads = [];

	/**
	 * The store mock.
	 *
	 * @var SearchIndexStore&MockObject
	 */
	private SearchIndexStore&MockObject $store;

	/**
	 * The in-memory state.
	 *
	 * @var InMemorySearchIndexState
	 */
	private InMemorySearchIndexState $state;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store  = $this->createMock(SearchIndexStore::class);
		$this->state  = new InMemorySearchIndexState(appConfig: $this->createMock(IAppConfig::class));
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A result answering the given rows, column or single value.
	 *
	 * @param mixed $all The fetchAll answer.
	 * @param mixed $one The fetchOne answer.
	 *
	 * @return IResult
	 */
	private function answer(mixed $all=[], mixed $one=false): IResult {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($all);
		$result->method('fetchOne')->willReturn($one);

		return $result;
	}//end answer()

	/**
	 * The job over a database that answers from this test's tables and rows.
	 *
	 * @return SearchIndexSyncJob
	 */
	private function job(): SearchIndexSyncJob {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params=[]): IResult {
				if (str_contains($sql, 'information_schema.tables') === true) {
					$this->assertSame(['oc_openregister_table_%'], $params);
					return $this->answer(all: $this->tables);
				}

				preg_match('/FROM "([^"]+)"/', $sql, $match);
				$table = $match[1];
				if (str_starts_with($sql, 'SELECT COUNT(*)') === true) {
					return $this->answer(one: (string)($this->counts[$table] ?? count($this->rows[$table] ?? [])));
				}

				if (str_contains($sql, 'LEFT JOIN') === true) {
					if ($this->probeFails === true) {
						throw new RuntimeException('function to_timestamp does not exist');
					}

					$found = false;
					if ($this->stale === true) {
						$found = 1;
					}

					return $this->answer(one: $found);
				}

				if (in_array($table, $this->unreadable, true) === true) {
					throw new RuntimeException('relation does not exist');
				}

				$this->reads[] = [$table, $params[0]];
				$after = array_values(array_filter($this->rows[$table] ?? [], static fn (array $row): bool => $row['_id'] > (int)$params[0]));

				return $this->answer(all: array_slice($after, 0, SearchIndexSyncJob::CHUNK));
			}
		);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('oc_');

		return new SearchIndexSyncJob(
			time: $this->createMock(ITimeFactory::class),
			sources: new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncSources(
				objectTables: new SearchIndexObjectTables(db: $db, config: $config, logger: $this->logger),
				index: new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncIndex(store: $this->store, state: $this->state)
			)
		);
	}//end job()

	/**
	 * A disabled index or an unsupported database does nothing.
	 *
	 * @return void
	 */
	public function testRunDoesNothingWhenDisabledOrUnsupported(): void {
		$this->state->on = false;
		$this->store->method('supported')->willReturn(true);
		$this->store->expects($this->never())->method('ensureIndexes');
		$run = new ReflectionMethod(SearchIndexSyncJob::class, 'run');
		$run->invoke($this->job(), null);

		$this->setUp();
		$this->store->method('supported')->willReturn(false);
		$this->store->expects($this->never())->method('ensureIndexes');
		$run->invoke($this->job(), null);
	}//end testRunDoesNothingWhenDisabledOrUnsupported()

	/**
	 * An enabled run ensures the indexes and syncs.
	 *
	 * @return void
	 */
	public function testRunEnsuresIndexesAndSyncs(): void {
		$this->tables = ['oc_openregister_table_1_2'];
		$this->rows   = ['oc_openregister_table_1_2' => [['_id' => 1, '_uuid' => 'u1', '_name' => 'Een']]];
		$this->store->method('supported')->willReturn(true);
		$this->store->expects($this->once())->method('ensureIndexes');
		$this->store->expects($this->once())->method('insertRows');

		(new ReflectionMethod(SearchIndexSyncJob::class, 'run'))->invoke($this->job(), null);

		$this->assertArrayHasKey('1_2', $this->state->synced);
	}//end testRunEnsuresIndexesAndSyncs()

	/**
	 * Every unsynced table is emptied and rebuilt; rows without a uuid are skipped and system columns are no values.
	 *
	 * @return void
	 */
	public function testUnsyncedTablesAreRebuilt(): void {
		$this->tables = ['oc_openregister_table_1_10', 'oc_openregister_table_1_2', 'oc_other_table', 'oc_openregister_table_x_2'];
		$this->rows   = [
			'oc_openregister_table_1_2' => [
				['_id' => 1, '_uuid' => 'u1', '_name' => 'Zaak', '_description' => null, '_summary' => ' kort ', '_created' => 'skip', 'plaats' => 'Gouda'],
				['_id' => 2, '_uuid' => '', 'plaats' => 'skip'],
			],
			'oc_openregister_table_1_10' => [['_id' => 4, '_uuid' => 'u4', 'tags' => ['a', 'b']]],
		];
		$removed  = [];
		$inserted = [];
		$this->store->method('removeTable')->willReturnCallback(static function (int $registerId, int $schemaId) use (&$removed): void {
			$removed[] = [$registerId, $schemaId];
		});
		$this->store->method('insertRows')->willReturnCallback(static function (array $rows) use (&$inserted): void {
			array_push($inserted, ...$rows);
		});

		$complete = $this->job()->sync(deadline: time() + 60);

		$this->assertTrue($complete);
		$this->assertSame([[1, 2], [1, 10]], $removed, 'tables run in natural order');
		$this->assertSame(
			[
				['uuid' => 'u1', 'register' => 1, 'schema' => 2, 'text' => "Zaak\nkort\nGouda"],
				['uuid' => 'u4', 'register' => 1, 'schema' => 10, 'text' => '["a","b"]'],
			],
			$inserted
		);
		$this->assertSame(['1_2', '1_10'], array_keys($this->state->synced));
		$this->assertSame([2, 10], $this->state->covered);
		$this->assertNull($this->state->cursorValue);
		$this->assertSame([], $this->state->cut);
	}//end testUnsyncedTablesAreRebuilt()

	/**
	 * A synced table whose count matches and that has no stale row is left alone.
	 *
	 * @return void
	 */
	public function testInSyncTableIsSkipped(): void {
		$this->tables          = ['oc_openregister_table_1_2'];
		$this->rows            = ['oc_openregister_table_1_2' => [['_id' => 1, '_uuid' => 'u1']]];
		$this->state->synced   = ['1_2' => 1000, '9_9' => 5];
		$this->store->method('countTable')->willReturn(1);
		$this->store->expects($this->never())->method('removeTable');
		$this->store->expects($this->never())->method('insertRows');

		$this->assertTrue($this->job()->sync(deadline: time() + 60));
		$this->assertSame(['1_2' => 1000], $this->state->synced, 'a vanished table is forgotten');
		$this->assertSame([2], $this->state->covered);
	}//end testInSyncTableIsSkipped()

	/**
	 * A count that differs, or a row written after the sync without an index row, rebuilds the table.
	 *
	 * @return void
	 */
	public function testCountMismatchOrStaleRowRebuilds(): void {
		$this->tables        = ['oc_openregister_table_1_2'];
		$this->rows          = ['oc_openregister_table_1_2' => [['_id' => 1, '_uuid' => 'u1']]];
		$this->state->synced = ['1_2' => 1000];
		$this->store->method('countTable')->willReturn(0);
		$this->store->expects($this->once())->method('removeTable')->with(1, 2);
		$this->job()->sync(deadline: time() + 60);

		$this->setUp();
		$this->stale         = true;
		$this->state->synced = ['1_2' => 1000];
		$this->store->method('countTable')->willReturn(1);
		$this->store->expects($this->once())->method('removeTable')->with(1, 2);
		$this->job()->sync(deadline: time() + 60);
	}//end testCountMismatchOrStaleRowRebuilds()

	/**
	 * A passed deadline stops before touching an unsynced table.
	 *
	 * @return void
	 */
	public function testPassedDeadlineStopsBeforeWork(): void {
		$this->tables = ['oc_openregister_table_1_2'];
		$this->store->expects($this->never())->method('removeTable');

		$this->assertFalse($this->job()->sync(deadline: time() - 1));
		$this->assertSame([], $this->state->synced);
		$this->assertSame([], $this->state->covered);
	}//end testPassedDeadlineStopsBeforeWork()

	/**
	 * A table that cannot be read is logged and leaves its cursor for the next run.
	 *
	 * @return void
	 */
	public function testUnreadableTableKeepsItsCursor(): void {
		$this->tables     = ['oc_openregister_table_1_2'];
		$this->unreadable = ['oc_openregister_table_1_2'];
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('Could not read'));

		$this->assertFalse($this->job()->sync(deadline: time() + 60));
		$this->assertSame('1_2', $this->state->cursorValue['table']);
		$this->assertSame(0, $this->state->cursorValue['lastId']);
		$this->assertSame([], $this->state->synced);
	}//end testUnreadableTableKeepsItsCursor()

	/**
	 * A cursor on a table resumes after its last id without emptying the table; a cursor on a vanished table is dropped.
	 *
	 * @return void
	 */
	public function testCursorResumesOrIsDroppedWhenTheTableIsGone(): void {
		$this->tables             = ['oc_openregister_table_1_2'];
		$this->rows               = ['oc_openregister_table_1_2' => [['_id' => 5, '_uuid' => 'u5'], ['_id' => 6, '_uuid' => 'u6']]];
		$this->state->cursorValue = ['table' => '1_2', 'lastId' => 5, 'startedAt' => 777];
		$this->store->expects($this->never())->method('removeTable');

		$this->assertTrue($this->job()->sync(deadline: time() + 60));
		$this->assertSame([['oc_openregister_table_1_2', '5']], $this->reads);
		$this->assertSame(['1_2' => 777], $this->state->synced);

		$this->setUp();
		$this->reads              = [];
		$this->state->cursorValue = ['table' => '3_4', 'lastId' => 99, 'startedAt' => 1];
		$this->store->expects($this->once())->method('removeTable')->with(1, 2);
		$this->job()->sync(deadline: time() + 60);
		$this->assertSame([['oc_openregister_table_1_2', '0']], $this->reads);
	}//end testCursorResumesOrIsDroppedWhenTheTableIsGone()

	/**
	 * A full chunk reads on from the last id, and the cursor follows each chunk.
	 *
	 * @return void
	 */
	public function testFullChunksAreReadOn(): void {
		$rows = [];
		for ($id = 1; $id <= SearchIndexSyncJob::CHUNK + 3; $id++) {
			$rows[] = ['_id' => $id, '_uuid' => 'u'.$id];
		}

		$this->tables = ['oc_openregister_table_1_2'];
		$this->rows   = ['oc_openregister_table_1_2' => $rows];
		$this->store->expects($this->exactly(2))->method('insertRows');

		$this->assertTrue($this->job()->sync(deadline: time() + 60));
		$this->assertSame(
			[['oc_openregister_table_1_2', '0'], ['oc_openregister_table_1_2', (string)SearchIndexSyncJob::CHUNK]],
			$this->reads
		);
		$lastIds = array_column(array_filter($this->state->cursorWrites), 'lastId');
		$this->assertSame([0, SearchIndexSyncJob::CHUNK, SearchIndexSyncJob::CHUNK + 3], $lastIds);
	}//end testFullChunksAreReadOn()

	/**
	 * A schema stored in two registers is covered only once both its tables are synced.
	 *
	 * @return void
	 */
	public function testSchemaIsCoveredOnlyWhenEveryTableIsSynced(): void {
		$this->tables     = ['oc_openregister_table_1_2', 'oc_openregister_table_3_2'];
		$this->rows       = ['oc_openregister_table_1_2' => [['_id' => 1, '_uuid' => 'u1']]];
		$this->unreadable = ['oc_openregister_table_3_2'];

		$this->assertFalse($this->job()->sync(deadline: time() + 60));
		$this->assertSame(['1_2'], array_keys($this->state->synced));
		$this->assertSame([], $this->state->covered);
	}//end testSchemaIsCoveredOnlyWhenEveryTableIsSynced()

	/**
	 * A row whose text fills the index cap marks its schema as cut.
	 *
	 * @return void
	 */
	public function testCutTextMarksTheSchema(): void {
		$this->tables = ['oc_openregister_table_1_2'];
		$this->rows   = ['oc_openregister_table_1_2' => [['_id' => 1, '_uuid' => 'u1', 'tekst' => str_repeat('x', 70000)]]];

		$this->job()->sync(deadline: time() + 60);

		$this->assertSame([2], $this->state->cut);
	}//end testCutTextMarksTheSchema()
	/**
	 * A stale-row probe that fails counts as out of sync: the table is rebuilt, not trusted.
	 *
	 * @return void
	 */
	public function testAFailingStaleProbeRebuildsTheTable(): void {
		$this->tables        = ['oc_openregister_table_1_2'];
		$this->rows          = ['oc_openregister_table_1_2' => [['_id' => 1, '_uuid' => 'u1']]];
		$this->state->synced = ['1_2' => 1000];
		$this->probeFails    = true;
		$this->store->method('countTable')->willReturn(1);
		$this->store->expects($this->once())->method('removeTable')->with(1, 2);
		$this->store->expects($this->once())->method('insertRows');

		$this->assertTrue($this->job()->sync(deadline: time() + 60));
		$this->assertSame([['oc_openregister_table_1_2', '0']], $this->reads);
	}//end testAFailingStaleProbeRebuildsTheTable()

	/**
	 * An empty table is done after one read: nothing is inserted and it is recorded as synced.
	 *
	 * @return void
	 */
	public function testAnEmptyTableIsSyncedAfterOneRead(): void {
		$this->tables = ['oc_openregister_table_1_2'];
		$this->store->expects($this->never())->method('insertRows');

		$this->assertTrue($this->job()->sync(deadline: time() + 60));
		$this->assertSame([['oc_openregister_table_1_2', '0']], $this->reads);
		$this->assertSame(['1_2'], array_keys($this->state->synced));
		$this->assertNull($this->state->cursorValue);
	}//end testAnEmptyTableIsSyncedAfterOneRead()

	/**
	 * A deadline that passes after a full chunk stops before the next read and keeps the cursor there.
	 *
	 * @return void
	 */
	public function testADeadlinePassingBetweenChunksKeepsTheCursor(): void {
		$rows = [];
		for ($id = 1; $id <= SearchIndexSyncJob::CHUNK + 3; $id++) {
			$rows[] = ['_id' => $id, '_uuid' => 'u'.$id];
		}

		$this->tables = ['oc_openregister_table_1_2'];
		$this->rows   = ['oc_openregister_table_1_2' => $rows];
		$deadline     = time() + 1;
		// The first chunk takes until the deadline.
		$this->store->expects($this->once())->method('insertRows')->willReturnCallback(static function () use ($deadline): void {
			while (time() < $deadline) {
				usleep(20000);
			}
		});

		$this->assertFalse($this->job()->sync(deadline: $deadline));
		$this->assertSame([['oc_openregister_table_1_2', '0']], $this->reads);
		$this->assertSame(SearchIndexSyncJob::CHUNK, $this->state->cursorValue['lastId']);
		$this->assertSame([], $this->state->synced);
	}//end testADeadlinePassingBetweenChunksKeepsTheCursor()

}//end class
