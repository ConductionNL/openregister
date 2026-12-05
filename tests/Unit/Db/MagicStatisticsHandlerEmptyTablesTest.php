<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-dashboard-counts-skip-empty-tables/tasks.md#task-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A walk's tables without any row count 0 without a filtered count being
 * built or run; the other tables are counted as before.
 */
class MagicStatisticsHandlerEmptyTablesTest extends TestCase {

	/**
	 * Rows per table; null makes the probe statement fail.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $rows = [
		'openregister_table_1_10' => 0,
		'openregister_table_1_11' => 3,
		'openregister_table_2_10' => 0,
		'openregister_table_2_11' => 5,
	];

	/**
	 * Rows per table as the database catalogue estimates them.
	 *
	 * @var array<string, int>
	 */
	private array $estimate = [
		'openregister_table_1_10' => 0,
		'openregister_table_1_11' => 3,
		'openregister_table_2_10' => 0,
		'openregister_table_2_11' => 5,
	];

	/**
	 * Probe statements run.
	 *
	 * @var array<int, string>
	 */
	private array $probes = [];

	/**
	 * Keys of each batch call.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $batches = [];

	/**
	 * Pairs counted on their own.
	 *
	 * @var array<int, string>
	 */
	private array $single = [];

	/**
	 * Schema ids read with find() or preloaded.
	 *
	 * @var array<int, int>
	 */
	private array $schemaReads = [];

	private function handler(): MagicStatisticsHandler {
		$logger = $this->createMock(LoggerInterface::class);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(function (int|string $id): Register {
			$register = new Register();
			$register->setId((int) $id);
			$register->setTitle('R' . $id);
			return $register;
		});
		$registers->method('findMultipleOptimized')->willReturn([]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('preloadUnfiltered')->willReturnCallback(function (array $ids): void {
			array_push($this->schemaReads, ...array_map('intval', $ids));
		});
		$schemas->method('find')->willReturnCallback(function (int|string $id): Schema {
			$this->schemaReads[] = (int) $id;
			$schema = new Schema();
			$schema->setId((int) $id);
			$schema->setTitle('S' . $id);
			return $schema;
		});

		$handler = new MagicStatisticsHandler(
			sql: new MagicTableSql(db: $this->db(), config: $this->createMock(IConfig::class), logger: $logger),
			catalog: new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)),
			dateTimeNormalizer: new DateTimeNormalizer($logger),
			schemaTypeConverter: new SchemaTypeConverter()
		);
		$handler->setCountCallback(function (array $query, Register $register, Schema $schema): int {
			$this->single[] = $register->getId() . ':' . $schema->getId();
			return 0;
		});
		$handler->setBatchCountCallback(function (array $tables): array {
			$this->batches[] = array_keys($tables);
			$counts = [];
			foreach (array_keys($tables) as $key) {
				// The filtered count of a table with rows: one fewer than its rows.
				$counts[$key] = 2;
			}

			return $counts;
		});

