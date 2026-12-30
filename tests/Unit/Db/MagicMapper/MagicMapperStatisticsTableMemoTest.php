<?php

/**
 * Unit tests for the magic-table existence memo a statistics walk fills.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\SettingsService;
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

/**
 * The statistics walk hands the magic tables it listed from information_schema
 * to the mapper before counting, so counting a listed table probes nothing.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
 */
class MagicMapperStatisticsTableMemoTest extends TestCase {

	/**
	 * The database double.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The schema mapper double.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * The register mapper double.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper&MockObject $registerMapper;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	public function testACountRemembersTheListedTablesAsExisting(): void {
		$mapper = $this->makeMapper();
		$handler = (new \ReflectionProperty(MagicMapper::class, 'statisticsHandler'))->getValue($mapper);
		$listed = ['openregister_table_1_10', 'openregister_table_2_10'];
		(new \ReflectionProperty(MagicStatisticsHandler::class, 'magicTablesCache'))->setValue($handler, $listed);
		$callback = (new \ReflectionProperty(MagicStatisticsHandler::class, 'countCallback'))->getValue($handler);

		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(10);
		try {
			$callback([], $register, $schema);
		} catch (\Throwable $e) {
			// The count itself needs a database; only the memo is under test.
		}

		$memo = (new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->tableExists;
		$this->assertSame(array_fill_keys($listed, true), array_intersect_key($memo, array_flip($listed)));
		$this->assertTrue($mapper->checkTableExistsInDatabase('openregister_table_2_10'), 'a listed table is known to exist without a query');
	}

	public function testNothingListedRemembersNothing(): void {
		$mapper = $this->makeMapper();
		$handler = (new \ReflectionProperty(MagicMapper::class, 'statisticsHandler'))->getValue($mapper);
		$callback = (new \ReflectionProperty(MagicStatisticsHandler::class, 'countCallback'))->getValue($handler);

		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(10);
		try {
			$callback([], $register, $schema);
		} catch (\Throwable $e) {
			// The count itself needs a database; only the memo is under test.
		}

		$memo = (new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->tableExists;
		$this->assertArrayNotHasKey('openregister_table_2_10', $memo);
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testTheListedTablesAreCopiedOncePerChangeOfTheList(): void {
		$mapper = $this->makeMapper();
		$handler = (new \ReflectionProperty(MagicMapper::class, 'statisticsHandler'))->getValue($mapper);
		$tables = new \ReflectionProperty(MagicStatisticsHandler::class, 'magicTablesCache');
		$tables->setValue($handler, ['openregister_table_1_10']);
		$callback = (new \ReflectionProperty(MagicStatisticsHandler::class, 'countCallback'))->getValue($handler);
		$memo = (new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper);
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(10);
		$count = static function () use ($callback, $register, $schema): void {
			try {
				$callback([], $register, $schema);
			} catch (\Throwable $e) {
				// The count itself needs a database; only the memo is under test.
			}
		};

		$count();
		$memo->tableExists = [];
		$count();
		$this->assertSame(
			[],
			array_intersect_key($memo->tableExists, ['openregister_table_1_10' => true]),
			'the same list is not copied again for the next count'
		);

		$tables->setValue($handler, ['openregister_table_1_10', 'openregister_table_2_10']);
		$count();
		$this->assertTrue($memo->tableExists['openregister_table_2_10'] ?? false, 'a changed list is copied');
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testABatchCountsATableWithoutATableOrMagicMappingAsZero(): void {
		MagicMapper::clearAllStaticCaches();
		$mapper = $this->makeMapper();
		(new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->tableExists = (['openregister_table_1_10' => false]);
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(10);
		$this->db->expects($this->never())->method('executeQuery');

		$this->assertSame(['k' => 0], $mapper->countManyIn(['k' => new \OCA\OpenRegister\Db\RegisterSchema(register: $register, schema: $schema)]));
	}

	/**
	 * An existing table's count query is built by the search handler and sent in the batch;
	 * a table whose query cannot be built is left out for the caller to count.
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testABatchSendsTheBuiltCountsTogetherAndLeavesOutAFailedOne(): void {
		MagicMapper::clearAllStaticCaches();
		$mapper = $this->makeMapper();
		(new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->tableExists = (['openregister_table_1_10' => true, 'openregister_table_1_11' => true, 'openregister_table_1_12' => false]
		);
		$built = [];
		$handler = $this->createMock(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class);
		$handler->method('countQueryBuilder')->willReturnCallback(
			function (array $query, \OCA\OpenRegister\Db\MagicMapper\TableSearch $tableSearch) use (&$built): \OCP\DB\QueryBuilder\IQueryBuilder {
				$built[] = [$query, $tableSearch->tableName];
				if ($tableSearch->tableName === 'openregister_table_1_11') {
					throw new \Exception('query not built');
				}

				$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
				$qb->method('getSQL')->willReturn('SELECT COUNT(*) AS count FROM `oc_'.$tableSearch->tableName.'` WHERE x = :dcValue1');
				$qb->method('getParameters')->willReturn(['dcValue1' => 'v']);
				$qb->method('getParameterTypes')->willReturn([]);
				return $qb;
			}
		);
		(new \ReflectionProperty(MagicMapper::class, 'searchHandler'))->setValue($mapper, $handler);
		$sent = [];
		$result = $this->createMock(\OCP\DB\IResult::class);
		$result->method('fetchAll')->willReturn([['pair_index' => 0, 'count' => '7']]);
		$this->db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params) use (&$sent, $result): \OCP\DB\IResult {
				$sent[] = [$sql, $params];
				return $result;
			}
		);

		$counts = $mapper->countManyIn(
			[
				'a' => $this->pair(10),
				'b' => $this->pair(11),
				'c' => $this->pair(12),
			]
		);

		$this->assertSame(['c' => 0, 'a' => 7], $counts, 'b is left to the caller');
		$this->assertSame(
			[[['_count' => true], 'openregister_table_1_10'], [['_count' => true], 'openregister_table_1_11']],
			$built,
			'a table without a table is not asked'
		);
		$this->assertCount(1, $sent, 'one statement for the batch');
		$this->assertSame(['u0_dcValue1' => 'v'], $sent[0][1]);
	}

	/**
	 * Nothing to batch sends nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyBatchSendsNothing(): void {
		MagicMapper::clearAllStaticCaches();
		$this->db->expects($this->never())->method('executeQuery');

		$this->assertSame([], $this->makeMapper()->countManyIn([]));
	}

	/**
	 * A register+schema pair of register 1.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return \OCA\OpenRegister\Db\RegisterSchema
	 */
	private function pair(int $schemaId): \OCA\OpenRegister\Db\RegisterSchema {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId($schemaId);

		return new \OCA\OpenRegister\Db\RegisterSchema(register: $register, schema: $schema);
	}

