<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-3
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
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The totals and chart walks count their pairs together (one batch callback
 * call) before walking; a pair the batch leaves out is counted on its own.
 */
class MagicStatisticsHandlerBatchedCountsTest extends TestCase {

	/**
	 * The handler under test.
	 *
	 * @var MagicStatisticsHandler
	 */
	private MagicStatisticsHandler $handler;

	/**
	 * Keys of each batch call.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $batches = [];

	/**
	 * The batch answer, by key; a key not listed is left out.
	 *
	 * @var array<string, int>
	 */
	private array $batchAnswer = [];

	/**
	 * Pairs counted on their own, as "register:schema".
	 *
	 * @var array<int, string>
	 */
	private array $single = [];

	/**
	 * Whether the batch callback throws.
	 *
	 * @var boolean
	 */
	private bool $batchThrows = false;

	/**
	 * Register and schema reads made, as "kind:method".
	 *
	 * @var array<int, string>
	 */
	private array $reads = [];

	protected function setUp(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(function (int|string $id): Register {
			$this->reads[] = 'register:find';
			$register = new Register();
			$register->setId((int) $id);
			return $register;
		});
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('preloadUnfiltered')->willReturnCallback(function (): void {
			$this->reads[] = 'schema:preloadUnfiltered';
		});
		$registers->method('findMultipleOptimized')->willReturnCallback(function (): array {
			$this->reads[] = 'register:findMultipleOptimized';
			return [];
		});
		$schemas->method('find')->willReturnCallback(function (int|string $id): Schema {
			$this->reads[] = 'schema:find';
			$schema = new Schema();
			$schema->setId((int) $id);
			return $schema;
		});

		$this->handler = new MagicStatisticsHandler(
			sql: new MagicTableSql(db: $this->createMock(IDBConnection::class), config: $this->createMock(IConfig::class), logger: $logger),
			catalog: new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class)),
			dateTimeNormalizer: new DateTimeNormalizer($logger),
			schemaTypeConverter: new SchemaTypeConverter()
		);
		$this->handler->setCountCallback(function (array $query, Register $register, Schema $schema): int {
			$this->single[] = $register->getId() . ':' . $schema->getId();
			return 1;
		});
		$this->handler->setBatchCountCallback(function (array $tables): array {
			if ($this->batchThrows === true) {
				throw new \RuntimeException('batch failed');
			}

			$this->batches[] = array_keys($tables);
			foreach ($tables as $key => $table) {
				$this->assertInstanceOf(RegisterSchema::class, $table);
				$prefix = '';
				if (str_starts_with((string) $key, 'chart:') === true) {
					$prefix = 'chart:';
				}

				$this->assertSame($prefix . $table->register->getId() . ':' . $table->schema->getId(), (string) $key);
			}

			return array_intersect_key($this->batchAnswer, $tables);
		});

		$memo = new \ReflectionProperty(MagicStatisticsHandler::class, 'magicTablesCache');
		$memo->setValue($this->handler, ['openregister_table_1_10', 'openregister_table_1_11', 'openregister_table_2_10']);
	}

	public function testTheTotalsWalkCountsItsPairsInOneBatch(): void {
		$this->batchAnswer = ['1:10' => 5, '1:11' => 7, '2:10' => 0];

		$this->assertSame(12, $this->handler->getStatistics(new StatisticsScope())['total']);

		$this->assertSame([['1:10', '1:11', '2:10']], $this->batches);
		$this->assertSame([], $this->single, 'no pair counted on its own');
	}

	public function testAPairTheBatchLeavesOutIsCountedOnItsOwn(): void {
		$this->batchAnswer = ['1:10' => 5, '2:10' => 3];

		$this->assertSame(9, $this->handler->getStatistics(new StatisticsScope())['total']);

		$this->assertSame(['1:11'], $this->single);
	}

	public function testAFailedBatchLeavesEveryPairToItsOwnCount(): void {
		$this->batchThrows = true;

		$this->assertSame(3, $this->handler->getStatistics(new StatisticsScope())['total']);

		$this->assertSame(['1:10', '1:11', '2:10'], $this->single);
	}

	public function testASinglePairIsNotBatched(): void {
		$this->assertSame(1, $this->handler->getStatistics(new StatisticsScope(registerId: 2))['total']);

		$this->assertSame([], $this->batches);
		$this->assertSame(['2:10'], $this->single);
	}

	public function testInsideAWindowPairsAlreadyCountedAreNotBatchedAgain(): void {
		$this->batchAnswer = ['1:10' => 5, '1:11' => 7, '2:10' => 2];

		$this->handler->rememberPairCounts(function (): void {
			$this->handler->getStatistics(new StatisticsScope());
			$this->handler->getStatistics(new StatisticsScope(registerId: 1));
		});

		$this->assertSame([['1:10', '1:11', '2:10']], $this->batches, 'the register walk reuses the totals walk counts');
	}

	public function testInsideAWindowAWalkOfRememberedPairsReadsNoRegistersOrSchemas(): void {
		$this->batchAnswer = ['1:10' => 5, '1:11' => 7, '2:10' => 2];

		$totals = $this->handler->rememberPairCounts(function (): array {
			$all = $this->handler->getStatistics(new StatisticsScope())['total'];
			$readsAfterTotals = count($this->reads);
			$one = $this->handler->getStatistics(new StatisticsScope(registerId: 1))['total'];
			$pair = $this->handler->getStatistics(new StatisticsScope(registerId: 2, schemaId: 10))['total'];
			$this->assertCount($readsAfterTotals, $this->reads, 'the later walks read nothing');
			return [$all, $one, $pair];
		});

		$this->assertSame([14, 12, 2], $totals);
		$this->assertContains('schema:preloadUnfiltered', $this->reads, 'the first walk still preloads');
	}

	public function testBothChartsShareOneBatchInsideAWindow(): void {
		$this->batchAnswer = ['chart:1:10' => 5, 'chart:1:11' => 7, 'chart:2:10' => 2];

		[$byRegister, $bySchema] = $this->handler->rememberPairCounts(
			fn (): array => [$this->handler->getRegisterChartData(), $this->handler->getSchemaChartData()]
		);

		$this->assertSame(14, array_sum($byRegister['series']));
		$this->assertSame(14, array_sum($bySchema['series']));
		$this->assertSame([['chart:1:10', 'chart:1:11', 'chart:2:10']], $this->batches);
		$this->assertSame([], $this->single);
	}
}//end class
