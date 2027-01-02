<?php

/**
 * MagicMapper's thin delegations to its handlers and the early-return guards of
 * its private helpers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableHit;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugTargetInterface;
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
use ReflectionMethod;
use ReflectionProperty;

/**
 * Delegations and guards of MagicMapper.
 */
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCreator::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicIdentifierProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCrossTableHit::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\UuidBatchLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\SchemaConfigurationEntry::class)]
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
class MagicMapperDelegationAndGuardTest extends TestCase {

	private IDBConnection&MockObject $db;

	private ContainerInterface&MockObject $container;

	private ObjectSlugTargetInterface&MockObject $slugTarget;

	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->slugTarget = $this->createMock(ObjectSlugTargetInterface::class);
	}

	private function makeMapper(): MagicMapper {
		$dateTimeNormalizer = $this->createMock(DateTimeNormalizer::class);
		$conditionMatcher = $this->createMock(\OCA\OpenRegister\Service\ConditionMatcher::class);
		$schemaTypeConverter = $this->createMock(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class);
		$slugTarget = $this->slugTarget;

		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			static function (string $id) use ($dateTimeNormalizer, $conditionMatcher, $schemaTypeConverter, $slugTarget) {
				return match ($id) {
					DateTimeNormalizerInterface::class => $dateTimeNormalizer,
					\OCA\OpenRegister\Service\ConditionMatcher::class => $conditionMatcher,
					\OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface::class => $schemaTypeConverter,
					ObjectSlugTargetInterface::class => $slugTarget,
					default => null,
				};
			}
		);

		return new MagicMapper(
			$this->db,
			new MagicMapperLookups(
				$this->createMock(SchemaMapper::class),
				$this->createMock(RegisterMapper::class),
				$this->container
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
	}

	private function inject(MagicMapper $mapper, string $property, object $handler): void {
		MagicMapperFields::set($property, $mapper, $handler);
	}

	private function invokePrivate(MagicMapper $mapper, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(MagicMapper::class, $method))->invoke($mapper, ...$args);
	}

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}

	public function testTableHandlerDelegationsPassThrough(): void {
		$mapper = $this->makeMapper();
		$schema = $this->schema(7);
		$tables = [['registerId' => 1, 'schemaId' => 7, 'tableName' => 'openregister_table_1_7']];

		$handler = $this->createMock(MagicTableHandler::class);
		$handler->expects($this->once())->method('getExistingRegisterSchemaTables')->willReturn($tables);
		$handler->expects($this->once())->method('isMagicMappingEnabledForSchema')->with($schema)->willReturn(true);
		$this->inject($mapper, 'tableHandler', $handler);

		self::assertSame($tables, $mapper->getExistingRegisterSchemaTables());
		self::assertTrue($mapper->isMagicMappingEnabledForSchema($schema));
	}

	public function testRbacHandlerDelegationsPassThrough(): void {
		$mapper = $this->makeMapper();
		$schema = $this->schema(3);

		$handler = $this->createMock(MagicRbacHandler::class);
		$handler->expects($this->once())->method('callerQualifiesForAction')->with($schema, 'update')->willReturn(true);
		$handler->expects($this->once())->method('publicReadLiftsOrganisationFilter')->with($schema)->willReturn(false);
		$this->inject($mapper, 'rbacHandler', $handler);

		self::assertTrue($mapper->callerQualifiesForAction($schema, 'update'));
		self::assertFalse($mapper->publicReadLiftsOrganisationFilter($schema));
	}

	public function testTheCrossOrganisationBranchSqlIsTheRbacHandlersAnswer(): void {
		$mapper = $this->makeMapper();
		$schema = $this->schema(5);

		$handler = $this->createMock(MagicRbacHandler::class);
		$handler->expects($this->once())->method('getCrossOrganisationBranchSql')->with($schema)->willReturn('("tenant" = \'B\')');
		$this->inject($mapper, 'rbacHandler', $handler);

		self::assertSame('("tenant" = \'B\')', $mapper->organisationBoundaryCrossOrganisationBranchSql($schema));
	}

	public function testSearchHandlerDelegationsPassThrough(): void {
		$mapper = $this->makeMapper();
		$schema = $this->schema(4);

		$rules = $this->createMock(OrganisationBoundaryRules::class);
		$rules->expects($this->once())->method('organisationBoundaryHasCrossOrganisationBranch')->with($schema)->willReturn(true);
		$rules->expects($this->once())->method('organisationBoundaryWaivedByRbac')->with($schema)->willReturn(false);
		$rules->expects($this->once())->method('organisationlessRowsAdmittedByRbac')->with($schema)->willReturn(true);
		$this->inject($mapper, 'organisationBoundary', $rules);

		self::assertTrue($mapper->organisationBoundaryHasCrossOrganisationBranch($schema));
		self::assertFalse($mapper->organisationBoundaryWaivedByRbac($schema));
		self::assertTrue($mapper->organisationlessRowsAdmittedByRbac($schema));
	}

	public function testStatisticsHandlerDelegationPassesThrough(): void {
		$mapper = $this->makeMapper();
		$pairs = [['registerId' => 2, 'schemaId' => 5]];

		$handler = $this->createMock(MagicStatisticsHandler::class);
		$handler->expects($this->once())->method('getAllRegisterSchemaPairs')->willReturn($pairs);
		$this->inject($mapper, 'statisticsHandler', $handler);

		self::assertSame($pairs, $mapper->getAllRegisterSchemaPairs());
	}

	public function testSlugForMoveAsksTheSlugTarget(): void {
		$mapper = $this->makeMapper();
		$register = new Register();
		$register->setId(1);
		$table = new RegisterSchema($register, $this->schema(2));
		$entity = new ObjectEntity();

		$this->slugTarget->expects($this->once())->method('slugForMove')->with($entity, $table)->willReturn('moved-slug');

		self::assertSame('moved-slug', $mapper->slugForMove($entity, $table));
	}

	public function testEmptyUuidListsFindNothingWithoutQuerying(): void {
		$mapper = $this->makeMapper();
		$this->db->expects($this->never())->method('getQueryBuilder');
		$this->db->expects($this->never())->method('executeQuery');
		$register = new Register();
		$register->setId(1);

		self::assertSame([], $mapper->findObjectsByUuidsInRegisterSchema($register, $this->schema(2), []));
		self::assertSame([], $mapper->findMultiple([]));
	}

	public function testInsertRefusesAnEntityThatIsNotAnObject(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Entity must be an instance of ObjectEntity');

		$this->makeMapper()->insert(new Register());
	}

	public function testUpdateRefusesAnEntityThatIsNotAnObject(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Entity must be an instance of ObjectEntity');

		$this->makeMapper()->update(new Register());
	}

	public function testPrivateGuardsReturnEarly(): void {
		$mapper = $this->makeMapper();

		self::assertNull($this->invokePrivate($mapper, 'locateIdentifierInMagicTables', [], new MagicIdentifierProbe('x', false)));
		self::assertNull($this->invokePrivate($mapper, 'convertUnionRowToObjectEntity', ['_union_register_id' => 1]));
		self::assertNull($this->invokePrivate($mapper, 'convertUnionRowToObjectEntity', ['_union_schema_id' => 1]));
		self::assertNull($this->invokePrivate($mapper, 'knownTableOfPair', ['register' => new Register(), 'schema' => null]));
		self::assertNull($this->invokePrivate($mapper, 'knownTableOfPair', []));
		self::assertSame('', $this->invokePrivate($mapper, 'timedTableName', null, null));
		self::assertFalse($this->invokePrivate($mapper, 'administratorClassificationNarrows', new MagicCrossTableHit('id-1')));
	}

	public function testSoleIdentifierAcceptsOnlyOneScalarIdentifier(): void {
		$mapper = $this->makeMapper();

		self::assertSame('a', $this->invokePrivate($mapper, 'soleIdentifier', ['a']));
		self::assertSame(5, $this->invokePrivate($mapper, 'soleIdentifier', [5]));
		self::assertNull($this->invokePrivate($mapper, 'soleIdentifier', [1.5]));
		self::assertNull($this->invokePrivate($mapper, 'soleIdentifier', [['nested']]));
		self::assertNull($this->invokePrivate($mapper, 'soleIdentifier', ['a', 'b']));
	}

	public function testPropertyColumnSupersetSkipsNonArrayPropertyConfigs(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string'], 'broken' => 'string']);

		$columns = $this->invokePrivate($this->makeMapper(), 'collectAllPropertyColumns', [['register' => null, 'schema' => $schema]]);

		self::assertSame(['title' => 'title'], $columns);
	}

	public function testASequentialCountSkipsAPairWithoutRegisterOrSchema(): void {
		$this->db->expects($this->never())->method('getQueryBuilder');

		self::assertSame(0, $this->makeMapper()->countAcrossMultipleTables([], [['register' => null, 'schema' => null]]));
	}

	public function testGetQueryBuilderHandsOutTheConnectionsBuilder(): void {
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$this->db->expects($this->once())->method('getQueryBuilder')->willReturn($qb);

		self::assertSame($qb, $this->makeMapper()->getQueryBuilder());
	}
}
