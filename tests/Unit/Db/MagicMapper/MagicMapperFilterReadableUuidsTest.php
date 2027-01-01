<?php

/**
 * MagicMapper::filterReadableUuids() asks the object read rule, nothing else.
 *
 * The name lookup decides "may this caller see this name" by asking which
 * UUIDs of one table the caller may read. That question must be answered by
 * the same access-control filter the single-object read applies
 * (MagicSearchHandler::applyAccessControlToQuery with RBAC and multitenancy
 * on), and must answer "none" whenever it cannot be answered.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper\ReadPosture;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;

#[CoversClass(MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterApplication::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterReading::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceJoins::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowApplyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkRowPreparer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkTableColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicExpiredRowPurge::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPacketSizing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowHydrator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCatalogQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ReadPosture::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsEntityCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
class MagicMapperFilterReadableUuidsTest extends TestCase {

	private IDBConnection&MockObject $db;

	private SchemaMapper&MockObject $schemaMapper;

	private RegisterMapper&MockObject $registerMapper;

	private MagicSearchHandler&MockObject $searchHandler;

	private MagicTableHandler&MockObject $tableHandler;

	/**
	 * Every access-control call: schema id, flags and register id.
	 *
	 * @var array<int, array{schemaId: int|null, _rbac: bool, _multitenancy: bool, registerId: int|null}>
	 */
	private array $accessControlCalls = [];

	/**
	 * The UUID chunk bound into each query, in order.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $boundChunks = [];

	/**
	 * The UUIDs the stubbed table hands back after the access filter.
	 *
	 * @var array<int, string>
	 */
	private array $admitted = [];

	protected function setUp(): void {
		parent::setUp();

		$this->db = $this->createMock(IDBConnection::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->searchHandler = $this->createMock(MagicSearchHandler::class);
		$this->tableHandler = $this->createMock(MagicTableHandler::class);

		$register = new Register();
		$register->setId(26);
		$schema = new Schema();
		$schema->setId(961);
		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->tableHandler->method('getTableNameForRegisterSchema')->willReturn('openregister_table_26_961');

		$this->searchHandler->method('applyAccessControlToQuery')->willReturnCallback(
			function (TableFilterRun $run, ReadPosture $posture): void {
				$qb    = $run->qb;
				$table = $run->table;
				$schema = $table->schema;
				$_rbac = $posture->rbac;
				$_multitenancy = $posture->multitenancy;
				$registerId = $table->registerId;
				$this->accessControlCalls[] = [
					'schemaId' => $schema->getId(),
					'_rbac' => $_rbac,
					'_multitenancy' => $_multitenancy,
					'registerId' => $registerId,
				];
			}
		);

		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->makeQueryBuilder());
	}//end setUp()

	private function makeMapper(bool $tableExists = true): MagicMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => match ($id) {
				\OCA\OpenRegister\Service\DateTimeNormalizerInterface::class => $this->createMock(\OCA\OpenRegister\Service\DateTimeNormalizer::class),
				\OCA\OpenRegister\Service\ConditionMatcher::class => $this->createMock(\OCA\OpenRegister\Service\ConditionMatcher::class),
				\OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface::class => $this->createMock(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class),
				default => null,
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
				$this->createMock(IConfig::class),
				$this->createMock(IAppConfig::class),
				$this->createMock(IEventDispatcher::class),
				$this->createMock(LoggerInterface::class)
			)
		);

		$this->tableHandler->method('existsTableForRegisterSchema')->willReturn($tableExists);

		foreach (['tableHandler' => $this->tableHandler, 'searchHandler' => $this->searchHandler] as $property => $value) {
			MagicMapperFields::set($property, $mapper, $value);
		}

		return $mapper;
	}//end makeMapper()

	private function makeQueryBuilder(): IQueryBuilder {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('in')->willReturn('in');
		$expr->method('isNull')->willReturn('isNull');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value): string {
				$this->boundChunks[] = $value;
				return ':uuids';
			}
		);
		$qb->method('executeQuery')->willReturnCallback(
			function (): IResult {
				$chunk = end($this->boundChunks);
				$rows = array_map(
					fn (string $uuid): array => ['_uuid' => $uuid],
					array_values(array_intersect($chunk, $this->admitted))
				);
				$rows[] = false;
				$result = $this->createMock(IResult::class);
				$result->method('fetch')->willReturnOnConsecutiveCalls(...$rows);
				return $result;
			}
		);

		return $qb;
	}//end makeQueryBuilder()

	/**
	 * The answer is what the access-control filter lets through, asked with RBAC
	 * and multitenancy on and the table's own register.
	 */
	public function testReturnsWhatTheReadRuleAdmits(): void {
		$this->admitted = ['uuid-readable'];

		$readable = $this->makeMapper()->filterReadableUuids(26, 961, ['uuid-readable', 'uuid-refused', 'uuid-readable']);

		$this->assertSame(['uuid-readable'], $readable);
		$this->assertSame(
			[['schemaId' => 961, '_rbac' => true, '_multitenancy' => true, 'registerId' => 26]],
			$this->accessControlCalls,
			'The read rule must be applied, with both flags on, for the table\'s register.'
		);
		$this->assertSame([['uuid-readable', 'uuid-refused']], $this->boundChunks, 'Duplicates are asked once.');
	}//end testReturnsWhatTheReadRuleAdmits()

	/**
	 * Nothing to ask means no query at all.
	 */
	public function testAnEmptyListAsksNothing(): void {
		$this->assertSame([], $this->makeMapper()->filterReadableUuids(26, 961, ['', '']));
		$this->assertSame([], $this->accessControlCalls);
	}//end testAnEmptyListAsksNothing()

	/**
	 * A table that does not exist holds nothing readable.
	 */
	public function testAMissingTableAdmitsNothing(): void {
		$this->admitted = ['uuid-readable'];

		$this->assertSame([], $this->makeMapper(tableExists: false)->filterReadableUuids(26, 961, ['uuid-readable']));
		$this->assertSame([], $this->accessControlCalls);
	}//end testAMissingTableAdmitsNothing()

	/**
	 * When read access cannot be established, nothing is disclosed.
	 */
	public function testAFailureAdmitsNothing(): void {
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willThrowException(new \RuntimeException('register gone'));
		$this->registerMapper = $registerMapper;

		$this->assertSame([], $this->makeMapper()->filterReadableUuids(26, 961, ['uuid-readable']));
	}//end testAFailureAdmitsNothing()

	/**
	 * A long list is asked in chunks, each through the read rule.
	 */
	public function testALongListIsAskedInChunks(): void {
		$uuids = array_map(fn (int $i): string => sprintf('uuid-%04d', $i), range(1, 1001));
		$this->admitted = ['uuid-0001', 'uuid-0501', 'uuid-1001'];

		$readable = $this->makeMapper()->filterReadableUuids(26, 961, $uuids);

		$this->assertSame(['uuid-0001', 'uuid-0501', 'uuid-1001'], $readable);
		$this->assertCount(3, $this->boundChunks);
		$this->assertCount(3, $this->accessControlCalls, 'Every chunk goes through the read rule.');
	}//end testALongListIsAskedInChunks()

	/**
	 * readableUuidsOrNull() tells a failed check (null) apart from "none readable" ([]).
	 */
	public function testAFailedCheckIsNullNotEmpty(): void {
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willThrowException(new \RuntimeException('register gone'));
		$this->registerMapper = $registerMapper;

		$this->assertNull($this->makeMapper()->readableUuidsOrNull(26, 961, ['uuid-readable']));
	}//end testAFailedCheckIsNullNotEmpty()

	/**
	 * A failure in the query itself is null too, and asked nothing past the failing chunk.
	 */
	public function testAFailingQueryIsNull(): void {
		$this->searchHandler = $this->createMock(MagicSearchHandler::class);
		$this->searchHandler->method('applyAccessControlToQuery')->willThrowException(new \RuntimeException('rule broken'));

		$this->assertNull($this->makeMapper()->readableUuidsOrNull(26, 961, ['uuid-readable']));
		$this->assertCount(1, $this->boundChunks);
	}//end testAFailingQueryIsNull()

	/**
	 * A check that ran and admitted nothing is an empty list, not null.
	 */
	public function testACheckThatAdmitsNothingIsEmptyNotNull(): void {
		$this->admitted = [];

		$this->assertSame([], $this->makeMapper()->readableUuidsOrNull(26, 961, ['uuid-refused']));
		$this->assertCount(1, $this->accessControlCalls);
	}//end testACheckThatAdmitsNothingIsEmptyNotNull()

	/**
	 * A missing table and an empty list are complete answers: empty, not null.
	 */
	public function testAMissingTableAndAnEmptyListAreEmptyNotNull(): void {
		$this->assertSame([], $this->makeMapper(tableExists: false)->readableUuidsOrNull(26, 961, ['uuid-readable']));
		$this->assertSame([], $this->makeMapper()->readableUuidsOrNull(26, 961, ['', '']));
		$this->assertSame([], $this->accessControlCalls);
	}//end testAMissingTableAndAnEmptyListAreEmptyNotNull()

	/**
	 * readableUuidsIn() answers for the table its ref names, with non-string uuids dropped.
	 */
	public function testReadableUuidsInUsesTheRefAndDropsNonStrings(): void {
		$this->admitted = ['uuid-readable'];

		$readable = $this->makeMapper()->readableUuidsIn(new RegisterSchemaRef(register: 26, schema: 961), ['uuid-readable', 7, null, 'uuid-refused']);

		$this->assertSame(['uuid-readable'], $readable);
		$this->assertSame([['uuid-readable', 'uuid-refused']], $this->boundChunks);
		$this->assertSame(26, $this->accessControlCalls[0]['registerId']);
	}//end testReadableUuidsInUsesTheRefAndDropsNonStrings()
}//end class
