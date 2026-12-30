<?php

/**
 * Edge cases of EnsureTaskKeyUniqueIndex: its name, a table without the column,
 * a failing count and the default apply().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use Doctrine\DBAL\Schema\AbstractSchemaManager;
use OC\DB\Connection;
use OC\DB\ConnectionAdapter;
use OCA\OpenRegister\Repair\EnsureTaskKeyUniqueIndex;
use OCA\OpenRegister\Repair\Support\RepairStore;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Schema\ITable;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;

/**
 * The step's name, the missing-column skip, the failure path and the null-safe apply().
 */
#[CoversClass(\OCA\OpenRegister\Repair\EnsureTaskKeyUniqueIndex::class)]
#[UsesClass(\OCA\OpenRegister\Migration\Version1Date20261024120000::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\RepairStore::class)]
class EnsureTaskKeyUniqueIndexEdgeTest extends TestCase {

	/**
	 * A connection with the tasks table present.
	 *
	 * @return IDBConnection
	 */
	private function db(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturn(true);
		return $db;
	}//end db()

	/**
	 * An app config that has not recorded the step as done.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturn(false);
		return $config;
	}//end appConfig()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepHasAName(): void {
		$step = new EnsureTaskKeyUniqueIndex(store: new RepairStore(db: $this->db(), config: $this->appConfig()), logger: new NullLogger());

		self::assertSame('Make the task key unique once no two tasks share one', $step->getName());
	}//end testTheStepHasAName()

	/**
	 * A tasks table without task_key gets no index and the step is not recorded as done.
	 *
	 * @return void
	 */
	public function testATableWithoutTheColumnIsLeftAlone(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasColumn')->with('task_key')->willReturn(false);
		$table->expects($this->never())->method('addUniqueIndex');
		$wrapper = $this->createStub(ISchemaWrapper::class);
		$wrapper->method('getTable')->willReturn($table);

		$config = $this->appConfig();
		$config->expects($this->never())->method('setValueBool');

		$step = new class($this->db(), $config, $wrapper) extends EnsureTaskKeyUniqueIndex {
			public function __construct(IDBConnection $db, IAppConfig $appConfig, private readonly ISchemaWrapper $wrapper) {
				parent::__construct(store: new RepairStore(db: $db, config: $appConfig), logger: new NullLogger());
			}

			protected function sharedKeys(): int {
				return 0;
			}

			protected function schema(): ISchemaWrapper {
				return $this->wrapper;
			}
		};

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->never())->method('warning');
		$step->run($output);
	}//end testATableWithoutTheColumnIsLeftAlone()

	/**
	 * A count query that fails is logged and reported as a warning; nothing is recorded.
	 *
	 * @return void
	 */
	public function testAFailingCountIsLoggedAndReported(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$func = $this->createMock(IFunctionBuilder::class);
		$qb   = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'groupBy', 'having'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('func')->willReturn($func);
		$qb->method('executeQuery')->willThrowException(new RuntimeException('db down'));

		$db = $this->db();
		$db->method('getQueryBuilder')->willReturn($qb);

		$config = $this->appConfig();
		$config->expects($this->never())->method('setValueBool');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[EnsureTaskKeyUniqueIndex] the task key index could not be added',
			['exception' => 'db down']
		);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('task_key unique index not added: db down');

		(new EnsureTaskKeyUniqueIndex(store: new RepairStore(db: $db, config: $config), logger: $logger))->run($output);
	}//end testAFailingCountIsLoggedAndReported()

	/**
	 * apply() before any schema was read is a no-op.
	 *
	 * @return void
	 */
	public function testApplyWithoutASchemaChangeDoesNothing(): void {
		$db = $this->db();
		$db->expects($this->never())->method('migrateToSchema');
		$step = new EnsureTaskKeyUniqueIndex(store: new RepairStore(db: $db, config: $this->appConfig()), logger: new NullLogger());

		$result = (new ReflectionMethod($step, 'apply'))->invoke($step);

		self::assertNull($result);
	}//end testApplyWithoutASchemaChangeDoesNothing()

	/**
	 * Without the tasks table nothing is counted, changed or recorded.
	 *
	 * @return void
	 */
	public function testAMissingTableIsLeftAlone(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturn(false);
		$db->expects($this->never())->method('getQueryBuilder');
		$config = $this->appConfig();
		$config->expects($this->never())->method('setValueBool');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');
		$output->expects($this->never())->method('info');

		(new EnsureTaskKeyUniqueIndex(store: new RepairStore(db: $db, config: $config), logger: new NullLogger()))->run($output);
	}//end testAMissingTableIsLeftAlone()
	/**
	 * The targeted schema is read through Nextcloud's own connection behind the injected adapter.
	 *
	 * @return void
	 */
	public function testTheSchemaIsReadThroughTheAdaptersOwnConnection(): void {
		$connection = $this->createMock(Connection::class);
		$connection->expects($this->once())->method('createSchemaManager')
			->willReturn($this->createStub(AbstractSchemaManager::class));
		$db = $this->createMock(ConnectionAdapter::class);
		$db->expects($this->once())->method('getInner')->willReturn($connection);
		$step = new EnsureTaskKeyUniqueIndex(store: new RepairStore(db: $db, config: $this->appConfig()), logger: new NullLogger());

		$wrapper = (new ReflectionMethod($step, 'schema'))->invoke($step);

		self::assertInstanceOf(ISchemaWrapper::class, $wrapper);
	}//end testTheSchemaIsReadThroughTheAdaptersOwnConnection()

	/**
	 * A connection that is not Nextcloud's own or its adapter is refused, so run() reports it.
	 *
	 * @return void
	 */
	public function testAConnectionThatIsNotNextcloudsAdapterIsRefused(): void {
		$step = new EnsureTaskKeyUniqueIndex(store: new RepairStore(db: $this->db(), config: $this->appConfig()), logger: new NullLogger());

		$this->expectException(\TypeError::class);

		(new ReflectionMethod($step, 'schema'))->invoke($step);
	}//end testAConnectionThatIsNotNextcloudsAdapterIsRefused()
}//end class
