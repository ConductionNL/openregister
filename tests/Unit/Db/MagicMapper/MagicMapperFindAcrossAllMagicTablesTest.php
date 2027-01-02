<?php

/**
 * Regression tests for MagicMapper::findAcrossAllMagicTables().
 *
 * The method used to issue ONE `SELECT *` query PER magic table. On a live
 * instance with ~1,000 live magic tables a single bare-identifier lookup
 * (e.g. an app resolving a file by UUID with no register/schema context) cost
 * ~1,010 SQL queries and saturated the database.
 *
 * It is now a two-phase scan:
 *   1. LOCATE — one narrow `UNION ALL` per chunk of tables, selecting ONLY the
 *      table name and `_id`, capped with `LIMIT 1`.
 *   2. FETCH  — a single `SELECT *` from the one table that matched.
 *
 * These tests pin both the behaviour (which must be identical to the old
 * per-table scan) and the query shape (which is the whole point of the fix):
 * the union must never select full rows, must stay chunked, must keep the
 * orphan-table filter, must bind `_id` as an integer so a UUID never reaches
 * the bigint column, and must never interpolate the identifier into SQL.
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper\ReadPosture;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\ObjectIndexProbe;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;

class MagicMapperFindAcrossAllMagicTablesTest extends TestCase {

	private IDBConnection&MockObject $db;

	private RegisterMapper&MockObject $registerMapper;

	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * Magic tables that exist in information_schema (prefixed names).
	 *
	 * @var string[]
	 */
	private array $existingTables = [];

	/**
	 * Register ids that still have a live row.
	 *
	 * @var int[]
	 */
	private array $liveRegisterIds = [];

	/**
	 * Schema ids that still have a live row.
	 *
	 * @var int[]
	 */
	private array $liveSchemaIds = [];

	/**
	 * Fixture rows per UNPREFIXED magic table name.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $tableRows = [];

	/**
	 * Extra rows the catalogue (information_schema) answers besides the magic tables.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $extraCatalogueRows = [];

	/**
	 * Whether the phase-2 full-row fetch fails (the database refuses it).
	 */
	private bool $fullRowFetchFails = false;

	/**
	 * Tables whose full-row fetch fails, as if they could not be read.
	 *
	 * @var string[]
	 */
	private array $unreadableTables = [];

	/**
	 * Every SQL string passed to IDBConnection::prepare().
	 *
	 * @var string[]
	 */
	private array $preparedSql = [];

	/**
	 * Values bound on the union statements, as [position => [value, type]].
	 *
	 * @var array<int, array<int, array{0: mixed, 1: int}>>
	 */
	private array $boundValues = [];

	/**
	 * Number of QueryBuilder-backed queries executed against a magic table.
	 */
	private int $magicTableSelects = 0;

	/**
	 * Whether the phase-2 full-row fetch fails.
	 */
	private bool $failFullRowFetch = false;

	private bool $unionFails = false;

	protected function setUp(): void {
		parent::setUp();

		$this->db = $this->createMock(IDBConnection::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);

		$this->existingTables = [];
		$this->liveRegisterIds = [];
		$this->liveSchemaIds = [];
		$this->tableRows = [];
		$this->extraCatalogueRows = [];
		$this->fullRowFetchFails = false;
		$this->unreadableTables = [];
		$this->preparedSql = [];
		$this->boundValues = [];
		$this->magicTableSelects = 0;
		$this->unionFails = false;

		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$this->db->method('prepare')->willReturnCallback(
			fn (string $sql): IPreparedStatement => $this->makeStatement($sql)
		);
		$this->db->method('getQueryBuilder')->willReturnCallback(
			fn (): IQueryBuilder => $this->makeQueryBuilder()
		);
	}//end setUp()

	/*
	 * ---------------------------------------------------------------- fixtures
	 */

	/**
	 * Register a live magic table (its register and schema rows both exist).
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId The schema id.
	 * @param array $rows Rows held by the table.
	 *
	 * @return string The unprefixed table name.
	 */
	private function givenLiveTable(int $registerId, int $schemaId, array $rows = []): string {
		$tableName = 'openregister_table_' . $registerId . '_' . $schemaId;

		$this->existingTables[] = 'oc_' . $tableName;
		$this->liveRegisterIds[] = $registerId;
		$this->liveSchemaIds[] = $schemaId;
		$this->tableRows[$tableName] = $rows;

		return $tableName;
	}//end givenLiveTable()

	/**
	 * Register an ORPHANED magic table: the table file still exists, but its
	 * register (and/or schema) row was deleted. It must never be queried.
	 *
	 * @param int $registerId The dead register id.
	 * @param int $schemaId The dead schema id.
	 * @param array $rows Rows the stale table still holds.
	 *
	 * @return string The unprefixed table name.
	 */
	private function givenOrphanedTable(int $registerId, int $schemaId, array $rows = []): string {
		$tableName = 'openregister_table_' . $registerId . '_' . $schemaId;

		$this->existingTables[] = 'oc_' . $tableName;
		$this->tableRows[$tableName] = $rows;

		return $tableName;
	}//end givenOrphanedTable()

	/**
	 * Build a magic-table row with the shared metadata columns.
	 *
	 * @param int $id The `_id` bigint primary key.
	 * @param string $uuid The `_uuid` value.
	 * @param string $slug The `_slug` value.
	 * @param string $uri The `_uri` value.
	 * @param string|null $deleted The `_deleted` payload (null = not deleted).
	 *
	 * @return array<string, mixed>
	 */
	private function row(int $id, string $uuid, string $slug, string $uri, ?string $deleted = null): array {
		return [
			'_id' => $id,
			'_uuid' => $uuid,
			'_slug' => $slug,
			'_uri' => $uri,
			'_deleted' => $deleted,
			'name' => 'row-' . $id,
		];
	}//end row()

	/*
	 * ------------------------------------------------------------- fake driver
	 */

	/**
	 * Build a prepared-statement double for the raw-SQL paths.
	 *
	 * Two SQL shapes reach prepare(): the information_schema table listing and
	 * the chunked UNION ALL locate query. The union is answered by evaluating
	 * the fixture against the tables actually named in the SQL, so a table the
	 * production code fails to include simply cannot be matched.
	 *
	 * @param string $sql The SQL being prepared.
	 *
	 * @return IPreparedStatement&MockObject
	 */
	private function makeStatement(string $sql): IPreparedStatement {
		$this->preparedSql[] = $sql;

		$statementIndex = (count($this->preparedSql) - 1);
		$this->boundValues[$statementIndex] = [];

		$statement = $this->createMock(IPreparedStatement::class);

		$statement->method('bindValue')->willReturnCallback(
			function ($param, $value, $type = null) use ($statementIndex): bool {
				$this->boundValues[$statementIndex][(int)$param] = [$value, (int)$type];
				return true;
			}
		);

		$statement->method('execute')->willReturnCallback(
			function ($params = null) use ($sql, $statementIndex): IResult {
				if (str_contains($sql, 'information_schema') === true) {
					return $this->makeResult(
						rows: [...array_map(fn (string $t): array => ['table_name' => $t], $this->existingTables), ...$this->extraCatalogueRows]
					);
				}

				if ($this->unionFails === true) {
					throw new \RuntimeException('a table in the chunk lacks the metadata columns');
				}

				return $this->makeResult(rows: $this->evaluateUnion(sql: $sql, statementIndex: $statementIndex));
			}
		);

		return $statement;
	}//end makeStatement()

	/**
	 * Evaluate the chunked UNION ALL locate query against the fixture.
	 *
	 * Mirrors what the database would do: for every table whose name literal is
	 * present in the SQL, look for a row matching the bound identifier, honour
	 * the `_deleted IS NULL` predicate IF the SQL actually carries it, and stop
	 * at the first hit (the query is `LIMIT 1`).
	 *
	 * @param string $sql The union SQL.
	 * @param int $statementIndex Index into the recorded bound values.
	 *
	 * @return array<int, array<string, mixed>> At most one (src_table, hit_id) row.
	 */
	private function evaluateUnion(string $sql, int $statementIndex): array {
		// The bound parameters repeat per branch: (_id, _uuid, _slug, _uri), after
		// the rank's uuid when the query ranks a _uuid match first.
		$bound  = $this->boundValues[$statementIndex];
		$ranked = str_contains($sql, 'hit_rank');
		if ($ranked === true) {
			$bound = array_combine(range(1, 4), array_slice(array_values($bound), 1, 4));
		}

		$idParam = ($bound[1][0] ?? null);
		$identifier = ($bound[2][0] ?? null);
		$slugParam = ($bound[3][0] ?? null);
		$uriParam = ($bound[4][0] ?? null);
		// The uuid-only pass binds one value per branch: the uuid.
		if (str_contains($sql, '"_id" = ?') === false) {
			$identifier = $idParam;
			$idParam = null;
			$slugParam = null;
			$uriParam = null;
		}

		// Only filter deleted rows when the generated SQL says so.
		$excludeDeleted = str_contains($sql, 'IS NULL');
		$hits           = [];

		foreach ($this->tableRows as $tableName => $rows) {
			// The table can only be searched if the code actually emitted it.
			if (str_contains($sql, "'" . $tableName . "'") === false) {
				continue;
			}

			foreach ($rows as $row) {
				// SQL `= NULL` is never true, so a null parameter matches no row.
				$matches = ($row['_id'] === $idParam
					|| $row['_uuid'] === $identifier
					|| ($slugParam !== null && $row['_slug'] === $slugParam)
					|| ($uriParam !== null && $row['_uri'] === $uriParam));

				if ($matches === false) {
					continue;
				}

				if ($excludeDeleted === true && $row['_deleted'] !== null) {
					continue;
				}

				$hit = [
					'src_table' => $tableName,
					'hit_id' => $row['_id'],
				];
				if ($ranked === false) {
					// LIMIT 1.
					return [$hit];
				}

				$hit['hit_rank'] = (int)($row['_uuid'] !== $identifier);
				$hits[]          = $hit;
			}
		}//end foreach

		if ($ranked === true && empty($hits) === false) {
			// ORDER BY hit_rank LIMIT 1; the sort keeps table order within a rank.
			usort($hits, static fn (array $a, array $b): int => $a['hit_rank'] <=> $b['hit_rank']);
			return [$hits[0]];
		}

		return [];
	}//end evaluateUnion()

	/**
	 * Build a QueryBuilder double covering the three QB-backed paths:
	 * the two `getExistingIds()` lookups and the phase-2 `SELECT *` fetch.
	 *
	 * @return IQueryBuilder&MockObject
	 */
	private function makeQueryBuilder(): IQueryBuilder {
		$state = [
			'table' => null,
			'id' => null,
			'select' => null,
			'params' => [],
			'matches' => [],
		];

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			function ($column, $placeholder) use (&$state): string {
				if (is_string($placeholder) === true && array_key_exists($placeholder, $state['params']) === true) {
					$state['matches'][] = [$column, $state['params'][$placeholder]];
				}

				return 'eq';
			}
		);
		$expr->method('isNull')->willReturn('isNull');
		$expr->method('orX')->willReturn($this->createMock(ICompositeExpression::class));

		$queryBuilder = $this->createMock(IQueryBuilder::class);
		$queryBuilder->method('expr')->willReturn($expr);
		$queryBuilder->method('where')->willReturnSelf();
		$queryBuilder->method('andWhere')->willReturnSelf();
		$queryBuilder->method('setMaxResults')->willReturnSelf();

		$queryBuilder->method('select')->willReturnCallback(
			function (...$cols) use (&$state, $queryBuilder): IQueryBuilder {
				$state['select'] = $cols;
				return $queryBuilder;
			}
		);

		$queryBuilder->method('from')->willReturnCallback(
			function (string $table) use (&$state, $queryBuilder): IQueryBuilder {
				$state['table'] = $table;
				return $queryBuilder;
			}
		);

		// The phase-2 fetch binds the located `_id`; capture it so the fake can
		// return the right row.
		$queryBuilder->method('createNamedParameter')->willReturnCallback(
			function ($value, $type = null) use (&$state): string {
				if (is_int($value) === true) {
					$state['id'] = $value;
				}

				$placeholder = ':param' . count($state['params']);
				$state['params'][$placeholder] = $value;

				return $placeholder;
			}
		);

		$queryBuilder->method('executeQuery')->willReturnCallback(
			function () use (&$state): IResult {
				if ($state['table'] === 'openregister_registers') {
					return $this->makeResult(rows: [], columns: $this->liveRegisterIds);
				}

				if ($state['table'] === 'openregister_schemas') {
					return $this->makeResult(rows: [], columns: $this->liveSchemaIds);
				}

				$rows = ($this->tableRows[$state['table']] ?? []);

				// The cross-org IDOR fix (openregister#2137) added a second,
				// narrow query against the matched magic table — the
				// access-control verification re-run via
				// MagicSearchHandler::applyAccessControlToQuery(), which
				// selects only the `_id` column (never `*`). Only a `SELECT
				// *` is the phase-2 full-row fetch these tests are pinning;
				// the searchHandler is stubbed to a pass-through allow below
				// (see makeMapper()), so the verification query always finds
				// the same row here — it must NOT double-count as a second
				// full-row select.
				$selectedFullRow = in_array('*', ($state['select'] ?? []), true);
				if ($selectedFullRow === true && in_array($state['table'], $this->unreadableTables, true) === true) {
					throw new \RuntimeException('table unreadable');
				}

				if ($selectedFullRow === true && $this->fullRowFetchFails === true) {
					throw new \RuntimeException('connection lost');
				}

				if ($selectedFullRow === true) {
					$this->magicTableSelects++;
					if ($this->failFullRowFetch === true) {
						throw new \RuntimeException('row fetch failed');
					}
				}

				// The per-table identifier probe (the fallback of a chunk whose union
				// failed) compares `_uuid`, and also `_id`, `_slug` and `_uri` unless it
				// looks at the uuid only.
				if ($selectedFullRow === false && in_array('_uuid', array_column($state['matches'], 0), true) === true) {
					foreach ($rows as $row) {
						foreach ($state['matches'] as [$column, $value]) {
							if (($row[$column] ?? null) === $value) {
								return $this->makeResult(rows: [['_id' => $row['_id']]]);
							}
						}
					}

					return $this->makeResult(rows: []);
				}

				foreach ($rows as $row) {
					if ($row['_id'] === $state['id']) {
						return $this->makeResult(rows: [$selectedFullRow === true ? $row : ['_id' => $row['_id']]]);
					}
				}

				return $this->makeResult(rows: []);
			}
		);

		return $queryBuilder;
	}//end makeQueryBuilder()

	/**
	 * Build an IResult double.
	 *
	 * @param array $rows Associative rows for fetch()/fetchAll().
	 * @param array $columns Scalar column values for fetchAll(FETCH_COLUMN).
	 *
	 * @return IResult&MockObject
	 */
	private function makeResult(array $rows, array $columns = []): IResult {
		$cursor = 0;

		$result = $this->createMock(IResult::class);
		$result->method('closeCursor')->willReturn(true);
		$result->method('fetch')->willReturnCallback(
			function () use ($rows, &$cursor) {
				if (isset($rows[$cursor]) === false) {
					return false;
				}

				$row = $rows[$cursor];
				$cursor++;
				return $row;
			}
		);
		$result->method('fetchAll')->willReturnCallback(
			function ($mode = null) use ($rows, $columns): array {
				if (empty($columns) === false) {
					return $columns;
				}

				return $rows;
			}
		);

		return $result;
	}//end makeResult()

	/*
	 * ----------------------------------------------------------- subject setup
	 */

	/**
	 * Build the MagicMapper under test with the row-conversion seam stubbed.
	 *
	 * `convertRowToObjectEntity()` delegates to the MagicStatisticsHandler; that
	 * collaborator is unchanged by this fix, so it is replaced with a double that
	 * echoes the row back as an ObjectEntity. Everything else — table discovery,
	 * orphan filtering, chunking, the union, the fetch — is the real code.
	 *
	 * @return MagicMapper
	 */
	private function makeMapper(?\OCP\ICacheFactory $cacheFactory = null, ?LoggerInterface $logger = null): MagicMapper {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			fn (string $key, $default = null) => ($key === 'dbtableprefix' ? 'oc_' : $default)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($cacheFactory) {
				return match ($id) {
					DateTimeNormalizerInterface::class => $this->createMock(DateTimeNormalizer::class),
					\OCA\OpenRegister\Service\ConditionMatcher::class => $this->createMock(
						\OCA\OpenRegister\Service\ConditionMatcher::class
					),
					\OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface::class => $this->createMock(
						\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class
					),
					\OCP\ICacheFactory::class => $cacheFactory,
					default => null,
				};
			}
		);

		$mapper = new MagicMapper(
			$this->db,
			new MagicMapperLookups(
				$this->schemaMapper,
				$this->registerMapper,
				$container
			),
			new MagicMapperIdentity(
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class),
				$this->createMock(IUserManager::class)
			),
			new MagicMapperRuntime(
				$config,
				$this->createMock(IAppConfig::class),
				$this->createMock(IEventDispatcher::class),
				($logger ?? $this->createMock(LoggerInterface::class))
			)
		);

		$statisticsHandler = $this->createMock(MagicStatisticsHandler::class);
		$statisticsHandler->method('toObjectEntity')->willReturnCallback(
			function (array $row): ObjectEntity {
				$object = new ObjectEntity();
				$object->setId($row['_id']);
				$object->setUuid($row['_uuid']);
				return $object;
			}
		);
		MagicMapperFields::set('statisticsHandler', $mapper, $statisticsHandler);

		// The cross-org IDOR fix (openregister#2137) re-verifies every hit
		// through MagicSearchHandler::applyAccessControlToQuery(). These
		// tests are about scan/locate mechanics (chunking, quoting, id
		// binding), not access control, so stub it as a pass-through allow —
		// the access-control semantics themselves are pinned separately in
		// MagicMapperFindAcrossAllMagicTablesAccessControlTest.
		$searchHandler = $this->createMock(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class);
		$searchHandler->method('applyAccessControlToQuery')->willReturnCallback(
			static function (TableFilterRun $run, ReadPosture $posture): void {
				$qb    = $run->qb;
				$table = $run->table;
				$schema = $table->schema;
				$_rbac = $posture->rbac;
				$_multitenancy = $posture->multitenancy;
				// No-op: the fake DB driver already answers the verification
				// query with the same row it located, so "no filtering
				// applied" reproduces the pre-fix pass-through behaviour
				// these tests expect.
			}
		);
		MagicMapperFields::set('searchHandler', $mapper, $searchHandler);

		// Register/schema hydration on the hit path.
		$this->registerMapper->method('find')->willReturnCallback(
			function (int $id): Register {
				$register = new Register();
				$register->setId($id);
				return $register;
			}
		);
		$this->schemaMapper->method('find')->willReturnCallback(
			function (int $id): Schema {
				$schema = new Schema();
				$schema->setId($id);
				return $schema;
			}
		);

		return $mapper;
	}//end makeMapper()

	/**
	 * Return only the UNION ALL locate queries that were prepared.
	 *
	 * @return string[]
	 */
	private function unionQueries(): array {
		return array_values(
			array_filter(
				$this->preparedSql,
				fn (string $sql): bool => str_contains($sql, 'UNION ALL') === true
					|| str_contains($sql, 'src_table') === true
			)
		);
	}//end unionQueries()

	/*
	 * ------------------------------------------------------------------- tests
	 */

	/**
	 * An in-memory distributed cache factory.
	 *
	 * @return \OCP\ICacheFactory
	 */
	private function memoryCacheFactory(): \OCP\ICacheFactory {
		$store = [];
		$cache = $this->createMock(\OCP\ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$store) {
			return $store[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(static function (string $key, $value, int $ttl = 0) use (&$store): bool {
			$store[$key] = $value;
			return true;
		});
		$factory = $this->createMock(\OCP\ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);
		return $factory;
	}//end memoryCacheFactory()

	/**
	 * A uuid found once is looked up again in the table that held it only.
	 *
	 * @return void
	 */
	public function testASecondLookupOfAUuidReadsOnlyTheTableItWasFoundIn(): void {
		$uuid = '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d01';
		for ($schemaId = 2; $schemaId <= 6; $schemaId++) {
			$this->givenLiveTable(registerId: 1, schemaId: $schemaId, rows: []);
		}

		$this->givenLiveTable(registerId: 3, schemaId: 4, rows: [$this->row(id: 7, uuid: $uuid, slug: 's', uri: 'u')]);
		$mapper = $this->makeMapper(cacheFactory: $this->memoryCacheFactory());

		$mapper->findAcross(find: new MagicIdentifierFind(identifier: $uuid));
		$this->preparedSql = [];
		$second = $mapper->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame($uuid, $second['object']->getUuid());
		$this->assertSame(3, $second['register']->getId());
		$locates = $this->unionQueries();
		$this->assertCount(1, $locates);
		$this->assertStringContainsString('openregister_table_3_4', $locates[0]);
		$this->assertStringNotContainsString('openregister_table_1_2', $locates[0]);
	}//end testASecondLookupOfAUuidReadsOnlyTheTableItWasFoundIn()

	/**
	 * A remembered table that no longer holds the uuid falls back to the full scan.
	 *
	 * @return void
	 */
	public function testAStaleRememberedTableFallsBackToTheFullScan(): void {
		$uuid = '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d02';
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: []);
		$this->givenLiveTable(registerId: 3, schemaId: 4, rows: [$this->row(id: 7, uuid: $uuid, slug: 's', uri: 'u')]);
		$factory = $this->memoryCacheFactory();
		$factory->createDistributed('openregister_magic_location')->set('loc:' . $uuid, 'openregister_table_1_2', 3600);

		$found = $this->makeMapper(cacheFactory: $factory)->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame($uuid, $found['object']->getUuid());
		$this->assertSame(4, $found['schema']->getId());
		$this->assertSame('openregister_table_3_4', $factory->createDistributed('openregister_magic_location')->get('loc:' . $uuid));
	}//end testAStaleRememberedTableFallsBackToTheFullScan()

	/**
	 * An object is found by its UUID, and the context comes back with it.
	 *
	 * @return void
	 */
	public function testFindsObjectByUuid(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: []);
		$this->givenLiveTable(
			registerId: 3,
			schemaId: 4,
			rows: [$this->row(id: 42, uuid: 'uuid-abc', slug: 'my-slug', uri: 'https://example.org/42')]
		);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'uuid-abc'));

		$this->assertInstanceOf(ObjectEntity::class, $result['object']);
		$this->assertSame('uuid-abc', $result['object']->getUuid());
		$this->assertInstanceOf(Register::class, $result['register']);
		$this->assertInstanceOf(Schema::class, $result['schema']);
		$this->assertSame(3, $result['register']->getId());
		$this->assertSame(4, $result['schema']->getId());

		// Exactly one full-row SELECT — against the ONE table that matched.
		$this->assertSame(1, $this->magicTableSelects);
	}//end testFindsObjectByUuid()

	/**
	 * A row whose slug equals another row's uuid never answers for that uuid,
	 * even when it sits in an earlier chunk.
	 *
	 * @return void
	 */
	public function testAUuidIsAnsweredByItsOwnRowBeforeASlugThatCopiesIt(): void {
		$uuid = '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d0e';
		$this->givenLiveTable(registerId: 1, schemaId: 1, rows: [$this->row(id: 1, uuid: '11111111-1111-4111-8111-111111111111', slug: $uuid, uri: 'u-1')]);
		for ($i = 2; $i <= 150; $i++) {
			$this->givenLiveTable(registerId: $i, schemaId: 1, rows: []);
		}

		$this->givenLiveTable(registerId: 151, schemaId: 1, rows: [$this->row(id: 9, uuid: $uuid, slug: 'real', uri: 'u-9')]);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame($uuid, $result['object']->getUuid());
		$this->assertSame(151, $result['register']->getId());
	}//end testAUuidIsAnsweredByItsOwnRowBeforeASlugThatCopiesIt()

	/**
	 * A uuid-shaped slug is still found when no row holds that uuid.
	 *
	 * @return void
	 */
	public function testAUuidShapedSlugIsFoundWhenNoRowHoldsThatUuid(): void {
		$uuid = '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d0e';
		$this->givenLiveTable(registerId: 1, schemaId: 1, rows: [$this->row(id: 1, uuid: '11111111-1111-4111-8111-111111111111', slug: $uuid, uri: 'u-1')]);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame('11111111-1111-4111-8111-111111111111', $result['object']->getUuid());
	}//end testAUuidShapedSlugIsFoundWhenNoRowHoldsThatUuid()

	/**
	 * A uuid that no row holds reads every chunk once: one ranked union per chunk,
	 * not a uuid pass and then an any-column pass over the same tables.
	 *
	 * @return void
	 */
	public function testAUuidMissReadsEveryChunkOnce(): void {
		for ($i = 1; $i <= 150; $i++) {
			$this->givenLiveTable(registerId: $i, schemaId: 1, rows: [$this->row(id: $i, uuid: 'other-' . $i, slug: 's-' . $i, uri: 'u-' . $i)]);
		}

		try {
			$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d0f', includeDeleted: true));
			$this->fail('A uuid no row holds must be a miss.');
		} catch (DoesNotExistException $e) {
			$this->assertStringContainsString('not found in any magic table', $e->getMessage());
		}

		$locates = $this->unionQueries();
		$this->assertCount(2, $locates, 'two chunks of 100 tables, each read once');
		foreach ($locates as $sql) {
			$this->assertStringContainsString('ORDER BY hit_rank LIMIT 1', $sql);
		}
	}//end testAUuidMissReadsEveryChunkOnce()

	/**
	 * A uuid-shaped slug in a later chunk is found in the same single pass, and a
	 * ranked branch binds the rank's uuid before its four WHERE values.
	 *
	 * @return void
	 */
	public function testAUuidShapedSlugInALaterChunkIsFoundInOnePass(): void {
		$uuid = '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d10';
		for ($i = 1; $i <= 120; $i++) {
			$this->givenLiveTable(registerId: $i, schemaId: 1, rows: []);
		}

		$this->givenLiveTable(registerId: 121, schemaId: 1, rows: [$this->row(id: 5, uuid: '22222222-2222-4222-8222-222222222222', slug: $uuid, uri: 'u-5')]);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame('22222222-2222-4222-8222-222222222222', $result['object']->getUuid());
		$this->assertCount(2, $this->unionQueries());
		$first = $this->boundValues[array_key_first(array_filter($this->preparedSql, static fn (string $sql): bool => str_contains($sql, 'hit_rank')))];
		$this->assertSame([$uuid, -1, $uuid, $uuid, $uuid], array_column(array_slice(array_values($first), 0, 5), 0));
	}//end testAUuidShapedSlugInALaterChunkIsFoundInOnePass()

	/**
	 * When the uuid holder cannot be read, a readable row whose slug equals the uuid
	 * still answers: the any-column pass runs again rather than reporting a miss.
	 *
	 * @return void
	 */
	public function testAnUnreadableUuidHolderDoesNotHideAReadableSlugHolder(): void {
		$uuid = '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d11';
		$this->givenLiveTable(registerId: 1, schemaId: 1, rows: [$this->row(id: 3, uuid: '33333333-3333-4333-8333-333333333333', slug: $uuid, uri: 'u-3')]);
		$this->unreadableTables[] = $this->givenLiveTable(registerId: 2, schemaId: 1, rows: [$this->row(id: 4, uuid: $uuid, slug: 'holder', uri: 'u-4')]);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame('33333333-3333-4333-8333-333333333333', $result['object']->getUuid());
		$this->assertSame(1, $result['register']->getId());
	}//end testAnUnreadableUuidHolderDoesNotHideAReadableSlugHolder()

	/**
	 * When a chunk's union fails, the per-table fallback still answers a uuid with the
	 * row that holds it, before an earlier table whose slug copies that uuid.
	 *
	 * @return void
	 */
	public function testThePerTableFallbackFindsTheUuidHolderBeforeASlugThatCopiesIt(): void {
		$this->unionFails = true;
		$uuid = '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d20';
		$this->givenLiveTable(registerId: 1, schemaId: 1, rows: [$this->row(id: 1, uuid: '44444444-4444-4444-8444-444444444444', slug: $uuid, uri: 'u-1')]);
		$this->givenLiveTable(registerId: 2, schemaId: 1, rows: [$this->row(id: 2, uuid: $uuid, slug: 'holder', uri: 'u-2')]);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame($uuid, $result['object']->getUuid());
		$this->assertSame(2, $result['register']->getId());
	}//end testThePerTableFallbackFindsTheUuidHolderBeforeASlugThatCopiesIt()

	/**
	 * When a chunk's union fails and no row holds the uuid, the per-table fallback
	 * still finds a row whose slug equals it.
	 *
	 * @return void
	 */
	public function testThePerTableFallbackFindsAUuidShapedSlugWhenNoRowHoldsTheUuid(): void {
		$this->unionFails = true;
		$uuid = '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d21';
		$this->givenLiveTable(registerId: 1, schemaId: 1, rows: [$this->row(id: 1, uuid: '55555555-5555-4555-8555-555555555555', slug: 'other', uri: 'u-1')]);
		$this->givenLiveTable(registerId: 2, schemaId: 1, rows: [$this->row(id: 2, uuid: '66666666-6666-4666-8666-666666666666', slug: $uuid, uri: 'u-2')]);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame('66666666-6666-4666-8666-666666666666', $result['object']->getUuid());
		$this->assertSame(2, $result['register']->getId());
	}//end testThePerTableFallbackFindsAUuidShapedSlugWhenNoRowHoldsTheUuid()

	/**
	 * When a chunk's union fails and no row matches at all, the lookup is a miss.
	 *
	 * @return void
	 */
	public function testThePerTableFallbackReportsAMissWhenNothingMatches(): void {
		$this->unionFails = true;
		$this->givenLiveTable(registerId: 1, schemaId: 1, rows: [$this->row(id: 1, uuid: '77777777-7777-4777-8777-777777777777', slug: 'other', uri: 'u-1')]);

		$this->expectException(DoesNotExistException::class);
		$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: '0b7c5d6e-1f2a-4b3c-8d4e-5f6a7b8c9d22'));
	}//end testThePerTableFallbackReportsAMissWhenNothingMatches()

	/**
	 * An object is found by its slug.
	 *
	 * @return void
	 */
	public function testFindsObjectBySlug(): void {
		$this->givenLiveTable(
			registerId: 5,
			schemaId: 6,
			rows: [$this->row(id: 7, uuid: 'uuid-xyz', slug: 'cowboy', uri: 'https://example.org/7')]
		);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'cowboy'));

		$this->assertSame('uuid-xyz', $result['object']->getUuid());
		$this->assertSame(5, $result['register']->getId());
	}//end testFindsObjectBySlug()

	/**
	 * An object is found by its numeric `_id`, which is bound as a real integer.
	 *
	 * `_id` is a bigint column: binding a UUID against it type-errors on
	 * PostgreSQL, so the code binds the -1 sentinel for non-numeric identifiers
	 * and the actual integer for numeric ones.
	 *
	 * @return void
	 */
	public function testFindsObjectByNumericId(): void {
		$this->givenLiveTable(
			registerId: 8,
			schemaId: 9,
			rows: [$this->row(id: 99, uuid: 'uuid-99', slug: 'slug-99', uri: 'https://example.org/99')]
		);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 99));

		$this->assertSame('uuid-99', $result['object']->getUuid());

		// Every branch binds (_id INT, _uuid STR, _slug STR, _uri STR).
		$bound = $this->boundValues[array_key_last($this->boundValues)];
		$this->assertSame(99, $bound[1][0]);
		$this->assertSame(IQueryBuilder::PARAM_INT, $bound[1][1]);
		$this->assertSame('99', $bound[2][0]);
		$this->assertSame(IQueryBuilder::PARAM_STR, $bound[2][1]);
	}//end testFindsObjectByNumericId()

	/**
	 * A non-numeric identifier binds the -1 sentinel against the bigint column,
	 * never the UUID itself.
	 *
	 * @return void
	 */
	public function testNonNumericIdentifierBindsSentinelAgainstBigintColumn(): void {
		$this->givenLiveTable(
			registerId: 1,
			schemaId: 1,
			rows: [$this->row(id: 1, uuid: 'uuid-1', slug: 'slug-1', uri: 'uri-1')]
		);

		$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'uuid-1'));

		$bound = $this->boundValues[array_key_last($this->boundValues)];
		$this->assertSame(-1, $bound[1][0], 'the bigint _id column must receive the -1 sentinel');
		$this->assertSame(IQueryBuilder::PARAM_INT, $bound[1][1]);
	}//end testNonNumericIdentifierBindsSentinelAgainstBigintColumn()

	/**
	 * Nothing found anywhere still throws DoesNotExistException.
	 *
	 * @return void
	 */
	public function testThrowsDoesNotExistWhenNotFoundInAnyTable(): void {
		$this->givenLiveTable(
			registerId: 1,
			schemaId: 2,
			rows: [$this->row(id: 1, uuid: 'uuid-1', slug: 'slug-1', uri: 'uri-1')]
		);

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage("Object with identifier 'nope' not found in any magic table");

		$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'nope'));
	}//end testThrowsDoesNotExistWhenNotFoundInAnyTable()

	/**
	 * A soft-deleted object is invisible by default and visible with
	 * $includeDeleted — and the `_deleted IS NULL` predicate is what does it.
	 *
	 * @return void
	 */
	public function testIncludeDeletedIsHonoured(): void {
		$this->givenLiveTable(
			registerId: 1,
			schemaId: 2,
			rows: [
				$this->row(
					id: 5,
					uuid: 'uuid-deleted',
					slug: 'gone',
					uri: 'uri-5',
					deleted: '{"deleted":"2026-01-01"}'
				),
			]
		);

		// Default: the deleted row is not found.
		try {
			$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'uuid-deleted'));
			$this->fail('Expected DoesNotExistException for a soft-deleted object');
		} catch (DoesNotExistException $e) {
			$this->assertStringContainsString('not found in any magic table', $e->getMessage());
		}

		$this->assertStringContainsString(
			'IS NULL',
			$this->unionQueries()[0],
			'the locate query must exclude soft-deleted rows by default'
		);

		// includeDeleted: the row is returned, and the predicate is gone.
		$this->preparedSql = [];
		$this->boundValues = [];

		$result = $this->makeMapper()->findAcross(
			find: new MagicIdentifierFind(identifier: 'uuid-deleted', includeDeleted: true)
		);

		$this->assertSame('uuid-deleted', $result['object']->getUuid());
		$this->assertStringNotContainsString(
			'IS NULL',
			$this->unionQueries()[0],
			'includeDeleted must drop the _deleted predicate'
		);
	}//end testIncludeDeletedIsHonoured()

	/**
	 * Orphaned magic tables — whose register or schema row was deleted — are
	 * never queried, even though the table still exists and still holds the row.
	 *
	 * @return void
	 */
	public function testOrphanedTablesAreSkipped(): void {
		// Stale table: its register/schema rows are gone, but it still holds the object.
		$orphan = $this->givenOrphanedTable(
			registerId: 77,
			schemaId: 88,
			rows: [$this->row(id: 1, uuid: 'uuid-orphan', slug: 'orphan', uri: 'uri-orphan')]
		);

		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: []);

		try {
			$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'uuid-orphan'));
			$this->fail('Expected DoesNotExistException — the orphaned table must not be searched');
		} catch (DoesNotExistException $e) {
			$this->assertStringContainsString('not found in any magic table', $e->getMessage());
		}

		$this->assertStringNotContainsString(
			$orphan,
			$this->unionQueries()[0],
			'an orphaned table must never appear in the locate query'
		);
		$this->assertSame(0, $this->magicTableSelects, 'no full-row fetch should have happened');
	}//end testOrphanedTablesAreSkipped()

	/**
	 * A catalogue row without a table name, or whose name only looks like a
	 * magic table (a LIKE match the `openregister_table_{register}_{schema}`
	 * shape refuses), is not scanned; the real table still is.
	 *
	 * @return void
	 */
	public function testCatalogueRowsThatAreNotMagicTablesAreSkipped(): void {
		$this->givenLiveTable(
			registerId: 1,
			schemaId: 2,
			rows: [$this->row(id: 1, uuid: 'uuid-1', slug: 'slug-1', uri: 'uri-1')]
		);
		$this->extraCatalogueRows = [
			['other_column' => 'oc_openregister_table_1_3'],
			['table_name' => 'oc_openregister_table_1_2_backup'],
			['table_name' => 'oc_openregister_table_x_2'],
		];

		$found = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'uuid-1'));

		$this->assertSame('uuid-1', $found['object']->getUuid());
		$locates = $this->unionQueries();
		$this->assertCount(1, $locates);
		$this->assertStringContainsString('openregister_table_1_2', $locates[0]);
		$this->assertStringNotContainsString('openregister_table_1_3', $locates[0]);
		$this->assertStringNotContainsString('_backup', $locates[0]);
		$this->assertStringNotContainsString('openregister_table_x_2', $locates[0]);
	}//end testCatalogueRowsThatAreNotMagicTablesAreSkipped()

	/**
	 * THE FIX. The scan no longer issues one query per magic table: it probes
	 * them in chunks of 100 with a narrow UNION, then fetches one row.
	 *
	 * With 250 live tables the old code ran 250 `SELECT *` queries. The new code
	 * runs ceil(250/100) = 3 locate queries at most, plus one fetch.
	 *
	 * @return void
	 */
	public function testScanIsChunkedInsteadOfOneQueryPerTable(): void {
		for ($i = 1; $i <= 249; $i++) {
			$this->givenLiveTable(registerId: $i, schemaId: 1, rows: []);
		}

		// The object lives in the last table, so every chunk must be probed.
		$this->givenLiveTable(
			registerId: 250,
			schemaId: 1,
			rows: [$this->row(id: 3, uuid: 'uuid-last', slug: 'last', uri: 'uri-last')]
		);

		$result = $this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'uuid-last'));

		$this->assertSame('uuid-last', $result['object']->getUuid());

		$unionQueries = $this->unionQueries();
		$this->assertCount(3, $unionQueries, '250 tables must be probed in 3 chunks of 100, not 250 queries');
		$this->assertSame(1, $this->magicTableSelects, 'exactly one full-row fetch');
	}//end testScanIsChunkedInsteadOfOneQueryPerTable()

	/**
	 * MEMORY SAFETY. A `SELECT *` UNION across every magic table has previously
	 * caused an out-of-memory event on this codebase. The locate query must
	 * select ONLY the table name and `_id`, and must be LIMIT-ed.
	 *
	 * @return void
	 */
	public function testLocateQueryIsNarrowAndLimited(): void {
		for ($i = 1; $i <= 5; $i++) {
			$this->givenLiveTable(registerId: $i, schemaId: 1, rows: []);
		}

		try {
			$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'absent'));
		} catch (DoesNotExistException) {
			// Expected — we only care about the SQL shape here.
		}

		$union = $this->unionQueries()[0];

		$this->assertStringNotContainsString('SELECT *', $union, 'the union must never select full rows');
		$this->assertStringContainsString('src_table', $union);
		$this->assertStringContainsString('hit_id', $union);
		$this->assertStringContainsString('UNION ALL', $union);
		$this->assertStringContainsString('LIMIT 1', $union);
	}//end testLocateQueryIsNarrowAndLimited()

	/**
	 * SQL INJECTION. The identifier is always bound, never interpolated — even
	 * though the table names are embedded as literals.
	 *
	 * @return void
	 */
	public function testIdentifierIsNeverInterpolatedIntoSql(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: []);

		$evil = "' OR 1=1 --";

		try {
			$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: $evil));
		} catch (DoesNotExistException) {
			// Expected.
		}

		foreach ($this->preparedSql as $sql) {
			$this->assertStringNotContainsString($evil, $sql, 'the identifier must never reach the SQL text');
		}

		// It was bound instead.
		$bound = $this->boundValues[array_key_last($this->boundValues)];
		$this->assertSame($evil, $bound[2][0]);
	}//end testIdentifierIsNeverInterpolatedIntoSql()

	/**
	 * The identifier columns are quoted for the active platform. MySQL uses
	 * backticks where PostgreSQL uses double quotes; hand-rolled quoting would
	 * break one of them.
	 *
	 * @return void
	 */
	public function testLocateQueryQuotesIdentifiersPerPlatform(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$this->db->method('prepare')->willReturnCallback(
			fn (string $sql): IPreparedStatement => $this->makeStatement($sql)
		);
		$this->db->method('getQueryBuilder')->willReturnCallback(
			fn (): IQueryBuilder => $this->makeQueryBuilder()
		);

		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: []);

		try {
			$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'absent'));
		} catch (DoesNotExistException) {
			// Expected.
		}

		$union = $this->unionQueries()[0];

		$this->assertStringContainsString('`_uuid`', $union, 'MySQL identifiers must be backtick-quoted');
		$this->assertStringContainsString('`oc_openregister_table_1_2`', $union);
		$this->assertStringNotContainsString('"_uuid"', $union);
	}//end testLocateQueryQuotesIdentifiersPerPlatform()

	/**
	 * Put an object index double into a mapper.
	 *
	 * @param MagicMapper $mapper   The mapper.
	 * @param bool        $readable Whether the index is complete.
	 * @param string[]    $tables   What locate() answers.
	 *
	 * @return ObjectIndexMapper&MockObject
	 */
	private function withIndex(MagicMapper $mapper, bool $readable, array $tables): ObjectIndexMapper {
		$index = $this->createMock(ObjectIndexMapper::class);
		$index->method('isReadable')->willReturn($readable);
		$index->method('locate')->willReturn($tables);

		$property = new \ReflectionProperty(MagicMapper::class, 'objectIndex');
		$property->setAccessible(true);
		$property->setValue($mapper, $index);

		return $index;
	}//end withIndex()

	/**
	 * A complete index sends the lookup to the one table it names; no union over the others.
	 *
	 * @return void
	 */
	public function testACompleteIndexProbesOnlyTheTableItNames(): void {
		$uuid = '0b6a1b9e-8d3e-4f7a-9c1d-2e3f4a5b6c7d';
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: []);
		$this->givenLiveTable(registerId: 1, schemaId: 3, rows: [$this->row(id: 7, uuid: $uuid, slug: 's', uri: 'u')]);
		$this->givenLiveTable(registerId: 4, schemaId: 5, rows: []);

		$mapper = $this->makeMapper();
		$this->withIndex(mapper: $mapper, readable: true, tables: ['openregister_table_1_3']);

		$found = $mapper->findAcross(find: new MagicIdentifierFind(identifier: $uuid));

		$this->assertSame(expected: $uuid, actual: $found['object']->getUuid());
		foreach ($this->unionQueries() as $sql) {
			$this->assertStringContainsString("'openregister_table_1_3'", $sql);
			$this->assertStringNotContainsString("'openregister_table_1_2'", $sql);
			$this->assertStringNotContainsString("'openregister_table_4_5'", $sql);
		}
	}//end testACompleteIndexProbesOnlyTheTableItNames()

	/**
	 * The index is asked with one probe that carries the lookup's identifier, deleted flag and register scope.
	 *
	 * @return void
	 */
	public function testTheIndexIsAskedWithTheLookupsProbe(): void {
		$uuid = '0b6a1b9e-8d3e-4f7a-9c1d-2e3f4a5b6c7d';
		$this->givenLiveTable(registerId: 1, schemaId: 3, rows: []);
		$mapper = $this->makeMapper();
		$probes = [];
		$index  = $this->withIndex(mapper: $mapper, readable: true, tables: []);
		$index->method('locate')->willReturnCallback(
			static function (ObjectIndexProbe $probe, bool $uuidOnly=false) use (&$probes): array {
				$probes[] = $probe;
				return [];
			}
		);

		try {
			$mapper->findAcross(find: new MagicIdentifierFind(identifier: $uuid));
		} catch (DoesNotExistException) {
			// A complete index that knows nothing of the uuid ends the lookup; only the probes matter here.
		}

		$this->assertNotSame([], $probes, 'the index is asked');
		foreach ($probes as $probe) {
			$this->assertSame($uuid, $probe->identifier);
			$this->assertFalse($probe->includeDeleted);
			$this->assertNull($probe->registerIdScope);
			$this->assertSame($probes[0], $probe, 'every pass reuses the one probe');
		}
	}//end testTheIndexIsAskedWithTheLookupsProbe()

	/**
	 * The register a caller named is the scope the object index is asked in.
	 *
	 * @return void
	 */
	public function testTheIndexIsProbedInsideTheNamedRegister(): void {
		$uuid = '0b6a1b9e-8d3e-4f7a-9c1d-2e3f4a5b6c7d';
		$this->givenLiveTable(registerId: 1, schemaId: 3, rows: [$this->row(id: 7, uuid: $uuid, slug: 's', uri: 'u')]);

		$mapper = $this->makeMapper();
		$index  = $this->withIndex(mapper: $mapper, readable: true, tables: ['openregister_table_1_3']);
		$index->expects($this->atLeastOnce())->method('locate')->with(
			$this->callback(static fn (ObjectIndexProbe $probe): bool => $probe->identifier === $uuid && $probe->includeDeleted === false && $probe->registerIdScope === 1),
			$this->anything()
		);

		$found = $mapper->findAcross(find: new MagicIdentifierFind(identifier: $uuid, registerIdScope: 1));

		$this->assertSame($uuid, $found['object']->getUuid());
	}//end testTheIndexIsProbedInsideTheNamedRegister()

	/**
	 * A complete index that knows nothing of the identifier ends the lookup: no scan at all.
	 *
	 * @return void
	 */
	public function testACompleteIndexMissIsNotFoundWithoutAScan(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: [$this->row(id: 1, uuid: 'a', slug: 'unindexed', uri: 'u')]);

		$mapper = $this->makeMapper();
		$this->withIndex(mapper: $mapper, readable: true, tables: []);

		try {
			$mapper->findAcross(find: new MagicIdentifierFind(identifier: 'unindexed'));
			$this->fail('A complete index miss must be not found.');
		} catch (DoesNotExistException) {
			// Expected.
		}

		$this->assertSame([], $this->unionQueries(), 'no table may be scanned once the index is complete');
	}//end testACompleteIndexMissIsNotFoundWithoutAScan()

	/**
	 * An index entry whose row is gone (a stale entry) does not produce an object.
	 *
	 * @return void
	 */
	public function testAStaleIndexEntryIsNotFound(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: []);

		$mapper = $this->makeMapper();
		$this->withIndex(mapper: $mapper, readable: true, tables: ['openregister_table_1_2', 'openregister_table_9_9']);

		$this->expectException(DoesNotExistException::class);
		$mapper->findAcross(find: new MagicIdentifierFind(identifier: 'gone-slug'));
	}//end testAStaleIndexEntryIsNotFound()

	/**
	 * While the index is still being filled, the scan finds what it finds today.
	 *
	 * @return void
	 */
	public function testAnIncompleteIndexFallsBackToTheScan(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: [$this->row(id: 3, uuid: 'x', slug: 'only-in-the-table', uri: 'u')]);

		$mapper = $this->makeMapper();
		$index  = $this->withIndex(mapper: $mapper, readable: false, tables: []);
		$index->expects($this->never())->method('locate');

		$found = $mapper->findAcross(find: new MagicIdentifierFind(identifier: 'only-in-the-table'));

		$this->assertSame('x', $found['object']->getUuid());
		$this->assertNotSame([], $this->unionQueries());
	}//end testAnIncompleteIndexFallsBackToTheScan()

	/**
	 * An index that fails while answering is not trusted: the scan finds the object.
	 *
	 * @return void
	 */
	public function testAFailingIndexFallsBackToTheScan(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: [$this->row(id: 3, uuid: 'x', slug: 'behind-a-broken-index', uri: 'u')]);

		$mapper = $this->makeMapper();
		$index  = $this->withIndex(mapper: $mapper, readable: true, tables: []);
		$index->method('locate')->willThrowException(new \RuntimeException('index table locked'));

		$found = $mapper->findAcross(find: new MagicIdentifierFind(identifier: 'behind-a-broken-index'));

		$this->assertSame('x', $found['object']->getUuid());
		$this->assertNotSame([], $this->unionQueries(), 'the failed index probe hands over to the scan');
	}//end testAFailingIndexFallsBackToTheScan()

	/**
	 * A located row whose full fetch fails is not returned: the lookup is not found.
	 *
	 * @return void
	 */
	public function testAFailingRowFetchIsNotFound(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: [$this->row(id: 4, uuid: 'uuid-4', slug: 'slug-4', uri: 'uri-4')]);
		$this->fullRowFetchFails = true;

		try {
			$this->makeMapper()->findAcross(find: new MagicIdentifierFind(identifier: 'uuid-4'));
			$this->fail('A row that cannot be fetched must not be found.');
		} catch (DoesNotExistException $e) {
			$this->assertStringContainsString('not found in any magic table', $e->getMessage());
		}

		$this->assertCount(1, $this->unionQueries(), 'the row was located before the fetch failed');
	}//end testAFailingRowFetchIsNotFound()

	/**
	 * A numeric identifier also matches a table's own `_id`, which the index does not hold: it still scans.
	 *
	 * @return void
	 */
	public function testANumericIdentifierStillScans(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: [$this->row(id: 42, uuid: 'n', slug: 's', uri: 'u')]);

		$mapper = $this->makeMapper();
		$index  = $this->withIndex(mapper: $mapper, readable: true, tables: []);
		$index->expects($this->never())->method('locate');

		$found = $mapper->findAcross(find: new MagicIdentifierFind(identifier: '42'));

		$this->assertSame('n', $found['object']->getUuid());
	}//end testANumericIdentifierStillScans()

	/**
	 * An index that fails while locating is logged and the lookup scans the tables instead.
	 *
	 * @return void
	 */
	public function testAFailingIndexIsLoggedAndTheLookupScansInstead(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: [$this->row(id: 5, uuid: 'f', slug: 'found-by-the-scan', uri: 'u')]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[MagicMapper] Object index probe failed, scanning instead: index table locked');

		$mapper = $this->makeMapper(logger: $logger);
		$index  = $this->createMock(ObjectIndexMapper::class);
		$index->method('isReadable')->willReturn(true);
		$index->expects($this->once())->method('locate')->willThrowException(new \RuntimeException('index table locked'));
		(new \ReflectionProperty(MagicMapper::class, 'objectIndex'))->setValue($mapper, $index);

		$found = $mapper->findAcross(find: new MagicIdentifierFind(identifier: 'found-by-the-scan'));

		$this->assertSame('f', $found['object']->getUuid());
		$this->assertNotSame([], $this->unionQueries());
	}//end testAFailingIndexIsLoggedAndTheLookupScansInstead()

	/**
	 * A located row whose full fetch fails is logged with its table and is not found.
	 *
	 * @return void
	 */
	public function testALocatedRowWhoseFetchFailsIsLoggedAndNotFound(): void {
		$this->givenLiveTable(registerId: 1, schemaId: 2, rows: [$this->row(id: 6, uuid: 'g', slug: 'fetch-fails', uri: 'u')]);
		$this->failFullRowFetch = true;

		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			static function (string $message, array $context=[]) use (&$logged): void {
				$logged[$message] = $context;
			}
		);

		try {
			$this->makeMapper(logger: $logger)->findAcross(find: new MagicIdentifierFind(identifier: 'fetch-fails'));
			$this->fail('A row that cannot be fetched is not found.');
		} catch (DoesNotExistException) {
			// Expected.
		}

		$this->assertArrayHasKey('[MagicMapper] findAcrossAllMagicTables: Error fetching row', $logged);
		$context = $logged['[MagicMapper] findAcrossAllMagicTables: Error fetching row'];
		$this->assertStringContainsString('openregister_table_1_2', $context['table']);
		$this->assertSame('row fetch failed', $context['error']);
	}//end testALocatedRowWhoseFetchFailsIsLoggedAndNotFound()

	/**
	 * A found object is logged with its uuid, register and schema.
	 *
	 * @return void
	 */
	public function testAFoundObjectIsLoggedWithItsUuidRegisterAndSchema(): void {
		$this->givenLiveTable(registerId: 3, schemaId: 4, rows: [$this->row(id: 42, uuid: 'uuid-log', slug: 'log-slug', uri: 'u')]);

		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			static function (string $message, array $context=[]) use (&$logged): void {
				$logged[$message] = $context;
			}
		);

		$this->makeMapper(logger: $logger)->findAcross(find: new MagicIdentifierFind(identifier: 'uuid-log'));

		$this->assertArrayHasKey('[MagicMapper] findAcrossAllMagicTables: Found object', $logged);
		$context = $logged['[MagicMapper] findAcrossAllMagicTables: Found object'];
		$this->assertSame('uuid-log', $context['uuid']);
		$this->assertSame(3, $context['registerId']);
		$this->assertSame(4, $context['schemaId']);
	}//end testAFoundObjectIsLoggedWithItsUuidRegisterAndSchema()
}//end class
