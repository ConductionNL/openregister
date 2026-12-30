<?php

/**
 * Direct tests of SearchIndexStore, the table the full-text search index lives in.
 * Every other test mocks it; these read its queries off the recording query builder
 * and the connection's raw statements.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore::class)]
class SearchIndexStoreTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Raw statements the connection ran: [sql, params].
	 *
	 * @var array<int, array{0: string, 1: array<int, mixed>}>
	 */
	private array $statements = [];

	/**
	 * A connection handing out recording builders and recording raw statements.
	 *
	 * @param IQueryBuilder|null $builder A fixed builder instead of recording ones.
	 *
	 * @return IDBConnection&MockObject
	 */
	private function db(?IQueryBuilder $builder = null): IDBConnection&MockObject {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => ($builder ?? $this->recordingBuilder()));
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql, array $params = []): int {
				$this->statements[] = [$sql, $params];
				return 1;
			}
		);

		return $db;
	}

	/**
	 * The store over a connection.
	 *
	 * @param IDBConnection $db       The connection.
	 * @param string|null   $stemming The active text search configuration.
	 *
	 * @return SearchIndexStore
	 */
	private function store(IDBConnection $db, ?string $stemming = null): SearchIndexStore {
		$textSearch = $this->createMock(TextSearchConfiguration::class);
		$textSearch->method('active')->willReturn($stemming);

		return new SearchIndexStore(db: $db, textSearch: $textSearch, logger: $this->createMock(LoggerInterface::class));
	}

	/**
	 * Only PostgreSQL carries the index.
	 *
	 * @return void
	 */
	public function testSupportedOnlyOnPostgres(): void {
		$pg = $this->createMock(IDBConnection::class);
		$pg->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQLPlatform::class));
		$sqlite = $this->createMock(IDBConnection::class);
		$sqlite->method('getDatabasePlatform')->willReturn($this->createMock(SqlitePlatform::class));

		$this->assertTrue($this->store($pg)->supported());
		$this->assertFalse($this->store($sqlite)->supported());
	}

	/**
	 * Off PostgreSQL no index is created, even with a stemming configuration active.
	 *
	 * @return void
	 */
	public function testEnsureIndexesDoesNothingOffPostgres(): void {
		$db = $this->db();
		$db->method('getDatabasePlatform')->willReturn($this->createMock(SqlitePlatform::class));

		$this->store($db, stemming: 'dutch')->ensureIndexes();

		$this->assertSame([], $this->statements);
		$this->assertSame([], $this->queryLog);
	}

	/**
	 * An upsert of an indexed object updates its row by uuid and inserts nothing.
	 *
	 * @return void
	 */
	public function testUpsertUpdatesAnIndexedRow(): void {
		$this->store($this->db())->upsert(uuid: 'u-1', registerId: 4, schemaId: 9, text: 'Besluit op Bezwaar');

		$this->assertSame([], $this->statements);
		$this->assertSame('#1 update(openregister_search_index, NULL)', $this->queryLog[0]);
		$this->assertSame(
			[
				'#1 param :p1 = 4, 1',
				'#1 set(register_id, :p1)',
				'#1 param :p2 = 9, 1',
				'#1 set(schema_id, :p2)',
				'#1 param :p3 = Besluit op Bezwaar, 2',
				'#1 set(search_text, :p3)',
			],
			array_slice($this->queryLog, 1, 6)
		);
		$this->assertSame('#1 set(indexed_at, :p4)', $this->queryLog[8]);
		$this->assertSame(
			['#1 param :p5 = u-1, 2', '#1 expr.eq(object_uuid, :p5, NULL)', '#1 where(eq(object_uuid, :p5, NULL))', '#1 executeStatement()'],
			array_slice($this->queryLog, 9)
		);
	}

	/**
	 * An upsert that updated no row inserts it.
	 *
	 * @return void
	 */
	public function testUpsertInsertsWhenNoRowWasUpdated(): void {
		$builder = $this->createMock(IQueryBuilder::class);
		foreach (['update', 'set', 'where'] as $fluent) {
			$builder->method($fluent)->willReturnSelf();
		}

		$builder->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$builder->method('executeStatement')->willReturn(0);

		$this->store($this->db(builder: $builder))
			->upsert(uuid: 'u-2', registerId: 4, schemaId: 9, text: 'nieuw');

		$this->assertCount(1, $this->statements);
		[$sql, $params] = $this->statements[0];
		$this->assertStringStartsWith('INSERT INTO *PREFIX*openregister_search_index (object_uuid, register_id, schema_id, search_text, indexed_at) VALUES (?, ?, ?, ?, ?) ON CONFLICT (object_uuid) DO UPDATE SET', $sql);
		$this->assertSame(['u-2', 4, 9, 'nieuw'], array_slice($params, 0, 4));
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $params[4]);
	}

	/**
	 * Rows are inserted in batches of 200, every row with the same moment.
	 *
	 * @return void
	 */
	public function testInsertRowsBatchesByTwoHundred(): void {
		$rows = [];
		for ($i = 0; $i < 401; $i++) {
			$rows[] = ['uuid' => 'u-' . $i, 'register' => 1, 'schema' => 2, 'text' => 't' . $i];
		}

		$this->store($this->db())->insertRows(rows: $rows, now: new DateTimeImmutable('2026-12-06 12:00:00'));

		$this->assertSame([200, 200, 1], array_map(static fn (array $s): int => substr_count($s[0], '(?, ?, ?, ?, ?)'), $this->statements));
		$this->assertSame(['u-400', 1, 2, 't400', '2026-12-06 12:00:00'], $this->statements[2][1]);
		$this->assertSame(['u-0', 1, 2, 't0', '2026-12-06 12:00:00'], array_slice($this->statements[0][1], 0, 5));
		$this->assertStringEndsWith(
			' ON CONFLICT (object_uuid) DO UPDATE SET register_id = EXCLUDED.register_id, schema_id = EXCLUDED.schema_id, search_text = EXCLUDED.search_text, indexed_at = EXCLUDED.indexed_at',
			$this->statements[0][0]
		);
	}

	/**
	 * No rows, no statement.
	 *
	 * @return void
	 */
	public function testInsertingNoRowsRunsNothing(): void {
		$this->store($this->db())->insertRows(rows: []);

		$this->assertSame([], $this->statements);
	}

	/**
	 * Removing an object deletes its row by uuid; removing a table deletes the rows of that register and schema.
	 *
	 * @return void
	 */
	public function testRemoveAndRemoveTable(): void {
		$store = $this->store($this->db());
		$store->remove(uuid: 'u-1');
		$store->removeTable(registerId: 4, schemaId: 9);

		$this->assertSame(
			[
				'#1 delete(openregister_search_index, NULL)',
				'#1 param :p1 = u-1, 2',
				'#1 expr.eq(object_uuid, :p1, NULL)',
				'#1 where(eq(object_uuid, :p1, NULL))',
				'#1 executeStatement()',
				'#2 delete(openregister_search_index, NULL)',
				'#2 param :p2 = 4, 1',
				'#2 expr.eq(register_id, :p2, NULL)',
				'#2 where(eq(register_id, :p2, NULL))',
				'#2 param :p3 = 9, 1',
				'#2 expr.eq(schema_id, :p3, NULL)',
				'#2 andWhere(eq(schema_id, :p3, NULL))',
				'#2 executeStatement()',
			],
			$this->queryLog
		);
	}

	/**
	 * The count reads the rows of one register and schema and answers an int.
	 *
	 * @return void
	 */
	public function testCountTable(): void {
		$this->queuedRows = [[['n' => '42']]];

		$this->assertSame(42, $this->store($this->db())->countTable(registerId: 4, schemaId: 9));
		$this->assertSame(
			[
				'#1 func.count(*, n)',
				'#1 select(count(*, n))',
				'#1 from(openregister_search_index, NULL)',
				'#1 param :p1 = 4, 1',
				'#1 expr.eq(register_id, :p1, NULL)',
				'#1 where(eq(register_id, :p1, NULL))',
				'#1 param :p2 = 9, 1',
				'#1 expr.eq(schema_id, :p2, NULL)',
				'#1 andWhere(eq(schema_id, :p2, NULL))',
				'#1 executeQuery()',
			],
			$this->queryLog
		);
	}

	/**
	 * No schemas to narrow, no query.
	 *
	 * @return void
	 */
	public function testNoCandidateSchemasWithoutSchemas(): void {
		$db = $this->db();
		$db->expects($this->never())->method('executeQuery');

		$this->assertSame([], $this->store($db)->candidateSchemas(schemaIds: [], term: 'bezwaar'));
	}
}
