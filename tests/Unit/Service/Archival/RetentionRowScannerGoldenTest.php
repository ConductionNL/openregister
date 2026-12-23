<?php

declare(strict_types=1);

/**
 * Golden tests pinning what the retention scan reads, keeps, skips and reports.
 *
 * Written against the code before a maintainability refactor. The scan feeds
 * every retention sweep (destruction, transfer, legal-hold listing), so which
 * tables it reads, in which order, what it pages over, where it stops and what
 * it says when it stops must not move.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Service\Archival\RetentionScanStores;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\RetentionRowScanner;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\SchemaCatalog;

/**
 * Golden outcomes of RetentionRowScanner::scan().
 */
class RetentionRowScannerGoldenTest extends TestCase {

	/** @var array<string, array<int, array<string, mixed>>> Rows per table. */
	private array $rows = [];

	/** @var array<int, string> Every query, as "table select retentionColumn offset limit". */
	private array $queries = [];

	/** @var array<int, array{0: string, 1: string, 2: array<string, mixed>}> Every log call. */
	private array $logged = [];

	/** @var array<string, bool> Tables whose query throws. */
	private array $broken = [];

	/**
	 * Filtered schema preloads asked of the schema mapper.
	 *
	 * @var array<int, array<int, int>>
	 */
	private array $preloaded = [];

	/** @var bool Whether the schema bulk read throws. */
	private bool $preloadFails = false;

	/**
	 * Table names the retention probe reports as holding a row; null: every table.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $probeHolding = null;

	/**
	 * Whether the retention probe fails.
	 *
	 * @var bool
	 */
	private bool $probeFails = false;

	/**
	 * Whether every schema has a table of its own (a fleet install) instead of sharing magic_4.
	 *
	 * @var bool
	 */
	private bool $tablePerSchema = false;

	/**
	 * Probe statements prepared.
	 *
	 * @var array<int, string>
	 */
	private array $probes = [];

	/**
	 * A scanner over $this->rows.
	 *
	 * @param array<int, mixed>|null $registers The registers findAll returns, or null to throw.
	 *
	 * @return RetentionRowScanner The scanner.
	 */
	private function scanner(?array $registers): RetentionRowScanner {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());
		$db->method('prepare')->willReturnCallback(function (string $sql): \OCP\DB\IPreparedStatement {
			$this->probes[] = $sql;
			if ($this->probeFails === true) {
				throw new Exception('probe not supported');
			}

			$rows = [];
			preg_match_all('/SELECT (\\d+) AS probe_index FROM \\(SELECT 1 AS held FROM (\\S+) /', $sql, $arms, PREG_SET_ORDER);
			foreach ($arms as [, $index, $table]) {
				if ($this->probeHolding === null || in_array($table, $this->probeHolding, true) === true) {
					$rows[] = ['probe_index' => $index];
				}
			}

			$rows[] = false;
			$stmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
			$stmt->method('fetch')->willReturnOnConsecutiveCalls(...$rows);
			return $stmt;
		});

		$registerMapper = $this->createMock(RegisterMapperInterface::class);
		if ($registers === null) {
			$registerMapper->method('findAll')->willThrowException(new Exception('registers down'));
		} else {
			$registerMapper->method('findAll')->willReturn($registers);
		}

		$schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$schemaMapper->method('preloadFiltered')->willReturnCallback(function (array $ids): void {
			$this->preloaded[] = $ids;
			if ($this->preloadFails === true) {
				throw new Exception('bulk read down');
			}
		});
		$schemaMapper->method('find')->willReturnCallback(
			static function ($id): Schema {
				if ((int)$id === 99) {
					throw new Exception('schema 99 gone');
				}

				$schema = new Schema();
				$schema->setId((int)$id);
				return $schema;
			}
		);

