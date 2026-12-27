<?php

/**
 * Phase-0 regression: MagicMapper soft-deleted listing + restore.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\BuildsObjectSlugHandler;
use OCA\OpenRegister\Db\MagicMapper;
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
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCP\DB\IResult;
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
 * Locks two Phase-0 fixes:
 *
 *  - findDeletedAcross() scans EVERY magic table for `_deleted`
 *    rows and merges them newest-first by the RAW `_updated` value, then
 *    paginates — replacing the broken register/schema-less search path that
 *    always returned an empty list.
 *  - restoreObject() refuses to restore (throws) when the owning register/
 *    schema context cannot be resolved, instead of silently issuing an UPDATE
 *    against an unknown table.
 */
class MagicMapperDeletedRestoreTest extends TestCase {
	use BuildsObjectSlugHandler;


	private IDBConnection&MockObject $db;

	private SchemaMapper&MockObject $schemaMapper;

	private RegisterMapper&MockObject $registerMapper;

	private LoggerInterface&MockObject $logger;

	private IUserSession&MockObject $userSession;

	private IGroupManager&MockObject $groupManager;

	/** The slug handler the container hands out; null = a stand-in that changes nothing. */
	private ?ObjectSlugHandler $slugHandler = null;

	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
	}//end setUp()

	/**
	 * Build a MagicMapper with the shared mock dependencies.
	 *
	 * @return MagicMapper
	 */
	private function makeMapper(): MagicMapper {
		$container = $this->makeContainer();

		return new MagicMapper(
			$this->db,
			new MagicMapperLookups(
				$this->schemaMapper,
				$this->registerMapper,
				$container
			),
			new MagicMapperIdentity(
				$this->userSession,
				$this->groupManager,
				$this->createMock(IUserManager::class)
			),
			new MagicMapperRuntime(
				$this->systemDefaults(),
				$this->createMock(IAppConfig::class),
				$this->createMock(IEventDispatcher::class),
				$this->logger
			)
		);
	}//end makeMapper()

	/**
	 * Build a DI container that resolves the lazily-fetched collaborators
	 * MagicMapper pulls during construction (DateTimeNormalizer, ConditionMatcher,
	 * SchemaTypeConverter), matching the production container contract.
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
				if ($id === \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugTargetInterface::class) {
					return ($this->slugHandler ?? $this->standInSlugHandler());
				}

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

	/**
	 * A slug handler that keeps every slug as it is.
	 *
	 * @return ObjectSlugHandler&MockObject
	 */
	private function standInSlugHandler(): ObjectSlugHandler {
		$handler = $this->createMock(ObjectSlugHandler::class);
		$handler->method('slugForRestore')->willReturnCallback(
			static fn (ObjectEntity $entity): ?string => $entity->getSlug()
		);
		return $handler;
	}//end standInSlugHandler()

	/**
	 * Build an IResult mock returning the given fetchAll() payload.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows to return.
	 *
	 * @return IResult&MockObject
	 */
	private function resultReturning(array $rows): IResult {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		return $result;
	}//end resultReturning()

	// -------------------------------------------------------------------------
	// findDeletedAcross()
	// -------------------------------------------------------------------------

	public function testFindDeletedMergesAllTablesNewestFirst(): void {
		$mapper = $this->makeMapper();

		// discoverMagicTables() uses db->prepare(...)->execute(...)->fetchAll().
		$discoverStmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
		$discoverResult = $this->resultReturning(
			[
				['table_name' => 'oc_openregister_table_1_1'],
				['table_name' => 'oc_openregister_table_1_2'],
			]
		);
		$discoverStmt->method('execute')->willReturn($discoverResult);
		$this->db->method('prepare')->willReturn($discoverStmt);

		// Per-table deleted-row queries go through getQueryBuilder().
		// Table 1_1 holds the OLDER deleted row, 1_2 the NEWER one.
		$qb1 = $this->makeSelectQbReturning(
			[
				['_uuid' => 'older', '_updated' => '2024-01-01T00:00:00Z', '_deleted' => '2024-01-02T00:00:00Z'],
			]
		);
		$qb2 = $this->makeSelectQbReturning(
			[
				['_uuid' => 'newer', '_updated' => '2024-06-01T00:00:00Z', '_deleted' => '2024-06-02T00:00:00Z'],
			]
		);
		$this->db->method('getQueryBuilder')->willReturnOnConsecutiveCalls($qb1, $qb2);

		// rowToObjectEntity calls schemaMapper->find(); let it throw (caught).
		$this->schemaMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no schema'));

		// Unscoped (an admin or system caller): this test is about the merge.
		$found = $mapper->findDeletedAcross(page: new ListQuery(limit: ListQuery::UNBOUNDED), _rbac: false, _multitenancy: false);

		$this->assertCount(2, $found);
		$this->assertContainsOnlyInstancesOf(ObjectEntity::class, $found);
		// Newest-first by the RAW _updated value: 'newer' before 'older'.
		$this->assertSame('newer', $found[0]->getUuid());
		$this->assertSame('older', $found[1]->getUuid());
	}//end testFindDeletedMergesAllTablesNewestFirst()

	/**
	 * A table whose deleted-row query fails is skipped; the other tables still answer.
	 *
	 * @return void
	 */
	public function testFindDeletedSkipsATableWhoseQueryFails(): void {
		$mapper = $this->makeMapper();

		$discoverStmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
		$discoverStmt->method('execute')->willReturn(
			$this->resultReturning(
				[
					['table_name' => 'oc_openregister_table_1_1'],
					['table_name' => 'oc_openregister_table_1_2'],
				]
			)
		);
		$this->db->method('prepare')->willReturn($discoverStmt);

		$broken = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$expr->method('isNotNull')->willReturn('cond');
		$broken->method('expr')->willReturn($expr);
		foreach (['select', 'from', 'where', 'orderBy', 'andWhere'] as $chain) {
			$broken->method($chain)->willReturnSelf();
		}

		$broken->method('executeQuery')->willThrowException(new \RuntimeException('relation is being rewritten'));
		$healthy = $this->makeSelectQbReturning(
			[
				['_uuid' => 'survivor', '_updated' => '2024-06-01T00:00:00Z', '_deleted' => '2024-06-02T00:00:00Z'],
			]
		);
		$this->db->method('getQueryBuilder')->willReturnOnConsecutiveCalls($broken, $healthy);
		$this->schemaMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no schema'));

		$found = $mapper->findDeletedAcross(page: new ListQuery(limit: ListQuery::UNBOUNDED), _rbac: false, _multitenancy: false);

		$this->assertCount(1, $found);
		$this->assertSame('survivor', $found[0]->getUuid());
	}//end testFindDeletedSkipsATableWhoseQueryFails()

	public function testFindDeletedAppliesPaginationAfterMerge(): void {
		$mapper = $this->makeMapper();

		$discoverStmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
		$discoverResult = $this->resultReturning([['table_name' => 'oc_openregister_table_1_1']]);
		$discoverStmt->method('execute')->willReturn($discoverResult);
		$this->db->method('prepare')->willReturn($discoverStmt);

		$qb = $this->makeSelectQbReturning(
			[
				['_uuid' => 'a', '_updated' => '2024-03-01T00:00:00Z', '_deleted' => '2024-03-02T00:00:00Z'],
				['_uuid' => 'b', '_updated' => '2024-02-01T00:00:00Z', '_deleted' => '2024-02-02T00:00:00Z'],
				['_uuid' => 'c', '_updated' => '2024-01-01T00:00:00Z', '_deleted' => '2024-01-02T00:00:00Z'],
			]
		);
		$this->db->method('getQueryBuilder')->willReturn($qb);

		$this->schemaMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no schema'));

		// offset 1, limit 1 over the newest-first set [a, b, c] -> [b].
		$found = $mapper->findDeletedAcross(page: new ListQuery(limit: 1, offset: 1), _rbac: false, _multitenancy: false);

		$this->assertCount(1, $found);
		$this->assertSame('b', $found[0]->getUuid());
	}//end testFindDeletedAppliesPaginationAfterMerge()

	/**
	 * One walk answers the page and the total: the total counts every deleted object the walk found, not the page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-trash-list-reads-its-page-and-its-total-in-one-walk
	 */
	public function testThePageAndItsTotalComeFromOneWalk(): void {
		$mapper = $this->makeMapper();

		$discoverStmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
		$discoverStmt->method('execute')->willReturn($this->resultReturning([['table_name' => 'oc_openregister_table_1_1']]));
		$this->db->method('prepare')->willReturn($discoverStmt);

		$qb = $this->makeSelectQbReturning(
			[
				['_uuid' => 'a', '_updated' => '2024-03-01T00:00:00Z', '_deleted' => '2024-03-02T00:00:00Z'],
				['_uuid' => 'b', '_updated' => '2024-02-01T00:00:00Z', '_deleted' => '2024-02-02T00:00:00Z'],
				['_uuid' => 'c', '_updated' => '2024-01-01T00:00:00Z', '_deleted' => '2024-01-02T00:00:00Z'],
			]
		);
		// One table, read once: the total is not a second walk.
		$this->db->expects($this->once())->method('getQueryBuilder')->willReturn($qb);

		$this->schemaMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no schema'));

		$page = $mapper->findDeletedPageAcrossAllMagicTables(page: new ListQuery(limit: 1, offset: 1), access: ['rbac' => false, 'multitenancy' => false]);

		$this->assertSame(3, $page['total']);
		$this->assertCount(1, $page['objects']);
		$this->assertSame('b', $page['objects'][0]->getUuid());
	}//end testThePageAndItsTotalComeFromOneWalk()

	/**
	 * Without a limit the page is the whole bin and the total its size, as the list and the count answer apart.
	 *
	 * @return void
	 */
	public function testAnUnboundedPageIsTheWholeBinAndItsTotal(): void {
		$mapper = $this->makeMapper();

		$discoverStmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
		$discoverStmt->method('execute')->willReturn(
			$this->resultReturning([['table_name' => 'oc_openregister_table_1_1'], ['table_name' => 'oc_openregister_table_1_2']])
		);
		$this->db->method('prepare')->willReturn($discoverStmt);
		$this->db->method('getQueryBuilder')->willReturnOnConsecutiveCalls(
			$this->makeSelectQbReturning([['_uuid' => 'older', '_updated' => '2024-01-01T00:00:00Z', '_deleted' => '2024-01-02T00:00:00Z']]),
			$this->makeSelectQbReturning([['_uuid' => 'newer', '_updated' => '2024-06-01T00:00:00Z', '_deleted' => '2024-06-02T00:00:00Z']])
		);
		$this->schemaMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no schema'));

		$page = $mapper->findDeletedPageAcrossAllMagicTables(page: new ListQuery(limit: ListQuery::UNBOUNDED), access: ['rbac' => false, 'multitenancy' => false]);

		$this->assertSame(2, $page['total']);
		$this->assertSame(['newer', 'older'], array_map(static fn (ObjectEntity $o): string => (string) $o->getUuid(), $page['objects']));
	}//end testAnUnboundedPageIsTheWholeBinAndItsTotal()

	/**
	 * Build a SELECT QueryBuilder mock whose executeQuery()->fetchAll()
	 * returns the given rows; chainable methods return $this.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows to return.
	 *
	 * @return IQueryBuilder&MockObject
	 */
	private function makeSelectQbReturning(array $rows): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$expr->method('isNotNull')->willReturn('cond');
		$qb->method('expr')->willReturn($expr);
		foreach (['select', 'from', 'where', 'orderBy', 'andWhere'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('executeQuery')->willReturn($this->resultReturning($rows));
		return $qb;
	}//end makeSelectQbReturning()

	/**
	 * Point table discovery at one magic table, register 1 schema 1.
	 *
	 * @return void
	 */
	private function discoverOneTable(): void {
		$discoverStmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
		$discoverStmt->method('execute')->willReturn($this->resultReturning([['table_name' => 'oc_openregister_table_1_1']]));
		$this->db->method('prepare')->willReturn($discoverStmt);
	}//end discoverOneTable()

	/**
	 * A scoped scan skips a table whose schema cannot be resolved (openregister#4078).
	 *
	 * Whether the caller may read such a table cannot be answered, so the
	 * answer is no. Before the fix every trashed row of every table was
	 * returned to any signed-in caller.
	 *
	 * @return void
	 */
	public function testScopedScanSkipsATableWhoseSchemaCannotBeResolved(): void {
		$mapper = $this->makeMapper();
		$this->discoverOneTable();

		$qb = $this->makeSelectQbReturning(
			[
				['_uuid' => 'someone-elses', '_updated' => '2024-03-01T00:00:00Z', '_deleted' => '2024-03-02T00:00:00Z'],
			]
		);
		$this->db->method('getQueryBuilder')->willReturn($qb);
		$this->schemaMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no schema'));

		$this->assertSame([], $mapper->findDeletedAcross(page: new ListQuery(limit: ListQuery::UNBOUNDED), _rbac: true, _multitenancy: true));
	}//end testScopedScanSkipsATableWhoseSchemaCannotBeResolved()

	/**
	 * A scoped scan narrows each table with the list path's access control, in the query.
	 *
	 * @return void
	 */
	public function testScopedScanNarrowsTheQueryWithTheListAccessControl(): void {
		$mapper = $this->makeMapper();
		$this->discoverOneTable();

		$qb = $this->makeSelectQbReturning([]);
		$qb->expects($this->atLeastOnce())->method('andWhere');
		$this->db->method('getQueryBuilder')->willReturn($qb);

		$schema = new Schema();
		$schema->setId(1);
		$schema->setAuthorization(['read' => ['admin']]);
		$this->schemaMapper->method('find')->willReturn($schema);

		// A signed-in caller in no group: the schema's read rule does not admit them.
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('burger');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->willReturn([]);

		$mapper->findDeletedAcross(page: new ListQuery(limit: ListQuery::UNBOUNDED), _rbac: true, _multitenancy: false);
	}//end testScopedScanNarrowsTheQueryWithTheListAccessControl()

	/**
	 * The count skips what the listing skips, so the total matches the pages.
	 *
	 * @return void
	 */
	public function testScopedCountSkipsATableWhoseSchemaCannotBeResolved(): void {
		$mapper = $this->makeMapper();
		$this->discoverOneTable();

		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$expr->method('isNotNull')->willReturn('cond');
		$qb->method('expr')->willReturn($expr);
		foreach (['select', 'from', 'where', 'andWhere'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$func = $this->createMock(\OCP\DB\QueryBuilder\IFunctionBuilder::class);
		$func->method('count')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IQueryFunction::class));
		$qb->method('func')->willReturn($func);
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(['cnt' => 5]);
		$qb->method('executeQuery')->willReturn($result);
		$this->db->method('getQueryBuilder')->willReturn($qb);
		$this->schemaMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no schema'));

		$this->assertSame(0, $mapper->countDeletedAcrossAllMagicTables(_rbac: true, _multitenancy: true));
		$this->assertSame(5, $mapper->countDeletedAcrossAllMagicTables(_rbac: false, _multitenancy: false));
		$this->assertSame(
			0,
			(new \OCA\OpenRegister\Service\OrganisationContext())->run(
				'org-a',
				static fn (): int => $mapper->countDeletedAcrossAllMagicTables(_rbac: false, _multitenancy: false)
			),
			'inside an organisation context the unscoped count is scoped'
		);
	}//end testScopedCountSkipsATableWhoseSchemaCannotBeResolved()

	/**
	 * Point table discovery at a lesson table (register 3, schema 7) and a room table (register 3, schema 8).
	 *
	 * @return void
	 */
	private function discoverLessonAndRoomTables(): void {
		$discoverStmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
		$discoverStmt->method('execute')->willReturn(
			$this->resultReturning([['table_name' => 'oc_openregister_table_3_7'], ['table_name' => 'oc_openregister_table_3_8']])
		);
		$this->db->method('prepare')->willReturn($discoverStmt);
	}//end discoverLessonAndRoomTables()

	/**
	 * The lesson table's deleted rows: deleted on 4, 6 and 7 October.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function lessonRows(): array {
		return [
			['_uuid' => 'lesson-4', '_updated' => '2026-10-04T10:00:00+00:00', '_deleted' => '{"deletedAt":"2026-10-04T10:00:00+00:00"}'],
			['_uuid' => 'lesson-6', '_updated' => '2026-10-06T10:00:00+00:00', '_deleted' => '{"deletedAt":"2026-10-06T10:00:00+00:00"}'],
			['_uuid' => 'lesson-7', '_updated' => '2026-10-07T10:00:00+00:00', '_deleted' => '{"deletedAt":"2026-10-07T10:00:00+00:00"}'],
		];
	}//end lessonRows()

	/**
	 * One schema's deletions since a moment: only its table is read, only rows inside the window come back (REQ-SYNC-002).
	 *
	 * @return void
	 */
	public function testAFilteredScanReadsOnlyTheSchemasTableAndKeepsTheWindow(): void {
		$mapper = $this->makeMapper();
		$this->discoverLessonAndRoomTables();

		$this->db->expects($this->once())->method('getQueryBuilder')->willReturn($this->makeSelectQbReturning(self::lessonRows()));
		$this->schemaMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no schema'));

		$found = $mapper->findDeletedAcross(
			page: new ListQuery(limit: ListQuery::UNBOUNDED),
			_rbac: false,
			_multitenancy: false,
			filter: new \OCA\OpenRegister\Db\MagicMapper\DeletedFilter(schemaId: 7, deletedSince: new \DateTimeImmutable('2026-10-05T00:00:00+00:00'))
		);

		$this->assertSame(['lesson-7', 'lesson-6'], array_map(static fn (ObjectEntity $object): string => $object->getUuid(), $found));
	}//end testAFilteredScanReadsOnlyTheSchemasTableAndKeepsTheWindow()

	/**
	 * The filtered total counts exactly the rows the filtered listing returns.
	 *
	 * @return void
	 */
	public function testTheFilteredCountMatchesTheFilteredRows(): void {
		$mapper = $this->makeMapper();
		$this->discoverLessonAndRoomTables();

		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$expr->method('isNotNull')->willReturn('cond');
		$qb->method('expr')->willReturn($expr);
		foreach (['select', 'from', 'where', 'andWhere'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...[...self::lessonRows(), false]);
		$qb->method('executeQuery')->willReturn($result);
		$this->db->expects($this->once())->method('getQueryBuilder')->willReturn($qb);

		$this->assertSame(
			2,
			$mapper->countDeletedAcrossAllMagicTables(
				_rbac: false,
				_multitenancy: false,
				filter: new \OCA\OpenRegister\Db\MagicMapper\DeletedFilter(schemaId: 7, deletedSince: new \DateTimeImmutable('2026-10-05T00:00:00+00:00'))
			)
		);
	}//end testTheFilteredCountMatchesTheFilteredRows()

	/**
	 * The statistics read every table's deleted markers once and count the total and each window from them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	public function testEveryWindowIsCountedFromOneWalk(): void {
		$mapper = $this->makeMapper();
		$this->discoverLessonAndRoomTables();

		$tables = [
			// The lesson table: deleted on 4, 6 and 7 October.
			array_map(static fn (array $row): array => ['_deleted' => $row['_deleted']], self::lessonRows()),
			// The room table: deleted in September.
			[['_deleted' => '{"deletedAt":"2026-09-01T10:00:00+00:00"}']],
		];
		$builders = [];
		foreach ($tables as $rows) {
			$qb = $this->createMock(IQueryBuilder::class);
			$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
			$expr->method('isNotNull')->willReturn('cond');
			$qb->method('expr')->willReturn($expr);
			foreach (['select', 'from', 'where', 'andWhere'] as $chain) {
				$qb->method($chain)->willReturnSelf();
			}

			$result = $this->createMock(IResult::class);
			$result->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);
			$qb->method('executeQuery')->willReturn($result);
			$builders[] = $qb;
		}

		// Two tables, each read once, for all three numbers.
		$this->db->expects($this->exactly(2))->method('getQueryBuilder')->willReturnOnConsecutiveCalls(...$builders);

		$counts = $mapper->countDeletedSinceAcrossAllMagicTables(
			since: [
				'week'  => new \DateTimeImmutable('2026-10-05T00:00:00+00:00'),
				'today' => new \DateTimeImmutable('2026-10-07T00:00:00+00:00'),
			],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame(4, $counts['total']);
		$this->assertSame(['week' => 2, 'today' => 1], $counts['since']);
		// No marker names its deleter; the September row is the oldest deletion.
		$this->assertSame([], $counts['byDeleter']);
		$this->assertEquals(new \DateTimeImmutable('2026-09-01T10:00:00+00:00'), $counts['oldest']);
	}//end testEveryWindowIsCountedFromOneWalk()

	/**
	 * Serve the empty-table probe: both tables estimated empty, the lesson table (3_7) holds no row, the room table (3_8) three.
	 *
	 * @param array<int, string> $read Receives the table each deleted-row query reads.
	 *
	 * @return void
	 */
	private function lessonTableWithoutRows(array &$read): void {
		$this->db->method('executeQuery')->willReturnCallback(function (string $sql): IResult {
			$result = $this->createMock(IResult::class);
			if (str_contains($sql, 'information_schema') === true) {
				$result->method('fetchAll')->willReturn([['table_name' => 'oc_openregister_table_3_7'], ['table_name' => 'oc_openregister_table_3_8']]);
				return $result;
			}

			preg_match_all('/SELECT (\d+) AS pair_index, c\d+\.\* FROM \(SELECT COUNT\(\*\) AS `count` FROM `oc_([a-z0-9_]+)`\)/', $sql, $parts, PREG_SET_ORDER);
			$answer = [];
			foreach ($parts as [, $index, $table]) {
				$answer[] = ['pair_index' => (int) $index, 'count' => ($table === 'openregister_table_3_7' ? '0' : '3')];
			}

			$result->method('fetchAll')->willReturn($answer);
			return $result;
		});
		$this->db->method('getQueryBuilder')->willReturnCallback(function () use (&$read): IQueryBuilder {
			$table = '';
			$qb = $this->createMock(IQueryBuilder::class);
			$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
			$expr->method('isNotNull')->willReturn('cond');
			$qb->method('expr')->willReturn($expr);
			$func = $this->createMock(\OCP\DB\QueryBuilder\IFunctionBuilder::class);
			$func->method('count')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IQueryFunction::class));
			$qb->method('func')->willReturn($func);
			$qb->method('createFunction')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IQueryFunction::class));
			foreach (['select', 'selectAlias', 'where', 'andWhere', 'orderBy', 'setMaxResults', 'setFirstResult'] as $chain) {
				$qb->method($chain)->willReturnSelf();
			}

			$qb->method('from')->willReturnCallback(function (string $name, ?string $alias = null) use ($qb, &$table, &$read): IQueryBuilder {
				$table = $name;
				if ($alias !== null) {
					$read[] = $name;
				}

				return $qb;
			});
			$qb->method('getSQL')->willReturnCallback(function () use (&$table): string {
				return 'SELECT COUNT(*) AS `count` FROM `oc_' . $table . '`';
			});
			$qb->method('getParameters')->willReturn([]);
			$qb->method('getParameterTypes')->willReturn([]);
			$result = $this->createMock(IResult::class);
			$result->method('fetch')->willReturnOnConsecutiveCalls(['cnt' => 3], false);
			$result->method('fetchAll')->willReturn([]);
			$qb->method('executeQuery')->willReturn($result);
			return $qb;
		});
	}//end lessonTableWithoutRows()

	/**
	 * The trash count passes by a table without any row: it holds no deleted row for anyone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows
	 */
	public function testTheDeletedCountPassesByATableWithoutRows(): void {
		$mapper = $this->makeMapper();
		$this->discoverLessonAndRoomTables();
		$read = [];
		$this->lessonTableWithoutRows($read);

		$this->assertSame(3, $mapper->countDeletedAcrossAllMagicTables(_rbac: false, _multitenancy: false));
		$this->assertSame(['openregister_table_3_8'], $read);
	}//end testTheDeletedCountPassesByATableWithoutRows()

	/**
	 * The trash listing passes by a table without any row as well.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows
	 */
	public function testTheDeletedListingPassesByATableWithoutRows(): void {
		$mapper = $this->makeMapper();
		$this->discoverLessonAndRoomTables();
		$read = [];
		$this->lessonTableWithoutRows($read);

		$this->assertSame([], $mapper->findDeletedAcross(page: new ListQuery(limit: ListQuery::UNBOUNDED), _rbac: false, _multitenancy: false));
		$this->assertSame(['openregister_table_3_8'], $read);
	}//end testTheDeletedListingPassesByATableWithoutRows()

	/**
	 * The trash statistics pass by a table without any row as well.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-scans-pass-by-tables-without-rows
	 */
	public function testTheDeletedStatisticsPassByATableWithoutRows(): void {
		$mapper = $this->makeMapper();
		$this->discoverLessonAndRoomTables();
		$read = [];
		$this->lessonTableWithoutRows($read);

		$counts = $mapper->countDeletedSinceAcrossAllMagicTables(
			since: ['week' => new \DateTimeImmutable('2026-10-05T00:00:00+00:00')],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame(['openregister_table_3_8'], $read);
		$this->assertSame(1, $counts['total'], 'only the room table is read: its one row in this double');
	}//end testTheDeletedStatisticsPassByATableWithoutRows()

	// -------------------------------------------------------------------------
	// restoreObject()
	// -------------------------------------------------------------------------

	public function testRestoreObjectThrowsWhenRegisterOrSchemaUnresolvable(): void {
		// Partial mock: stub the public findAcrossAllSources to return an object
		// with NO resolvable register/schema context.
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findAcrossAllSources'])
			->getMock();

		$entity = new ObjectEntity();
		$entity->setUuid('orphan-uuid');

		$mapper->method('findAcrossAllSources')->willReturn(
			[
				'object' => $entity,
				'register' => null,
				'schema' => null,
			]
		);

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Cannot restore object without resolvable register and schema context');
		$mapper->restoreObject('orphan-uuid');
	}//end testRestoreObjectThrowsWhenRegisterOrSchemaUnresolvable()

	public function testRestoreObjectClearsDeleteMarkerWhenContextResolvable(): void {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs($this->constructorArgs())
			->onlyMethods(['findAcrossAllSources', 'getTableNameForRegisterSchema'])
			->getMock();

		$entity = new ObjectEntity();
		$entity->setUuid('live-uuid');
		$entity->setDeleted('2024-01-01T00:00:00Z');

		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);

		$mapper->method('findAcrossAllSources')->willReturn(
			[
				'object' => $entity,
				'register' => $register,
				'schema' => $schema,
			]
		);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_2');

		// The restore must issue exactly one UPDATE clearing the _deleted marker.
		$updateQb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$expr->method('eq')->willReturn('cond');
		$updateQb->method('expr')->willReturn($expr);
		$updateQb->method('createNamedParameter')->willReturn('param');
		foreach (['update', 'set', 'where'] as $chain) {
			$updateQb->method($chain)->willReturnSelf();
		}

		$updateQb->expects($this->once())->method('executeStatement')->willReturn(1);
		$this->db->method('getQueryBuilder')->willReturn($updateQb);

		$restored = $mapper->restoreObject('live-uuid');

		$this->assertSame('live-uuid', $restored->getUuid());
		// The in-memory entity's delete marker is cleared (the `deleted` field is
		// a json-typed Entity column, so a cleared marker normalises to empty —
		// null or []; the key invariant is that it no longer carries a timestamp).
		$this->assertEmpty($restored->getDeleted());
	}//end testRestoreObjectClearsDeleteMarkerWhenContextResolvable()

	/**
	 * Restore a deleted object holding `hello-world` while another live object holds it.
	 *
	 * @param array $configuration The schema configuration.
	 * @param array $holders       What findSlugHolders() returns.
	 * @param array $setColumns    Columns the UPDATE sets, by reference.
	 * @param array $params        Values bound for them, by reference.
	 *
	 * @return ObjectEntity The restored entity.
	 */
	private function restoreWithSlug(array $configuration, array $holders, array &$setColumns, array &$params): ObjectEntity {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs($this->constructorArgs())
			->onlyMethods(['findAcrossAllSources', 'getTableNameForRegisterSchema', 'findSlugHolders'])
			->getMock();
		$this->slugHandler = $this->buildSlugHandler(
			magicMapper: $mapper,
			hydrator: new MetadataHydrationHandler(
				logger: $this->createMock(LoggerInterface::class),
				cacheHandler: $this->createMock(CacheHandler::class)
			),
			registerMapper: $this->registerMapper,
			logger: $this->logger
		);

		$entity = new ObjectEntity();
		$entity->setUuid('restored-uuid');
		$entity->setSlug('hello-world');
		$entity->setDeleted('2024-01-01T00:00:00Z');
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$schema->setConfiguration($configuration);

		$mapper->method('findAcrossAllSources')->willReturn(['object' => $entity, 'register' => $register, 'schema' => $schema]);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_2');
		// Only the original slug is taken; its suffixed variant is free.
		$mapper->method('findSlugHolders')->willReturnCallback(
			static fn (RegisterSchema $table, string $slug): array => (($slug === 'hello-world') ? $holders : [])
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$expr->method('eq')->willReturn('cond');
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function ($value) use (&$params): string {
				$params[] = $value;
				return 'param';
			}
		);
		$qb->method('set')->willReturnCallback(
			function (string $column) use ($qb, &$setColumns): IQueryBuilder {
				$setColumns[] = $column;
				return $qb;
			}
		);
		foreach (['update', 'where'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('executeStatement')->willReturn(1);
		$this->db->method('getQueryBuilder')->willReturn($qb);

		return $mapper->restoreObject('restored-uuid');
	}//end restoreWithSlug()

	public function testRestoreWithoutTheSlugWhenALiveObjectNowHoldsIt(): void {
		// Review finding save-f5: the slug was handed on after the delete; restoring
		// must not put two live objects on it.
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			function ($message) use (&$warnings): void {
				$warnings[] = (string)$message;
			}
		);
		$setColumns = [];
		$params = [];

		$restored = $this->restoreWithSlug(['objectSlugField' => 'title'], ['other-uuid'], $setColumns, $params);

		$this->assertNull($restored->getSlug());
		$this->assertContains('_slug', $setColumns, 'the slug column is cleared in the same UPDATE');
		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('hello-world', $warnings[0]);
		$this->assertStringContainsString('other-uuid', $warnings[0]);
		$this->assertStringContainsString('restored-uuid', $warnings[0]);
		$this->assertStringContainsString('was restored without a slug', $warnings[0]);
	}

	public function testRestoreWithTheSuffixedSlugWhenSuffixIsOn(): void {
		// Review finding r2save-f4: the object changes its public slug, so it is logged.
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			function ($message) use (&$warnings): void {
				$warnings[] = (string)$message;
			}
		);
		$setColumns = [];
		$params = [];

		$restored = $this->restoreWithSlug(
			['objectSlugField' => 'title', 'objectSlugSuffix' => true],
			['other-uuid'],
			$setColumns,
			$params
		);

		$this->assertMatchesRegularExpression('/^hello-world-\d{14}$/', (string)$restored->getSlug());
		$this->assertContains('_slug', $setColumns);
		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('hello-world', $warnings[0]);
		$this->assertStringContainsString('other-uuid', $warnings[0]);
		$this->assertStringContainsString('restored-uuid', $warnings[0]);
		$this->assertStringContainsString('got the suffixed slug "' . $restored->getSlug() . '"', $warnings[0]);
	}

	public function testRestoreKeepsTheSlugWhenNobodyHoldsItOrTheSchemaIsNotManaged(): void {
		$setColumns = [];
		$params = [];
		$free = $this->restoreWithSlug(['objectSlugField' => 'title'], [], $setColumns, $params);
		$this->assertSame('hello-world', $free->getSlug());
		$this->assertNotContains('_slug', $setColumns);
	}

	/**
	 * A restore moves `updated` to the restore moment, in the same UPDATE and on the entity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/incremental-sync/spec.md
	 */
	public function testARestoreMovesUpdatedToTheRestoreMoment(): void {
		$setColumns = [];
		$params = [];
		$before = new \DateTime('-1 second');

		$restored = $this->restoreWithSlug(['objectSlugField' => 'title'], [], $setColumns, $params);

		$this->assertContains('_updated', $setColumns, 'the UPDATE that clears _deleted also sets _updated');
		$stamps = array_values(array_filter($params, static fn ($value): bool => $value instanceof \DateTimeInterface));
		$this->assertCount(1, $stamps);
		$this->assertGreaterThanOrEqual($before, $stamps[0]);
		$this->assertEquals($stamps[0], $restored->getUpdated(), 'the entity carries the same moment the row got');
	}//end testARestoreMovesUpdatedToTheRestoreMoment()

	/**
	 * Constructor argument list for a real MagicMapper instance whose DB and
	 * schemaMapper are the shared mocks.
	 *
	 * @return array<int,mixed>
	 */
	private function constructorArgs(): array {
		$container = $this->makeContainer();

		return [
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
				$this->systemDefaults(),
				$this->createMock(IAppConfig::class),
				$this->createMock(IEventDispatcher::class),
				$this->logger
			),
		];
	}//end constructorArgs()

	/**
	 * System config that answers every key with its default.
	 *
	 * @return IConfig
	 */
	private function systemDefaults(): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(static fn (string $key, mixed $default = ''): mixed => $default);

		return $config;
	}//end systemDefaults()

	/**
	 * A restore tells the object index the row is live again, under its slug.
	 *
	 * @return void
	 */
	public function testARestoreMarksTheIndexRowLiveAgainUnderItsSlug(): void {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs($this->constructorArgs())
			->onlyMethods(['findAcrossAllSources', 'getTableNameForRegisterSchema'])
			->getMock();

		$entity = new ObjectEntity();
		$entity->setUuid('indexed-uuid');
		$entity->setSlug('indexed-slug');
		$entity->setDeleted('2024-01-01T00:00:00Z');
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$mapper->method('findAcrossAllSources')->willReturn(['object' => $entity, 'register' => $register, 'schema' => $schema]);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_2');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class));
		foreach (['update', 'set', 'where'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('executeStatement')->willReturn(1);
		$this->db->method('getQueryBuilder')->willReturn($qb);

		$index = $this->createMock(\OCA\OpenRegister\Db\ObjectIndexMapper::class);
		$index->expects($this->once())->method('markDeleted')
			->with('openregister_table_1_2', ['indexed-uuid'], false);
		$index->expects($this->once())->method('setSlug')
			->with('openregister_table_1_2', 'indexed-uuid', 'indexed-slug');
		(new \ReflectionProperty(MagicMapper::class, 'objectIndex'))->setValue($mapper, $index);

		$mapper->restoreObject('indexed-uuid');
	}//end testARestoreMarksTheIndexRowLiveAgainUnderItsSlug()
}//end class