	private function makeMapper(): MagicMapper {
		return new MagicMapper(
			$this->db,
			new MagicMapperLookups(
				$this->schemaMapper,
				$this->registerMapper,
				$this->makeContainer()
			),
			new MagicMapperIdentity(
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class),
				$this->createMock(IUserManager::class)
			),
			new MagicMapperRuntime(
				$this->createMock(IConfig::class),
				$this->createMock(IAppConfig::class),
				$this->createMock(IEventDispatcher::class),
				$this->logger
			)
		);
	}//end makeMapper()

	/**
	 * Build a DI container resolving the collaborators MagicMapper lazily fetches.
	 *
	 * @return ContainerInterface&MockObject
	 */
	private function makeContainer(): ContainerInterface {
		$dateTimeNormalizer = $this->createMock(DateTimeNormalizer::class);
		$conditionMatcher = $this->createMock(\OCA\OpenRegister\Service\ConditionMatcher::class);
		$schemaTypeConverter = $this->createMock(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($dateTimeNormalizer, $conditionMatcher, $schemaTypeConverter) {
				if ($id === DateTimeNormalizerInterface::class) {
					return $dateTimeNormalizer;
				}
				if ($id === \OCA\OpenRegister\Service\ConditionMatcher::class) {
					return $conditionMatcher;
				}
				if ($id === \OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface::class) {
					return $schemaTypeConverter;
				}
				return null;
			}
		);
		return $container;
	}//end makeContainer()
}//end class