		$objectMapper = $this->createMock(MagicMapperInterface::class);
		$objectMapper->method('existsTableForRegisterSchema')->willReturnCallback(
			static fn (Register $register, Schema $schema): bool => $schema->getId() !== 3
		);
		$objectMapper->method('getTableNameForRegisterSchema')->willReturnCallback(
			function (Register $register, Schema $schema): string {
				if ($this->tablePerSchema === true) {
					return 'magic_' . $schema->getId();
				}

				return 'magic_' . min($schema->getId(), 4);
			}
		);
		// The row is hydrated without RBAC or multitenancy (findUnscoped), in its own table.
		$objectReader = $this->createMock(ObjectReaderInterface::class);
		$objectReader->method('findUnscoped')->willReturnCallback(
			function ($id, ?RegisterSchema $table): ObjectEntity {
				$this->assertNotNull($table);
				if ((int)$id % 7 === 0) {
					throw new Exception('unreadable');
				}

				$object = new ObjectEntity();
				$object->setUuid('m' . $table->schema->getId() . '-' . $id);
				return $object;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'info', 'error', 'debug'] as $level) {
			$logger->method($level)->willReturnCallback(
				function ($message, array $context = []) use ($level): void {
					unset($context['exception']);
					$this->logged[] = [$level, (string)$message, $context];
				}
			);
		}

