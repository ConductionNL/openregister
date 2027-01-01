<?php

/**
 * MagicMapper's facet entry points hand an existing table to a freshly built facet handler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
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

/**
 * GetSimpleFacetsFromRegisterSchemaTable and getSimpleFacetsUnion past their table checks: the
 * real handlers are built and the facet handler answers for the named table(s).
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ReferenceFacetConfig::class)]
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TermsFacetTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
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
class MagicMapperFacetHandlerReachedTest extends TestCase {

	/**
	 * The mapper's logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The database.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->db     = $this->createMock(IDBConnection::class);
	}//end setUp()

	/**
	 * A real mapper whose table existence and table name are doubled.
	 *
	 * @param bool $exists Whether every table exists.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(bool $exists=true): MagicMapper&MockObject {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id) => $this->createMock($id));

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs(
				[
					$this->db,
					new MagicMapperLookups($this->createMock(SchemaMapper::class), $this->createMock(RegisterMapper::class), $container),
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
					),
				]
			)
			->onlyMethods(['existsTableForRegisterSchema', 'getTableNameForRegisterSchema', 'ensureTableForRegisterSchema'])
			->getMock();
		$mapper->method('existsTableForRegisterSchema')->willReturn($exists);
		$mapper->method('getTableNameForRegisterSchema')->willReturnCallback(
			static fn (Register $register, Schema $schema): string => 'openregister_table_'.$register->getId().'_'.$schema->getId()
		);
		$mapper->expects($this->never())->method('ensureTableForRegisterSchema');

		return $mapper;
	}//end mapper()

	/**
	 * A register and a schema with ids.
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id.
	 *
	 * @return array{Register, Schema}
	 */
	private function pair(int $registerId, int $schemaId): array {
		$register = new Register();
		$register->setId($registerId);
		$schema = new Schema();
		$schema->setId($schemaId);
		$schema->setProperties([]);

		return [$register, $schema];
	}//end pair()

	public function testAnExistingTableWithoutFacetsAskedAnswersNoFacetsAndLogsNoFailure(): void {
		[$register, $schema] = $this->pair(3, 9);
		$this->logger->expects($this->never())->method('error');
		$this->db->expects($this->never())->method('getQueryBuilder');

		$result = $this->mapper()->getSimpleFacetsFromRegisterSchemaTable(new RegisterSchema(register: $register, schema: $schema), ['status' => 'open']);

		$this->assertSame([], $result);
	}//end testAnExistingTableWithoutFacetsAskedAnswersNoFacetsAndLogsNoFailure()

	public function testAUnionOverExistingTablesWithoutFacetsAskedAnswersNoFacets(): void {
		[$register, $seven] = $this->pair(1, 7);
		[, $eight]          = $this->pair(1, 8);
		$this->db->expects($this->never())->method('getQueryBuilder');

		$pairs = [['register' => $register, 'schema' => $seven], ['register' => $register, 'schema' => $eight]];

		$this->assertSame([], $this->mapper()->getSimpleFacetsUnion(query: [], registerSchemaPairs: $pairs));
		$this->assertSame([], $this->mapper()->getSimpleFacetsUnion(query: [], register: $register, schemas: [$seven, $eight]));
	}//end testAUnionOverExistingTablesWithoutFacetsAskedAnswersNoFacets()

	public function testAUnionOverExistingTablesHandsARelatedRowFilterToTheFacetHandlerWhichRefusesIt(): void {
		[$register, $seven] = $this->pair(1, 7);
		[, $eight]          = $this->pair(1, 8);

		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage("'_related' filters are not supported on a query across several schemas");

		$this->mapper()->getSimpleFacetsUnion(
			query: ['_related' => ['x'], '_facets' => ['status' => ['type' => 'terms']]],
			registerSchemaPairs: [['register' => $register, 'schema' => $seven], ['register' => $register, 'schema' => $eight]]
		);
	}//end testAUnionOverExistingTablesHandsARelatedRowFilterToTheFacetHandlerWhichRefusesIt()

	public function testAUnionWhoseTablesAreAllMissingNeverReachesTheFacetHandler(): void {
		[$register, $seven] = $this->pair(1, 7);

		// The related-row refusal lives in the facet handler: with no table it is never asked.
		$result = $this->mapper(exists: false)->getSimpleFacetsUnion(
			query: ['_related' => ['x']],
			registerSchemaPairs: [['register' => $register, 'schema' => $seven]]
		);

		$this->assertSame([], $result);
	}//end testAUnionWhoseTablesAreAllMissingNeverReachesTheFacetHandler()
}//end class
