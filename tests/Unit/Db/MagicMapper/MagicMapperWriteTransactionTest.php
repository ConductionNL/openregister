<?php

/**
 * MagicMapper inside the save's write transaction: the deferred event job waits for the commit, the insert runs in a savepoint.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Exception\ObjectExistsException;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCP\BackgroundJob\IJobList;
use OCP\DB\Exception as DbException;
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

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicColumnSql
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe
 * @uses   \OCA\OpenRegister\Db\MagicMapper\SearchFolding
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicTableCreator
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\SharedMasterDataHolders
 * @uses \OCA\OpenRegister\Db\MagicMapper\MultitenancySettings
 * @uses \OCA\OpenRegister\Db\MagicMapper\DefaultOrganisationLookup
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicTableHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRowWrite
 * @uses \OCA\OpenRegister\Service\Query\PropertyReadGuard
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowAccess
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowQueryApplier
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Event\ObjectCreatedEvent
 * @uses   \OCA\OpenRegister\Event\AbstractPreWriteObjectEvent
 * @uses \OCA\OpenRegister\Event\ObjectCreatingEvent
 * @uses \OCA\OpenRegister\Event\ObjectUpdatedEvent
 * @uses \OCA\OpenRegister\Service\Object\ObjectEventGate
 * @uses \OCA\OpenRegister\Service\AnonymousEvaluationContext
 * @uses \OCA\OpenRegister\Service\SystemOperationContext
 * @uses \OCA\OpenRegister\Service\WritePhaseProbe
 * @uses \OCA\OpenRegister\Event\ObjectUpdatingEvent
 * @uses \OCA\OpenRegister\Exception\HookStoppedException
 * @uses \OCA\OpenRegister\Exception\ObjectExistsException
 * @uses   \OCA\OpenRegister\Service\Rbac\RuleColumns
 * @uses   \OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings
 * @uses \OCA\OpenRegister\Service\Rbac\StoredRuleBlocks
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicObjectChange
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicTableSql
 * @uses \OCA\OpenRegister\Db\RegisterSchema
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Event\AbstractObjectEntityEvent
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowLookups
 * @uses \OCA\OpenRegister\Service\Search\SearchGrammar
 * @uses \OCA\OpenRegister\Service\WritePhase
 * @uses   \OCA\OpenRegister\Db\MagicMapper\ObjectEventDeferral
 * @uses \OCA\OpenRegister\Db\AfterCommitQueue
 * @uses \OCA\OpenRegister\Db\MagicMapper\ObjectEventDeferral
 * @uses \OCA\OpenRegister\Db\MagicMapper\EmptyTables
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacResolvers
 * @uses \OCA\OpenRegister\Service\Search\TextSearchConfiguration
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicDroppedProperties
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicPairEntities
 */
final class MagicMapperWriteTransactionTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/** @var list<string> */
	private array $log = [];

	/** @var list<object> */
	private array $dispatched = [];

	/** @var list<array<string, mixed>> */
	private array $jobs = [];

	private int $openTransactions = 0;

	protected function setUp(): void {
		parent::setUp();
		(new AfterCommitQueue())->reset();
	}

	protected function tearDown(): void {
		(new AfterCommitQueue())->reset();
		parent::tearDown();
	}

	private function connection(): IDBConnection&MockObject {
		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturnCallback(fn (): bool => $this->openTransactions > 0);
		$db->method('beginTransaction')->willReturnCallback(function (): void {
			$this->log[] = 'begin';
			$this->openTransactions++;
		});
		$db->method('commit')->willReturnCallback(function (): void {
			$this->log[] = 'commit';
			$this->openTransactions--;
		});
		$db->method('rollBack')->willReturnCallback(function (): void {
			$this->log[] = 'rollback';
			$this->openTransactions--;
		});
		return $db;
	}

	private function container(): ContainerInterface {
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(function (string $job, mixed $argument): void {
			$this->log[] = 'job';
			$this->jobs[] = $argument;
		});
		$services = [
			DateTimeNormalizerInterface::class => $this->createMock(DateTimeNormalizer::class),
			ConditionMatcher::class => $this->createMock(ConditionMatcher::class),
			SchemaTypeConverterInterface::class => $this->createMock(SchemaTypeConverter::class),
			IJobList::class => $jobList,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): ?object => ($services[$id] ?? null));
		return $container;
	}

	/**
	 * A mapper whose table write is faked and whose instance defers object events.
	 */
	private function deferringMapper(): MagicMapper&MockObject {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->dispatched[] = $event;
		});
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'defer_object_events' ? '1' : $default)
		);

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs(
				[
					$this->connection(),
					new MagicMapperLookups($this->createMock(SchemaMapper::class), $this->createMock(RegisterMapper::class), $this->container()),
					new MagicMapperIdentity($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(IUserManager::class)),
					new MagicMapperRuntime($this->createMock(IConfig::class), $appConfig, $events, $this->createMock(LoggerInterface::class)),
				]
			)
			->onlyMethods(['ensureTableForRegisterSchema', 'getTableNameForRegisterSchema', 'saveObjectToRegisterSchemaTable', 'findObjectInRegisterSchemaTable'])
			->getMock();
		$mapper->method('ensureTableForRegisterSchema')->willReturn(true);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_3_7');
		$mapper->method('findObjectInRegisterSchemaTable')->willReturn(null);
		$mapper->method('saveObjectToRegisterSchemaTable')->willReturnCallback(function (MagicRowWrite $write): string {
			$this->log[] = 'insert';
			$write->insertedId = 41;
			return self::UUID;
		});
		return $mapper;
	}

	private function insert(MagicMapper $mapper): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setRegister('3');
		$entity->setSchema('7');
		$entity->setObject(['status' => 'open']);
		$mapper->insert($entity, $register, $schema);
	}

	private function createdEvents(): array {
		return array_values(array_filter($this->dispatched, static fn (object $e): bool => $e instanceof ObjectCreatedEvent));
	}

	public function testOutsideAWriteTransactionTheDeferredJobIsQueuedAtOnce(): void {
		$this->insert($this->deferringMapper());

		$this->assertSame(['insert', 'job'], $this->log);
		$this->assertSame(self::UUID, $this->jobs[0]['uuid']);
		$this->assertSame([], $this->createdEvents());
	}

	public function testInsideAWriteTransactionTheDeferredJobWaitsForTheCommit(): void {
		$mapper = $this->deferringMapper();
		(new AfterCommitQueue())->open();
		$this->insert($mapper);
		$this->assertSame(['insert'], $this->log);

		(new AfterCommitQueue())->commit();

		$this->assertSame(['insert', 'job'], $this->log);
		$this->assertSame([], $this->createdEvents());
	}

	public function testARolledBackWriteQueuesNoJobAndAnnouncesNothing(): void {
		$mapper = $this->deferringMapper();
		(new AfterCommitQueue())->open();
		$this->insert($mapper);
		(new AfterCommitQueue())->rollBack();

		$this->assertSame(['insert'], $this->log);
		$this->assertSame([], $this->jobs);
		$this->assertSame([], $this->createdEvents());
	}

	/**
	 * A bare mapper on the faked connection whose INSERT statement throws the given error, or succeeds.
	 */
	private function insertingMapper(?\Throwable $failure): MagicMapper {
		$db = $this->connection();
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('insert')->willReturnSelf();
		$qb->method('setValue')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturn(':p');
		if ($failure !== null) {
			$qb->method('executeStatement')->willThrowException($failure);
		} else {
			$qb->method('executeStatement')->willReturnCallback(function (): int {
				$this->log[] = 'insert';
				return 1;
			});
		}

		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('lastInsertId')->willReturn(41);

		return new MagicMapper(
			$db,
			new MagicMapperLookups($this->createMock(SchemaMapper::class), $this->createMock(RegisterMapper::class), $this->container()),
			new MagicMapperIdentity($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(IUserManager::class)),
			new MagicMapperRuntime($this->createMock(IConfig::class), $this->createMock(IAppConfig::class), $this->createMock(IEventDispatcher::class), $this->createMock(LoggerInterface::class)),
		);
	}

	private function claimedWrite(): MagicRowWrite {
		$write = new MagicRowWrite(objectData: [], register: new Register(), schema: new Schema(), tableName: 'openregister_table_3_7');
		$write->uuid = self::UUID;
		$write->row = ['_uuid' => self::UUID];
		$write->failIfExists = true;
		return $write;
	}

	private function insertClaimedRow(MagicMapper $mapper, MagicRowWrite $write): string {
		$method = new \ReflectionMethod(MagicMapper::class, 'insertClaimedRow');
		return $method->invoke($mapper, $write);
	}

	public function testInsideATransactionTheInsertRunsInASavepoint(): void {
		$mapper = $this->insertingMapper(failure: null);
		$this->openTransactions = 1;
		$write = $this->claimedWrite();

		$this->assertSame(self::UUID, $this->insertClaimedRow($mapper, $write));
		$this->assertSame(['begin', 'insert', 'commit'], $this->log);
		$this->assertSame(41, $write->insertedId);
	}

	public function testALostInsertInsideATransactionRollsBackOnlyItsSavepoint(): void {
		$violation = $this->createMock(DbException::class);
		$violation->method('getReason')->willReturn(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION);
		$mapper = $this->insertingMapper(failure: $violation);
		$this->openTransactions = 1;

		try {
			$this->insertClaimedRow($mapper, $this->claimedWrite());
			$this->fail('A claimed identifier that is taken must be refused.');
		} catch (ObjectExistsException $e) {
			$this->assertSame(self::UUID, $e->getUuid());
		}

		$this->assertSame(['begin', 'rollback'], $this->log);
		$this->assertSame(1, $this->openTransactions);
	}

	public function testOutsideATransactionTheInsertOpensNoSavepoint(): void {
		$mapper = $this->insertingMapper(failure: null);

		$this->insertClaimedRow($mapper, $this->claimedWrite());

		$this->assertSame(['insert'], $this->log);
	}
}//end class