		return new RetentionRowScanner(stores: new RetentionScanStores(db: $db, catalog: new SchemaCatalog(registers: $registerMapper, schemas: $schemaMapper, tables: $objectMapper), objects: $objectReader), logger: $logger);
	}//end scanner()

	/**
	 * A query builder answering from $this->rows and recording each query.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function queryBuilder(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(IExpressionBuilder::class);
		$state = ['select' => '', 'table' => '', 'where' => '', 'offset' => 0, 'limit' => 0];
		$expr->method('isNotNull')->willReturnCallback(static fn (string $column): string => $column);
		$qb->method('expr')->willReturn($expr);
		$qb->method('getTableName')->willReturnCallback(static fn (string $table): string => $table);
		$qb->method('getColumnName')->willReturnCallback(static fn (string $column): string => $column);
		foreach (['select', 'from', 'where', 'setFirstResult', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnCallback(
				static function ($value) use ($qb, $method, &$state): IQueryBuilder {
					$keys = ['select' => 'select', 'from' => 'table', 'where' => 'where', 'setFirstResult' => 'offset', 'setMaxResults' => 'limit'];
					$state[$keys[$method]] = $value;
					return $qb;
				}
			);
		}

		$qb->method('executeQuery')->willReturnCallback(
			function () use (&$state): IResult {
				$this->queries[] = implode(' ', [$state['table'], $state['select'], $state['where'], $state['offset'], $state['limit']]);
				if (isset($this->broken[$state['table']]) === true) {
					throw new Exception('table ' . $state['table'] . ' missing');
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn(array_slice(($this->rows[$state['table']] ?? []), $state['offset'], $state['limit']));
				return $result;
			}
		);

		return $qb;
	}//end queryBuilder()

	/**
	 * Registers: one with schemas 1, 3 (no table), 99 (unreadable), 4, 5 (same table as 4); a non-register.
	 *
	 * @return array<int, mixed> The registers.
	 */
	private function registers(): array {
		$register = new Register();
		$register->setId(8);
		$register->setSchemas([1, 3, 99, 4, 5]);
		$empty = new Register();
		$empty->setId(9);

		return [$register, 'not a register', $empty];
	}//end registers()

	/**
	 * $count magic rows with consecutive ids from 1.
	 *
	 * @param int $count How many.
	 *
	 * @return array<int, array<string, int>> The rows.
	 */
	private function magicRows(int $count): array {
		return array_map(static fn (int $id): array => ['_id' => $id], range(1, $count));
	}//end magicRows()

	/**
	 * Every register schema is preloaded once, before the tables are located.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 *
	 * @return void
	 */
	public function testTheRegisterSchemasArePreloadedOnceBeforeTheWalk(): void {
		$this->scanner($this->registers())->scan(static fn (ObjectEntity $object): bool => true, 10);

		$this->assertCount(1, $this->preloaded);
		$expected = [];
		foreach ($this->registers() as $register) {
			try {
				foreach (($register->getSchemas() ?? []) as $id) {
					if (is_numeric($id) === true) {
						$expected[(int)$id] = (int)$id;
					}
				}
			} catch (\Throwable) {
				continue;
			}
		}

		$this->assertSame(array_values($expected), $this->preloaded[0]);
	}

	/**
	 * A register whose schema list cannot be read is left out of the preload; the
	 * other registers' schemas are still read in the one bulk query.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 *
	 * @return void
	 */
	public function testARegisterWhoseSchemaListThrowsIsLeftOutOfThePreload(): void {
		// Throws on the preload's read, answers on the walk's.
		$unstable = new class () extends Register {
			private int $reads = 0;

			public function getSchemas(): array {
				$this->reads++;
				if ($this->reads === 1) {
					throw new \RuntimeException('schema list unreadable');
				}

				return [6];
			}
		};
		$unstable->setId(7);
		$listed = new Register();
		$listed->setId(8);
		$listed->setSchemas([1, 4]);

		$this->scanner([$unstable, $listed])->scan(static fn (ObjectEntity $object): bool => true, 10);

		$this->assertSame([[1, 4]], $this->preloaded);
	}

	/**
	 * Only the tables the probe says hold a retention row are paged; the answer is the same.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
	 *
	 * @return void
	 */
	public function testOnlyTablesHoldingARetentionRowArePaged(): void {
		$this->rows['magic_4'] = $this->magicRows(5);
		$accept = static fn (ObjectEntity $object): bool => true;
		$all = $this->scanner($this->registers())->scan($accept, 100);
		$pagedAll = $this->queries;

		$this->queries = [];
		$this->probes = [];
		$this->probeHolding = ['magic_4'];
		$held = $this->scanner($this->registers())->scan($accept, 100);

		$this->assertCount(1, $this->probes);
		$this->assertSame(
			array_map(static fn (ObjectEntity $o): string => (string)$o->getUuid(), $all['objects']),
			array_map(static fn (ObjectEntity $o): string => (string)$o->getUuid(), $held['objects'])
		);
		$this->assertSame($all['scanned'], $held['scanned']);
		$this->assertLessThan(count($pagedAll), count($this->queries));
	}

	/**
	 * On a fleet install of 366 tables, few holding a retention value, one probe runs per 50 tables and only the holding tables are paged.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#scenario-the-archival-transfer-list-on-a-fleet-install
	 *
	 * @return void
	 */
	public function testTheArchivalTransferListOnAFleetInstall(): void {
		$this->tablePerSchema = true;
		$fleet = new Register();
		$fleet->setId(8);
		$fleet->setSchemas(range(1001, 1366));
		$this->rows['magic_1040'] = $this->magicRows(3);
		$this->rows['magic_1300'] = $this->magicRows(2);
		$accept = static fn (ObjectEntity $object): bool => true;

		$this->probeFails = true;
		$everyTable = $this->scanner([$fleet])->scan($accept, 100);
		$tablesRead      = array_map(static fn (string $query): string => strtok($query, ' '), $this->queries);
		$pagedEveryTable = count(array_unique(array_filter($tablesRead, static fn (string $table): bool => str_starts_with($table, 'magic_'))));

		$this->queries = [];
		$this->probes = [];
		$this->probeFails = false;
		$this->probeHolding = ['magic_1040', 'magic_1300'];
		$probed = $this->scanner([$fleet])->scan($accept, 100);

		$this->assertCount(8, $this->probes);
		foreach ($this->probes as $probe) {
			$this->assertLessThanOrEqual(50, substr_count($probe, ' AS probe_index FROM '));
		}

		$this->assertSame(366, $pagedEveryTable);
		$pagedTables = array_values(array_unique(array_map(static fn (string $query): string => strtok($query, ' '), $this->queries)));
		// The legacy objects table is read as before; of the 366 magic tables only the two holding a retention row.
		$this->assertSame(['openregister_objects', 'magic_1040', 'magic_1300'], $pagedTables);
		$this->assertSame(
			array_map(static fn (ObjectEntity $o): string => (string)$o->getUuid(), $everyTable['objects']),
			array_map(static fn (ObjectEntity $o): string => (string)$o->getUuid(), $probed['objects'])
		);
		$this->assertSame($everyTable['scanned'], $probed['scanned']);
	}

	/**
	 * A probe that cannot run leaves every table to be paged, with the same answer.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
	 *
	 * @return void
	 */
	public function testAFailingProbePagesEveryTable(): void {
		$this->rows['magic_4'] = $this->magicRows(5);
		$accept = static fn (ObjectEntity $object): bool => true;
		$all = $this->scanner($this->registers())->scan($accept, 100);
		$pagedAll = $this->queries;

		$this->queries = [];
		$this->probeFails = true;
		$failed = $this->scanner($this->registers())->scan($accept, 100);

		$this->assertSame($pagedAll, $this->queries);
		$this->assertSame($all['scanned'], $failed['scanned']);
		$this->assertCount(count($all['objects']), $failed['objects']);
	}

	/**
	 * A failing schema bulk read does not fail the scan: each schema is read on its own, as before the preload.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 *
	 * @return void
	 */
	public function testAFailingSchemaBulkReadFallsBackToEachSchemasOwnRead(): void {
		$this->rows['magic_4'] = $this->magicRows(5);
		$accept = static fn (ObjectEntity $object): bool => true;
		$preloaded = $this->scanner($this->registers())->scan($accept, 100);
		$paged = $this->queries;

		$this->queries = [];
		$this->logged = [];
		$this->preloadFails = true;
		$fallback = $this->scanner($this->registers())->scan($accept, 100);

		$this->assertSame($paged, $this->queries);
		$this->assertSame($preloaded['scanned'], $fallback['scanned']);
		$this->assertCount(count($preloaded['objects']), $fallback['objects']);
		$this->assertContains(
			['debug', '[RetentionRowScanner] Schema bulk read failed, reading each schema on its own: bulk read down', ['app' => 'openregister']],
			$this->logged
		);
	}

	public function testItReadsEveryTableOnceAndPagesThroughThem(): void {
		$this->rows['openregister_objects'] = [['id' => 1, 'uuid' => 'legacy-1', 'retention' => '{"a":1}'], ['id' => 2, 'uuid' => 'legacy-2']];
		$this->rows['magic_1'] = $this->magicRows(1001);
		$this->rows['magic_4'] = $this->magicRows(500);

		$result = $this->scanner($this->registers())->scan(
			static fn (ObjectEntity $object): bool => str_ends_with((string)$object->getUuid(), '0') === false,
			5000
		);

		$this->assertFalse($result['truncated']);
		$this->assertSame(1503, $result['scanned']);
		$uuids = array_map(static fn (ObjectEntity $o): string => (string)$o->getUuid(), $result['objects']);
		$this->assertSame(['legacy-1', 'legacy-2', 'm1-1', 'm1-2'], array_slice($uuids, 0, 4));
		$this->assertSame('m4-499', end($uuids));
		// 1001 rows, minus every 7th (unreadable) and every 10th (refused), and likewise for 500.
		$expected = static fn (int $n): int => count(array_filter(range(1, $n), static fn (int $i): bool => $i % 7 !== 0 && $i % 10 !== 0));
		$this->assertCount(2 + $expected(1001) + $expected(500), $uuids);

		$this->assertSame(
			[
				'openregister_objects * retention 0 500',
				'magic_1 _id _retention 0 500',
				'magic_1 _id _retention 500 500',
				'magic_1 _id _retention 1000 500',
				'magic_4 _id _retention 0 500',
				'magic_4 _id _retention 500 500',
			],
			$this->queries
		);
		$this->assertSame(
			[['warning', '[RetentionRowScanner] Skipping register #8 schema #99 in the retention scan: schema 99 gone', ['app' => 'openregister']]],
			$this->logged
		);
	}//end testItReadsEveryTableOnceAndPagesThroughThem()

	/**
	 * A callable that is not a Closure (an invokable object) decides the same way.
	 *
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function testAnInvokableObjectAsTheAcceptCallableDecidesTheMatches(): void {
		$this->rows['openregister_objects'] = [['id' => 1, 'uuid' => 'keep-1'], ['id' => 2, 'uuid' => 'drop-2'], ['id' => 3, 'uuid' => 'keep-3']];

		$accept = new class {
			/** @var array<int, string> The uuids asked about. */
			public array $asked = [];

			public function __invoke(ObjectEntity $object): bool {
				$this->asked[] = (string)$object->getUuid();
				return str_starts_with((string)$object->getUuid(), 'keep-');
			}
		};

		$result = $this->scanner([])->scan(accept: $accept, maxMatches: 10);

		$this->assertSame(expected: ['keep-1', 'drop-2', 'keep-3'], actual: $accept->asked);
		$this->assertSame(
			expected: ['keep-1', 'keep-3'],
			actual: array_map(static fn (ObjectEntity $o): string => (string) $o->getUuid(), $result['objects'])
		);
		$this->assertSame(expected: 3, actual: $result['scanned']);
		$this->assertFalse(condition: $result['truncated']);
	}//end testAnInvokableObjectAsTheAcceptCallableDecidesTheMatches()

	public function testTheCapStopsTheRunMidPageAndSaysSo(): void {
		$this->rows['magic_1'] = $this->magicRows(20);
		$this->rows['magic_4'] = $this->magicRows(20);

		$result = $this->scanner($this->registers())->scan(static fn (): bool => true, 5);

		$this->assertTrue($result['truncated']);
		$this->assertSame(5, $result['scanned']);
		$this->assertSame(['m1-1', 'm1-2', 'm1-3', 'm1-4', 'm1-5'], array_map(static fn (ObjectEntity $o): string => (string)$o->getUuid(), $result['objects']));
		$this->assertSame(['openregister_objects * retention 0 500', 'magic_1 _id _retention 0 500'], $this->queries);
		$this->assertSame(
			[
				'warning',
				'[RetentionRowScanner] Retention scan stopped at its cap: 5 matches found, cap is 5 per run, 5 rows inspected. The remainder is picked up by the next run.',
				['app' => 'openregister', 'matched' => 5, 'cap' => 5, 'scanned' => 5, 'truncated' => true],
			],
			end($this->logged)
		);
	}//end testTheCapStopsTheRunMidPageAndSaysSo()

	public function testACapReachedAtTheEndOfASourceStillReadsAsTruncated(): void {
		$this->rows['openregister_objects'] = [['id' => 1, 'uuid' => 'l1'], ['id' => 2, 'uuid' => 'l2']];
		$this->rows['magic_1'] = $this->magicRows(3);

		$result = $this->scanner($this->registers())->scan(static fn (): bool => true, 2);
		$this->assertTrue($result['truncated']);
		$this->assertSame(2, $result['scanned']);
		$this->assertSame(['openregister_objects * retention 0 500'], $this->queries);

		$this->queries = [];
		$this->logged = [];
		$none = $this->scanner([])->scan(static fn (): bool => true, 0);
		$this->assertSame(['objects' => [], 'scanned' => 0, 'truncated' => true], $none);
		$this->assertSame([], $this->queries);
		$this->assertSame('[RetentionRowScanner] Retention scan stopped at its cap: 0 matches found, cap is 0 per run, 0 rows inspected. The remainder is picked up by the next run.', $this->logged[0][1]);
	}//end testACapReachedAtTheEndOfASourceStillReadsAsTruncated()

	public function testAnUnreadableTableOrRegisterListIsSkippedNotFatal(): void {
		$this->broken['openregister_objects'] = true;
		$this->rows['magic_1'] = $this->magicRows(2);
		$this->rows['magic_4'] = $this->magicRows(1);

		$result = $this->scanner($this->registers())->scan(static fn (): bool => true);
		$this->assertFalse($result['truncated']);
		$this->assertSame(3, $result['scanned']);
		$this->assertSame(
			[
				['warning', '[RetentionRowScanner] Skipping register #8 schema #99 in the retention scan: schema 99 gone', ['app' => 'openregister']],
				['warning', '[RetentionRowScanner] Retention scan skipped source "openregister_objects": table openregister_objects missing', ['app' => 'openregister']],
			],
			$this->logged
		);

		$this->logged = [];
		$this->queries = [];
		$this->broken = [];
		$this->rows['openregister_objects'] = [['id' => 3, 'uuid' => 'l3']];
		$only = $this->scanner(null)->scan(static fn (): bool => true);
		$this->assertSame(['l3'], array_map(static fn (ObjectEntity $o): string => (string)$o->getUuid(), $only['objects']));
		$this->assertSame(['openregister_objects * retention 0 500'], $this->queries);
		$this->assertSame(
			[['warning', '[RetentionRowScanner] Could not enumerate registers for the retention scan: registers down', ['app' => 'openregister']]],
			$this->logged
		);
	}//end testAnUnreadableTableOrRegisterListIsSkippedNotFatal()
}//end class
