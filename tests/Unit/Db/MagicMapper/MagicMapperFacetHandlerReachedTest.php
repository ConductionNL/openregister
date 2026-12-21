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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * GetSimpleFacetsFromRegisterSchemaTable and getSimpleFacetsUnion past their table checks: the
 * real handlers are built and the facet handler answers for the named table(s).
 *
 * @covers \OCA\OpenRegister\Db\MagicMapper
 * @uses \OCA\OpenRegister\Db\MagicMapper\ReferenceFacetConfig
 * @uses \OCA\OpenRegister\Db\CatalogueScope
 * @uses \OCA\OpenRegister\Db\MagicMapper\EmptyTables
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\SharedMasterDataHolders
 * @uses \OCA\OpenRegister\Db\MagicMapper\MultitenancySettings
 * @uses \OCA\OpenRegister\Db\MagicMapper\DefaultOrganisationLookup
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicTableHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicTableSql
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicTableTarget
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacResolvers
 * @uses \OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue
 * @uses \OCA\OpenRegister\Db\MagicMapper\TermsFacetTable
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\RegisterSchema
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Service\Query\PropertyReadGuard
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowAccess
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowLookups
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowQueryApplier
 * @uses \OCA\OpenRegister\Service\Search\SearchGrammar
 * @uses \OCA\OpenRegister\Service\Search\TextSearchConfiguration
 * @uses \OCA\OpenRegister\Service\WritePhase
 * @uses \OCA\OpenRegister\Service\WritePhaseProbe
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicPairEntities
 */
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