		$memo = new \ReflectionProperty(MagicStatisticsHandler::class, 'magicTablesCache');
		$memo->setValue($handler, ['openregister_table_1_10', 'openregister_table_1_11', 'openregister_table_2_10', 'openregister_table_2_11']);
		return $handler;
	}

	public function testTheTotalsWalkCountsOnlyTablesWithRows(): void {
		$total = $this->handler()->getStatistics(new StatisticsScope())['total'];

		$this->assertSame(4, $total, 'two tables with rows count 2 each, the empty ones 0');
		$this->assertSame([['1:11', '2:11']], $this->batches, 'only tables with rows are counted with their filters');
		$this->assertSame([], $this->single);
		$this->assertCount(1, $this->probes);
	}

	/**
	 * @spec openspec/changes/dashboard-totals-read-only-counted-schemas/tasks.md#task-1
	 */
	public function testTheTotalsWalkReadsOnlyTheSchemasOfTablesWithRows(): void {
		$this->handler()->getStatistics(new StatisticsScope());

		$this->assertSame([11], array_values(array_unique($this->schemaReads)), 'schema 10 has only empty tables, so it is never read');
	}

	/**
	 * @spec openspec/changes/dashboard-totals-read-only-counted-schemas/tasks.md#task-1
	 */
	public function testAFailedProbeStillReadsEverySchemaItCounts(): void {
		$this->rows = null;
		$this->handler()->getStatistics(new StatisticsScope());

		$this->assertSame([10, 11], array_values(array_unique($this->schemaReads)));
	}

	public function testAChartStillNamesAnEmptyTableWithZero(): void {
		$chart = $this->handler()->getSchemaChartData();

		$this->assertSame(['S10', 'S11'], $chart['labels']);
		$this->assertSame([0, 4], $chart['series']);
		$this->assertSame([['chart:1:11', 'chart:2:11']], $this->batches);
	}

	public function testInsideAWindowTheTablesAreProbedOnce(): void {
		$handler = $this->handler();
		[$total, $chart] = $handler->rememberPairCounts(fn (): array => [
			$handler->getStatistics(new StatisticsScope())['total'],
			$handler->getRegisterChartData(),
		]);

		$this->assertSame(4, $total);
		$this->assertSame([2, 2], $chart['series']);
		$this->assertCount(1, $this->probes, 'the chart walk reuses the totals walk probe');
	}

	public function testOnlyTablesEstimatedEmptyAreProbed(): void {
		$this->estimate['openregister_table_2_10'] = 4;

		$this->assertSame(6, $this->handler()->getStatistics(new StatisticsScope())['total'], 'a stale estimate only costs the filtered count');
		$this->assertSame([['1:11', '2:10', '2:11']], $this->batches);
		$this->assertStringNotContainsString('openregister_table_2_10', $this->probes[0]);
		$this->assertStringNotContainsString('openregister_table_1_11', $this->probes[0]);
	}

	public function testAWalkOverTablesEstimatedFullRunsNoProbe(): void {
		$this->estimate = array_map(static fn (int $rows): int => 1, $this->estimate);

		$this->assertSame(8, $this->handler()->getStatistics(new StatisticsScope())['total']);
		$this->assertSame([], $this->probes);
		$this->assertSame([['1:10', '1:11', '2:10', '2:11']], $this->batches);
	}

	public function testAnEstimateOfZeroForATableWithRowsIsCorrectedByTheProbe(): void {
		$this->estimate = array_map(static fn (int $rows): int => 0, $this->estimate);

		$this->assertSame(4, $this->handler()->getStatistics(new StatisticsScope())['total']);
		$this->assertSame([['1:11', '2:11']], $this->batches);
	}

	public function testAFailedProbeCountsEveryTableAsBefore(): void {
		$this->rows = null;
		$handler = $this->handler();

		$this->assertSame(8, $handler->getStatistics(new StatisticsScope())['total']);
		$this->assertSame([['1:10', '1:11', '2:10', '2:11']], $this->batches);
	}

	private function db(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(function (): IQueryBuilder {
			$table = '';
			$query = $this->createMock(IQueryBuilder::class);
			$query->method('createFunction')->willReturn($this->createMock(IQueryFunction::class));
			$query->method('selectAlias')->willReturnSelf();
			$query->method('from')->willReturnCallback(function (string $name) use ($query, &$table): IQueryBuilder {
				$table = $name;
				return $query;
			});
			$query->method('getSQL')->willReturnCallback(function () use (&$table): string {
				return 'SELECT COUNT(*) AS `count` FROM `oc_' . $table . '`';
			});
			$query->method('getParameters')->willReturn([]);
			$query->method('getParameterTypes')->willReturn([]);
			return $query;
		});
		$db->method('executeQuery')->willReturnCallback(function (string $sql): IResult {
			$result = $this->createMock(IResult::class);
			if (str_contains($sql, 'information_schema') === true) {
				$estimated = array_keys(array_filter($this->estimate, static fn (int $rows): bool => $rows === 0));
				$result->method('fetchAll')->willReturn(array_map(static fn (string $t): array => ['table_name' => 'oc_' . $t], $estimated));
				return $result;
			}

			$this->probes[] = $sql;
			if ($this->rows === null) {
				throw new \RuntimeException('statement failed');
			}

			$pattern = '/SELECT (\d+) AS pair_index, c\d+\.\* FROM \(SELECT COUNT\(\*\) AS `count` FROM `oc_([a-z0-9_]+)`\)/';
			preg_match_all($pattern, $sql, $parts, PREG_SET_ORDER);
			$answer = [];
			foreach ($parts as [, $index, $table]) {
				$answer[] = ['pair_index' => (int) $index, 'count' => (string) $this->rows[$table]];
			}

			$result->method('fetchAll')->willReturn($answer);
			return $result;
		});
		return $db;
	}
}//end class
