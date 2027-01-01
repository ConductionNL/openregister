<?php

/**
 * The folder scan behind an organisation's storage figure must not under-report in silence.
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
 *
 * @spec openspec/specs/organisation-usage-measured/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCP\DB\IPreparedStatement;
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
use RuntimeException;

/**
 * `MagicMapper::findFolderIdsByOrganisation()`.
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
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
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
class MagicMapperFolderIdsTest extends TestCase {

	private IDBConnection&MockObject $db;

	private LoggerInterface&MockObject $logger;

	private SchemaMapper&MockObject $schemaMapper;

	private RegisterMapper&MockObject $registerMapper;

	private IUserSession&MockObject $userSession;

	private IGroupManager&MockObject $groupManager;

	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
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
	 * A query builder whose query yields the given folder ids, or throws.
	 *
	 * @param array<int, mixed>|null $folders The `_folder` values, or null to throw on execute.
	 *
	 * @return IQueryBuilder&MockObject
	 */
	private function folderQuery(?array $folders): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['selectDistinct', 'from', 'where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturn(':p');

		if ($folders === null) {
			$qb->method('executeQuery')->willThrowException(new Exception('Unknown column _folder'));
			return $qb;
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturnOnConsecutiveCalls(...array_merge($folders, [false]));
		$qb->method('executeQuery')->willReturn($result);

		return $qb;
	}//end folderQuery()

	/**
	 * Two magic tables are discovered, with the given queries behind them.
	 *
	 * @param IQueryBuilder $first  The first table's query.
	 * @param IQueryBuilder $second The second table's query.
	 *
	 * @return void
	 */
	private function discoverTwoTables(IQueryBuilder $first, IQueryBuilder $second): void {
		$stmt = $this->createMock(IPreparedStatement::class);
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn(
			[['table_name' => 'oc_openregister_table_1_1'], ['table_name' => 'oc_openregister_table_1_2']]
		);
		$stmt->method('execute')->willReturn($result);
		$this->db->method('prepare')->willReturn($stmt);
		$this->db->method('getQueryBuilder')->willReturnOnConsecutiveCalls($first, $second);
	}//end discoverTwoTables()

	/**
	 * The control: every table readable, the distinct numeric folders come back.
	 *
	 * @return void
	 */
	public function testEveryReadableTableContributesItsFolders(): void {
		$this->discoverTwoTables($this->folderQuery([11, '12']), $this->folderQuery([12, 13]));
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame([11, 12, 13], $this->makeMapper()->findFolderIdsByOrganisation(organisationUuid: 'org-1'));
	}//end testEveryReadableTableContributesItsFolders()

	/**
	 * A folder value that is not numeric (a legacy path or an empty string) is not a folder id.
	 *
	 * @return void
	 */
	public function testANonNumericFolderValueIsLeftOut(): void {
		$this->discoverTwoTables($this->folderQuery(['/Open Registers/legacy', 11]), $this->folderQuery(['', '13']));

		$this->assertSame([11, 13], $this->makeMapper()->findFolderIdsByOrganisation(organisationUuid: 'org-1'));
	}//end testANonNumericFolderValueIsLeftOut()

	/**
	 * 🔴 A TABLE THAT FAILS MAKES THE MEASUREMENT FAIL, AND IS LOGGED BY NAME.
	 *
	 * Skipping it returned a plain int that was too low, which the service then
	 * presented as a measured storage figure.
	 *
	 * @return void
	 */
	public function testAFailingTableFailsTheMeasurementAndIsLogged(): void {
		$this->discoverTwoTables($this->folderQuery([11]), $this->folderQuery(null));

		$logged = [];
		$this->logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []) use (&$logged): void {
				$logged[] = $context;
			}
		);

		try {
			$this->makeMapper()->findFolderIdsByOrganisation(organisationUuid: 'org-1');
			$this->fail('Expected the scan to fail');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('oc_openregister_table_1_2', $e->getMessage());
			$this->assertStringNotContainsString('oc_openregister_table_1_1', $e->getMessage());
		}

		$this->assertCount(1, $logged);
		$this->assertSame('oc_openregister_table_1_2', $logged[0]['table']);
		$this->assertSame('org-1', $logged[0]['organisation']);
		$this->assertSame('Unknown column _folder', $logged[0]['error']);
	}//end testAFailingTableFailsTheMeasurementAndIsLogged()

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
}//end class
