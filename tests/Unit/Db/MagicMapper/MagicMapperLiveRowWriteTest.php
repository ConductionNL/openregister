<?php

/**
 * MagicMapper: a write that may only land on a live row updates only a live row and never inserts.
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

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCreator::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Exception\HookStoppedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowWrite::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkRowPreparer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkTableColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicExpiredRowPurge::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPacketSizing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowHydrator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCatalogQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsEntityCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterApplication::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceJoins::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
class MagicMapperLiveRowWriteTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/**
	 * The conditions the update was given, as [kind, column].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $conditions = [];

	/**
	 * How often a statement was executed.
	 *
	 * @var int
	 */
	private int $executed = 0;

	/**
	 * A mapper on a database whose statements change $affected rows.
	 *
	 * @param int $affected Rows an UPDATE changes.
	 *
	 * @return MagicMapper
	 */
	private function mapper(int $affected): MagicMapper {
		$this->conditions = [];
		$this->executed   = 0;

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(fn ($column): string => 'eq:' . $column);
		$expr->method('isNull')->willReturnCallback(fn ($column): string => 'isNull:' . $column);

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['update', 'insert', 'set', 'setValue'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => ':p');
		$qb->method('expr')->willReturn($expr);
		$qb->method('where')->willReturnCallback(function (string $condition) use ($qb): IQueryBuilder {
			$this->conditions[] = $condition;
			return $qb;
		});
		$qb->method('andWhere')->willReturnCallback(function (string $condition) use ($qb): IQueryBuilder {
			$this->conditions[] = $condition;
			return $qb;
		});
		$qb->method('executeStatement')->willReturnCallback(function () use ($affected): int {
			$this->executed++;
			return $affected;
		});

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('lastInsertId')->willReturn(9);

		$services = [
			DateTimeNormalizerInterface::class => $this->createMock(DateTimeNormalizer::class),
			ConditionMatcher::class => $this->createMock(ConditionMatcher::class),
			SchemaTypeConverterInterface::class => $this->createMock(SchemaTypeConverter::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): ?object => ($services[$id] ?? null));

		return new MagicMapper(
			$db,
			new MagicMapperLookups(
				$this->createMock(SchemaMapper::class),
				$this->createMock(RegisterMapper::class),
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
	}//end mapper()

	/**
	 * Mark the uuid's write as one that may only land on a live row.
	 *
	 * @param MagicMapper          $mapper  The mapper.
	 * @param HookStoppedException $refusal The refusal to throw when it cannot.
	 *
	 * @return void
	 */
	private function liveOnly(MagicMapper $mapper, HookStoppedException $refusal): void {
		(new ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, 'liveRowOnlyWrites'))->setValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper), [self::UUID => $refusal]);
	}//end liveOnly()

	/**
	 * Call a private table write.
	 *
	 * @param MagicMapper $mapper    The mapper.
	 * @param string      $method    The method.
	 * @param array       $arguments Its arguments.
	 *
	 * @return mixed
	 */
	private function call(MagicMapper $mapper, string $method, array $arguments): mixed {
		return (new ReflectionMethod(MagicMapper::class, $method))->invokeArgs($mapper, $arguments);
	}//end call()

	public function testALiveOnlyUpdateOfADeletedRowThrowsTheRefusal(): void {
		$mapper  = $this->mapper(affected: 0);
		$refusal = new HookStoppedException(message: 'not initial', errors: []);
		$this->liveOnly(mapper: $mapper, refusal: $refusal);

		try {
			$this->call(mapper: $mapper, method: 'updateObjectInRegisterSchemaTable', arguments: [self::rowWrite(self::UUID, ['_status' => 'x'], 'table')]);
			$this->fail('A live-only update that changed nothing must throw the refusal.');
		} catch (HookStoppedException $e) {
			$this->assertSame($refusal, $e);
		}

		$this->assertContains('isNull:_deleted', $this->conditions);
	}//end testALiveOnlyUpdateOfADeletedRowThrowsTheRefusal()

	public function testALiveOnlyUpdateOfALiveRowIsWritten(): void {
		$mapper = $this->mapper(affected: 1);
		$this->liveOnly(mapper: $mapper, refusal: new HookStoppedException(message: 'not initial', errors: []));

		$this->assertSame(1, $this->call(mapper: $mapper, method: 'updateObjectInRegisterSchemaTable', arguments: [self::rowWrite(self::UUID, ['_status' => 'x'], 'table')]));
		$this->assertContains('isNull:_deleted', $this->conditions);
	}//end testALiveOnlyUpdateOfALiveRowIsWritten()

	public function testAnOrdinaryUpdateIsUnconditional(): void {
		$mapper = $this->mapper(affected: 0);

		$this->assertSame(0, $this->call(mapper: $mapper, method: 'updateObjectInRegisterSchemaTable', arguments: [self::rowWrite(self::UUID, ['_status' => 'x'], 'table')]));
		$this->assertNotContains('isNull:_deleted', $this->conditions);
	}//end testAnOrdinaryUpdateIsUnconditional()

	public function testALiveOnlyWriteNeverInserts(): void {
		$mapper  = $this->mapper(affected: 1);
		$refusal = new HookStoppedException(message: 'not initial', errors: []);
		$this->liveOnly(mapper: $mapper, refusal: $refusal);

		try {
			$this->call(mapper: $mapper, method: 'insertObjectInRegisterSchemaTable', arguments: [['_uuid' => self::UUID], 'table']);
			$this->fail('A live-only write must not insert.');
		} catch (HookStoppedException $e) {
			$this->assertSame($refusal, $e);
		}

		$this->assertSame(0, $this->executed);
	}//end testALiveOnlyWriteNeverInserts()

	public function testAnOrdinaryInsertIsWritten(): void {
		$mapper = $this->mapper(affected: 1);

		$this->assertSame(9, $this->call(mapper: $mapper, method: 'insertObjectInRegisterSchemaTable', arguments: [['_uuid' => self::UUID], 'table']));
		$this->assertSame(1, $this->executed);
	}//end testAnOrdinaryInsertIsWritten()

	/**
	 * A row write of the given uuid, column values and table.
	 *
	 * @param string               $uuid  The object uuid.
	 * @param array<string, mixed> $row   The prepared column values.
	 * @param string               $table The table name.
	 *
	 * @return \OCA\OpenRegister\Db\MagicMapper\MagicRowWrite The write.
	 */
	private static function rowWrite(string $uuid, array $row, string $table): \OCA\OpenRegister\Db\MagicMapper\MagicRowWrite {
		$write = new \OCA\OpenRegister\Db\MagicMapper\MagicRowWrite(objectData: [], register: new \OCA\OpenRegister\Db\Register(), schema: new \OCA\OpenRegister\Db\Schema(), tableName: $table);
		$write->uuid = $uuid;
		$write->row  = $row;

		return $write;
	}//end rowWrite()
}//end class
