<?php

/**
 * Golden test for MagicMapper::runUnionBatch().
 *
 * Records the table checks, the prepared UNION SQL with its ordering and
 * paging, the log lines and the rows per platform, register+schema pair set
 * and query, so a decomposition keeps the exact statement. Re-record with
 * UPDATE_GOLDEN=1.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionBatch;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionBatchMode;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionPage::class)]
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
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionArm::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrderParameter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RecentLensOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\QueryLimit::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeletedLens::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PropertySearchProfile::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ReadRuleTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermParser::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeaf::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeafScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionScore::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DraftListRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\LifecycleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ReadPosture::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacFallbacks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\MagicMappingConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EncryptedOrderRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Exception\EncryptedFieldFilterException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PreservedListLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PreservedListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\AccentFoldingSetting::class)]
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\IdentifierFilterLift::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionBatch::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\UnionPageLayout::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ArchivedLens::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkRowPreparer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkTableColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicExpiredRowPurge::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPacketSizing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowHydrator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCatalogQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\SchemaConfigurationEntry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchedProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsEntityCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\TmloFilterSql::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\EnabledAnnotation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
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
class MagicMapperUnionBatchGoldenTest extends TestCase {

	private const FIXTURE = __DIR__ . '/fixtures/union-batch-golden.json';

	private array $events = [];

	/**
	 * What a union statement answers, when not the default two rows.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $unionRows = null;

	/**
	 * The row numbers each batch holds, when statements answer from them.
	 *
	 * @var array<string, array<int, int>>|null
	 */
	private ?array $batchTables = null;

	/**
	 * The limit and offset of every statement per batch.
	 *
	 * @var array<string, array<int, array{0: int|null, 1: int}>>
	 */
	private array $batchReads = [];

	/**
	 * The uuids of the rows converted to objects, in order.
	 *
	 * @var array<int, string>
	 */
	private array $converted = [];

	/**
	 * Every row a picking statement answered, by id, for the statements that re-read a page in full.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $served = [];

	/**
	 * The rows converted to objects, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $convertedRows = [];

	/**
	 * The tables an information_schema.tables read answers with (prefixed).
	 *
	 * @var array<int, string>
	 */
	private array $existingTables = [];

	/**
	 * The information_schema statements, in order.
	 *
	 * @var array<int, string>
	 */
	private array $catalogueReads = [];

	/**
	 * The ids each statement that re-read a page in full asked for.
	 *
	 * @var array<int, array<int, int>>
	 */
	private array $pageReads = [];

	private static function queries(): array {
		return [
			'empty' => [],
			'search' => ['_search' => 'zaak'],
			'ordered page' => ['_search' => 'zaak', '_order' => ['title' => 'desc', '@self.created' => 'asc'], '_limit' => 5, '_offset' => 10],
			'title order' => ['_order' => ['title' => 'desc'], '_limit' => 5, '_offset' => 10],
			'created order' => ['_order' => ['@self.created' => 'asc', 'count' => 'ASC']],
			'unlimited with offset' => ['_limit' => false, '_offset' => 3],
			'unlimited with an offset of one' => ['_limit' => false, '_offset' => 1],
			'unlimited' => ['_limit' => false],
			'over max' => ['_limit' => 5000, '_offset' => -4],
			'zero limit' => ['_limit' => 0],
			'a property under another spelling' => ['_order' => ['Title' => 'asc']],
			'unknown fields' => ['_order' => ['_foo' => 'asc', 'nope' => 'desc', 'title' => 'asc']],
			'only unknown fields, searching' => ['_search' => 'zaak', '_order' => ['_foo' => 'asc']],
		];
	}//end queries()

	private static function pairSets(): array {
		return [
			'none' => [],
			'two' => ['a', 'b'],
			'mixed' => ['a', 'b', 'c', 'no schema', 'no register'],
			'disabled only' => ['c'],
			'over budget' => ['a', 'wide'],
		];
	}//end pairSets()

	public function testRunUnionBatchMatchesGolden(): void {
		$actual = [];
		foreach (['postgres', 'mysql'] as $platform) {
			foreach (self::pairSets() as $setName => $pairNames) {
				foreach (self::queries() as $queryName => $query) {
					$name = "{$platform} / {$setName} / {$queryName}";
					$actual[$name] = $this->runBatch(platform: $platform, pairNames: $pairNames, query: $query);
				}
			}
		}

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$expected = json_decode((string) file_get_contents(self::FIXTURE), true);
		foreach ($expected as $name => $outcome) {
			$this->assertSame($outcome, $actual[$name] ?? null, $name);
		}

		$this->assertSame(array_keys($expected), array_keys($actual));
	}//end testRunUnionBatchMatchesGolden()

	public function testTheMergeOfManyBatchesLeavesOutAPropertyUnderAnotherSpelling(): void {
		$this->unionRows = [
			['_id' => '1', '_uuid' => 'u-1', 'title' => 'z', '_union_register_id' => 1, '_union_schema_id' => 2],
			['_id' => '2', '_uuid' => 'u-2', 'title' => 'a', '_union_register_id' => 1, '_union_schema_id' => 2],
		];
		$pairs = array_map(fn (int $index): array => $this->pair(name: 'a'), range(1, 51));

		$this->makeMapper(platform: 'postgres')->searchAcrossMultipleTables(query: ['_order' => ['Title' => 'asc']], registerSchemaPairs: $pairs);

		$this->assertSame(['u-1', 'u-1', 'u-2', 'u-2'], $this->converted);
	}//end testTheMergeOfManyBatchesLeavesOutAPropertyUnderAnotherSpelling()

	#[DataProvider('encryptedOrders')]
	public function testASortEncryptedInOneSchemaIsRefusedOnTheUnionPath(mixed $order): void {
		$this->assertRefused(order: $order, pairs: [$this->pair(name: 'a'), $this->encryptedPair()]);
	}//end testASortEncryptedInOneSchemaIsRefusedOnTheUnionPath()

	#[DataProvider('encryptedOrders')]
	public function testASortEncryptedIsRefusedOnTheSequentialPath(mixed $order): void {
		$this->assertRefused(order: $order, pairs: [$this->encryptedPair()]);
	}//end testASortEncryptedIsRefusedOnTheSequentialPath()

	public static function encryptedOrders(): array {
		return [
			'map' => [['title' => 'desc']],
			'json map' => ['{"title":"desc"}'],
			'graphql list' => ['[{"field":"title","direction":"DESC"}]'],
			'name' => ['title:desc'],
		];
	}//end encryptedOrders()

	private function encryptedPair(): array {
		$pair = $this->pair(name: 'b');
		$pair['schema']->setProperties(['title' => ['type' => 'string', 'x-openregister-encrypted' => true]]);

		return $pair;
	}//end encryptedPair()

	private function assertRefused(mixed $order, array $pairs): void {
		$mapper = $this->makeMapper(platform: 'postgres');
		try {
			$mapper->searchAcrossMultipleTables(query: ['_order' => $order], registerSchemaPairs: $pairs);
			$this->fail('the search ran');
		} catch (EncryptedFieldFilterException $refusal) {
			$this->assertSame('title', $refusal->getProperty());
			$this->assertStringContainsString('cannot be sorted on', $refusal->getMessage());
		}

		$this->assertSame([], array_filter($this->events, static fn (array $event): bool => isset($event['log']) === false));
	}//end assertRefused()

	public function testASortOnAFieldNoSchemaEncryptsRuns(): void {
		$this->unionRows = [];

		$results = $this->makeMapper(platform: 'postgres')->searchAcrossMultipleTables(
			query: ['_order' => ['status' => 'desc']],
			registerSchemaPairs: [$this->pair(name: 'a'), $this->encryptedPair()]
		);

		$this->assertSame([], $results);
	}//end testASortOnAFieldNoSchemaEncryptsRuns()

	private function runBatch(string $platform, array $pairNames, array $query): array {
		$this->events = [];
		(new \OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator())->forgetRecordedRefusals();
		foreach (['columnExistsCache', 'columnTypeCache'] as $cache) {
			MagicMapperFields::set($cache, null, []);
		}

		$mapper = $this->makeMapper(platform: $platform);
		$pairs = array_map(fn (string $name): array => $this->pair(name: $name), $pairNames);

		$outcome = [];
		try {
			$method = new \ReflectionMethod(MagicMapper::class, 'runUnionBatch');
			$method->setAccessible(true);
			$outcome['rows'] = $method->invoke($mapper, new MagicUnionBatch(query: $query, registerSchemaPairs: $pairs));
		} catch (\Throwable $e) {
			$outcome['thrown'] = get_class($e) . ': ' . $e->getMessage();
		}

		$outcome['events'] = $this->events;
		return $outcome;
	}//end runBatch()

	/**
	 * Asked for its total, the statement counts every matched row in a window over the UNION and the rows drop that column.
	 *
	 * @return void
	 */
	public function testAStatementAskedForItsTotalCarriesItInAWindow(): void {
		$this->unionRows = [
			['_uuid' => 'u-1', '_schema' => 2, '_union_row_total' => '37'],
			['_uuid' => 'u-2', '_schema' => 3, '_union_row_total' => '37'],
		];
		$mapper = $this->makeMapper(platform: 'mysql');
		$pairs  = [$this->pair(name: 'a'), $this->pair(name: 'b')];

		$method = new \ReflectionMethod(MagicMapper::class, 'runUnionBatch');
		$rows   = $method->invoke($mapper, new MagicUnionBatch(query: ['_search' => 'zaak', '_limit' => 2, '_offset' => 4], registerSchemaPairs: $pairs, mode: new MagicUnionBatchMode(withTotal: true)));

		$prepared = array_values(array_filter(array_column($this->events, 'prepare')));
		$this->assertCount(1, $prepared);
		$this->assertStringStartsWith('SELECT unioned.*, COUNT(*) OVER () AS _union_row_total FROM (SELECT ', $prepared[0]);
		$this->assertMatchesRegularExpression('/\) unioned ORDER BY .+ LIMIT 2 OFFSET 4$/', $prepared[0]);
		$this->assertSame([['_uuid' => 'u-1', '_schema' => 2], ['_uuid' => 'u-2', '_schema' => 3]], $rows);
		$this->assertSame(37, $this->unionRowTotal(mapper: $mapper));
	}//end testAStatementAskedForItsTotalCarriesItInAWindow()

	/**
	 * On PostgreSQL a case-insensitive order over several tables sorts the UNION as one derived table and answers with the page and its total.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#scenario-a-case-insensitive-order-on-postgresql
	 *
	 * @return void
	 */
	public function testACaseInsensitiveOrderOnPostgresqlAnswersWithTheOrderedPageAndItsTotal(): void {
		$this->unionRows = [
			['_id' => '7', '_uuid' => 'u-1', 'title' => 'aanvraag', '_union_register_id' => '1', '_union_schema_id' => '2', '_union_row_total' => '12'],
			['_id' => '9', '_uuid' => 'u-2', 'title' => 'Besluit', '_union_register_id' => '1', '_union_schema_id' => '2', '_union_row_total' => '12'],
		];
		$mapper = $this->makeMapper(platform: 'postgres');
		$pairs  = [$this->pair(name: 'a'), $this->pair(name: 'b')];

		$mapper->searchAcrossMultipleTables(query: ['_search' => 'a', '_order' => ['title' => 'asc'], '_limit' => 2], registerSchemaPairs: $pairs);

		$prepared = array_values(array_filter(array_column($this->events, 'prepare')));
		$picking  = array_values(array_filter($prepared, static fn (string $sql): bool => str_contains($sql, ' UNION ALL ')));
		$this->assertCount(1, $picking);
		$this->assertStringStartsWith('SELECT unioned.*, COUNT(*) OVER () AS _union_row_total FROM (SELECT ', $picking[0]);
		$this->assertStringContainsString(') unioned ORDER BY LOWER(CAST("title" AS TEXT)) ASC, "title" ASC, _uuid ASC', $picking[0]);
		$this->assertSame([[7, 9]], $this->pageReads);
		$this->assertSame(['u-1', 'u-2'], $this->converted);
		$this->assertSame(12, $this->unionRowTotal(mapper: $mapper));
	}//end testACaseInsensitiveOrderOnPostgresqlAnswersWithTheOrderedPageAndItsTotal()

	/**
	 * An empty first page means nothing matched: total 0, so the caller does not count again
	 * (openspec/changes/a-search-without-hits-counts-nothing/tasks.md#task-1.2). An empty later
	 * page carries no total, so the caller counts on its own; a statement not asked for one carries no window.
	 *
	 * @return void
	 */
	public function testAnEmptyPageOrAPlainStatementCarriesNoTotal(): void {
		$this->unionRows = [];
		$mapper = $this->makeMapper(platform: 'postgres');
		$pairs  = [$this->pair(name: 'a'), $this->pair(name: 'b')];
		$method = new \ReflectionMethod(MagicMapper::class, 'runUnionBatch');

		$this->assertSame([], $method->invoke($mapper, new MagicUnionBatch(query: ['_search' => 'zaak', '_limit' => 20], registerSchemaPairs: $pairs, mode: new MagicUnionBatchMode(withTotal: true))));
		$this->assertSame(0, $this->unionRowTotal(mapper: $mapper));

		$this->assertSame([], $method->invoke($mapper, new MagicUnionBatch(query: ['_search' => 'zaak', '_limit' => 20, '_offset' => 40], registerSchemaPairs: $pairs, mode: new MagicUnionBatchMode(withTotal: true))));
		$this->assertNull($this->unionRowTotal(mapper: $mapper));

		$this->events = [];
		$method->invoke($mapper, new MagicUnionBatch(query: ['_search' => 'zaak'], registerSchemaPairs: $pairs));
		$prepared = array_values(array_filter(array_column($this->events, 'prepare')));
		$this->assertStringNotContainsString('OVER ()', $prepared[0]);
		$this->assertStringStartsWith('SELECT unioned.* FROM (SELECT ', $prepared[0]);
	}//end testAnEmptyPageOrAPlainStatementCarriesNoTotal()

	/**
	 * The total the last single-statement UNION recorded.
	 *
	 * @param MagicMapper $mapper The mapper.
	 *
	 * @return int|null
	 */
	private function unionRowTotal(MagicMapper $mapper): ?int {
		return (new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->unionRowTotal;
	}//end unionRowTotal()

	private function pair(string $name): array {
		$register = new Register();
		$register->setId(1);
		$register->setConfiguration(['schemas' => ['3' => ['magicMapping' => true]]]);
		if ($name === 'no schema') {
			return ['register' => $register];
		}

		if ($name === 'no register') {
			$schema = new Schema();
			$schema->setId(6);
			return ['schema' => $schema];
		}

		$properties = [
			'a' => ['title' => ['type' => 'string'], 'count' => ['type' => 'integer'], '$schema' => ['type' => 'string']],
			'b' => ['title' => ['type' => 'string'], 'status' => ['type' => 'string'], 'required' => ['title']],
			'c' => ['title' => ['type' => 'string']],
			'wide' => [],
		][$name];
		if ($name === 'wide') {
			for ($i = 0; $i < 1501; $i++) {
				$properties['p' . $i] = ['type' => 'string'];
			}
		}

		$schema = new Schema();
		$schema->setId(['a' => 2, 'b' => 3, 'c' => 4, 'wide' => 5][$name]);
		$schema->setSlug('schema-' . $name);
		$schema->setProperties($properties);
		return ['register' => $register, 'schema' => $schema];
	}//end pair()

	private function makeMapper(string $platform): MagicMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform === 'postgres' ? new PostgreSQLPlatform() : new MySQLPlatform());
		$db->method('prepare')->willReturnCallback(fn (string $sql): IPreparedStatement => $this->statement(sql: $sql));
		$db->method('quote')->willReturnCallback(fn ($value): string => "'" . str_replace("'", "''", (string) $value) . "'");
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use ($db): IQueryBuilder {
				$qb = $this->createMock(IQueryBuilder::class);
				$qb->method('getConnection')->willReturn($db);
				return $qb;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'debug', 'info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					unset($context['file'], $context['line']);
					$this->events[] = ['log' => $level, 'message' => $message, 'context' => $context];
				}
			);
		}

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			fn (string $key, $default = null) => ($key === 'dbtableprefix' ? 'oc_' : $default)
		);

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs(
				[
					$db,
					new MagicMapperLookups(
						$this->createMock(SchemaMapper::class),
						$this->createMock(RegisterMapper::class),
						$this->container()
					),
					new MagicMapperIdentity(
						$this->createMock(IUserSession::class),
						$this->createMock(IGroupManager::class),
						$this->createMock(IUserManager::class)
					),
					new MagicMapperRuntime(
						$config,
						$this->createMock(IAppConfig::class),
						$this->createMock(IEventDispatcher::class),
						$logger
					),
				]
			)
			->onlyMethods(['existsTableForRegisterSchema', 'ensureTableForRegisterSchema', 'getTableNameForRegisterSchema', 'convertRowToObjectEntity'])
			->getMock();

		$mapper->method('convertRowToObjectEntity')->willReturnCallback(
			function (array $row): ?ObjectEntity {
				$this->converted[] = $row['_uuid'];
				$this->convertedRows[] = $row;
				return null;
			}
		);

		$mapper->method('existsTableForRegisterSchema')->willReturnCallback(
			function (Register $register, Schema $schema): bool {
				$this->events[] = ['tableExists' => $schema->getId()];
				return in_array($schema->getId(), [2, 5], true);
			}
		);
		$mapper->method('ensureTableForRegisterSchema')->willReturnCallback(
			function (Register $register, Schema $schema): bool {
				$this->events[] = ['ensureTable' => $schema->getId()];
				return true;
			}
		);
		$mapper->method('getTableNameForRegisterSchema')->willReturnCallback(
			fn (Register $register, Schema $schema): string => 'openregister_table_1_' . $schema->getId()
		);

		return $mapper;
	}//end makeMapper()

	private function statement(string $sql): IPreparedStatement {
		$isColumns = str_contains($sql, 'information_schema');
		if ($isColumns === false) {
			$this->events[] = ['prepare' => $sql];
		}

		$rows = $this->unionRows ?? [['_uuid' => 'u-1', '_schema' => 2], ['_uuid' => 'u-2', '_schema' => 3]];
		if ($this->batchTables !== null) {
			$rows = $this->batchAnswer(sql: $sql);
		}

		if (preg_match_all('/ _id IN \(([0-9, ]+)\)/', $sql, $asked) > 0) {
			$ids = array_map('intval', explode(',', implode(',', $asked[1])));
			$this->pageReads[] = $ids;
			$rows = array_values(array_filter($this->served, static fn (array $row): bool => in_array((int) $row['_id'], $ids, true)));
		} elseif ($isColumns === false) {
			foreach ($rows as $row) {
				if (isset($row['_id']) === true) {
					$this->served[(string) $row['_id']] = $row;
				}
			}
		}

		if (str_contains($sql, 'information_schema.tables') === true) {
			$this->catalogueReads[] = $sql;
			$rows = array_map(static fn (string $table): array => ['tbl' => $table], $this->existingTables);
		} elseif ($isColumns === true) {
			$this->catalogueReads[] = $sql;
			$rows = [];
			foreach (['_id', '_uuid', '_name', '_description', '_summary', '_register', '_schema', '_created', '_updated', '_deleted', '_owner', '_organisation', 'title', 'count', 'status', 'p7'] as $column) {
				$rows[] = ['col' => $column, 'col_type' => 'text'];
			}
		}

		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(
			function () use ($statement): IResult {
				return $this->createMock(IResult::class);
			}
		);
		$statement->method('fetch')->willReturnCallback(
			function () use (&$rows) {
				return array_shift($rows) ?? false;
			}
		);
		$statement->method('fetchAll')->willReturnCallback(fn (): array => $rows);

		return $statement;
	}//end statement()

	private function container(): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): ?object => match ($id) {
				\OCA\OpenRegister\Service\DateTimeNormalizerInterface::class => $this->createMock(\OCA\OpenRegister\Service\DateTimeNormalizer::class),
				\OCA\OpenRegister\Service\ConditionMatcher::class => $this->createMock(\OCA\OpenRegister\Service\ConditionMatcher::class),
				\OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface::class => $this->createMock(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class),
				\OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface::class => new \OCA\OpenRegister\Search\Service\Search\PropertySearchProfile(),
				default => null,
			}
		);
		return $container;
	}//end container()

	/**
	 * A page past the bound holds the rows of the merged order, whichever batch owns them.
	 *
	 * @return void
	 */
	public function testAPagePastTheBoundIsTheMergedOrdersPage(): void {
		$this->batchTables = ['large' => range(0, 1799), 'small' => range(1800, 2400)];

		$this->searchManyBatches(query: ['_limit' => 3, '_offset' => 1500]);

		$this->assertSame(['u-01500', 'u-01501', 'u-01502'], $this->converted);
	}//end testAPagePastTheBoundIsTheMergedOrdersPage()

	/**
	 * A page past the bound is not cut short when one batch owns every row.
	 *
	 * @return void
	 */
	public function testAPagePastTheBoundIsWholeWhenOneBatchOwnsIt(): void {
		$this->batchTables = ['large' => range(0, 2400), 'small' => []];

		$this->searchManyBatches(query: ['_limit' => 2, '_offset' => 2100]);

		$this->assertSame(['u-02100', 'u-02101'], $this->converted);
	}//end testAPagePastTheBoundIsWholeWhenOneBatchOwnsIt()

	/**
	 * No statement reads more than the bound, and a batch that ran out is not read again.
	 *
	 * @return void
	 */
	public function testABatchIsReadInBoundedStatementsUntilItRunsOut(): void {
		$this->batchTables = ['large' => range(0, 2400), 'small' => range(2401, 2410)];

		$this->searchManyBatches(query: ['_limit' => 10, '_offset' => 2100]);

		$this->assertSame(
			[
				'large' => [[1000, 0], [1000, 1000], [110, 2000]],
				'small' => [[1000, 0]],
			],
			$this->batchReads
		);
	}//end testABatchIsReadInBoundedStatementsUntilItRunsOut()

	/**
	 * A first page stays one statement per batch, and a limit above the bound reads no further than the bound.
	 *
	 * @return void
	 */
	public function testAPageWithinTheBoundIsOneStatementPerBatch(): void {
		$this->batchTables = ['large' => range(0, 2400), 'small' => range(2401, 2410)];

		$this->searchManyBatches(query: ['_limit' => 5000]);

		$this->assertSame(['large' => [[1000, 0]], 'small' => [[1000, 0]]], $this->batchReads);
		$this->assertCount(1000, $this->converted);
	}//end testAPageWithinTheBoundIsOneStatementPerBatch()

	/**
	 * `_limit=false` stays one statement per batch, without a limit.
	 *
	 * @return void
	 */
	public function testAnUnlimitedSearchIsOneStatementPerBatch(): void {
		$this->batchTables = ['large' => range(0, 1200), 'small' => range(1201, 1210)];

		$this->searchManyBatches(query: ['_limit' => false, '_offset' => 5]);

		$this->assertCount(1206, $this->converted);
		$this->assertSame(['large' => [[null, 0]], 'small' => [[null, 0]]], $this->batchReads);
	}//end testAnUnlimitedSearchIsOneStatementPerBatch()

	/**
	 * Run a search over two batches: fifty arms in the first, one in the second.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return void
	 */
	private function searchManyBatches(array $query): void {
		$pairs = array_map(fn (int $index): array => $this->pair(name: 'a'), range(1, 51));

		$this->makeMapper(platform: 'mysql')->searchAcrossMultipleTables(query: $query, registerSchemaPairs: $pairs);
	}//end searchManyBatches()

	/**
	 * What one statement over a batch answers, read from its own LIMIT and OFFSET.
	 *
	 * @param string $sql The statement.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function batchAnswer(string $sql): array {
		if (str_contains($sql, ' _id IN (') === true) {
			return [];
		}

		$table = 'small';
		if (str_contains($sql, ' UNION ALL ') === true) {
			$table = 'large';
		}

		preg_match('/ LIMIT (\d+) OFFSET (\d+)$/', $sql, $window);
		$limit = isset($window[1]) ? (int) $window[1] : null;
		$offset = (int) ($window[2] ?? 0);
		$this->batchReads[$table][] = [$limit, $offset];

		$total = [];
		if (str_contains($sql, 'COUNT(*) OVER ()') === true) {
			$total = ['_union_row_total' => (string) count($this->batchTables[$table])];
		}

		return array_map(
			static fn (int $number): array => $total + [
				'_id' => (string) $number,
				'_uuid' => sprintf('u-%05d', $number),
				'_union_register_id' => 1,
				'_union_schema_id' => 2,
			],
			array_slice($this->batchTables[$table], $offset, $limit)
		);
	}//end batchAnswer()

	/**
	 * The page is picked on the order's columns only, then each table of the page is read once by id.
	 *
	 * @return void
	 */
	public function testAPageIsPickedOnItsKeysThenReadInFull(): void {
		$this->unionRows = [
			['_id' => '7', '_uuid' => 'u-7', 'title' => 'b', 'count' => '3', '_union_register_id' => '1', '_union_schema_id' => '2'],
			['_id' => '9', '_uuid' => 'u-9', 'title' => 'a', 'count' => '4', '_union_register_id' => '1', '_union_schema_id' => '2'],
		];

		$this->makeMapper(platform: 'mysql')->searchAcrossMultipleTables(
			query: ['_search' => 'zaak', '_order' => ['title' => 'asc']],
			registerSchemaPairs: [$this->pair(name: 'a'), $this->pair(name: 'b')]
		);

		$prepared = array_values(array_filter(array_column($this->events, 'prepare')));
		$picking  = array_values(array_filter($prepared, static fn (string $sql): bool => str_contains($sql, ' UNION ALL ')));
		$this->assertCount(1, $picking);
		$this->assertStringContainsString('CAST(`title` AS CHAR) AS `title`', $picking[0]);
		// Neither projected nor null-padded; `status` is still searched and scored in its own arm.
		$this->assertStringNotContainsString('AS `count`', $picking[0]);
		$this->assertStringNotContainsString('AS `status`', $picking[0]);
		$this->assertStringContainsString("CAST(`status` AS CHAR) COLLATE utf8mb4_unicode_ci LIKE '%zaak%'", $picking[0]);

		$this->assertSame([[7, 9]], $this->pageReads);
		$this->assertSame(['u-7', 'u-9'], $this->converted);
		// The row as the wide union arm projected it: metadata, then the whole superset in order (the
		// arm's register, schema and score are taken off before conversion), a column the table lacks as null.
		$row = $this->convertedRows[0];
		$this->assertSame('_id', array_key_first($row));
		$this->assertSame(['_tmlo', 'title', 'count', 'status'], array_slice(array_keys($row), -4));
		$this->assertSame('3', $row['count']);
		$this->assertNull($row['status']);
	}//end testAPageIsPickedOnItsKeysThenReadInFull()

	/**
	 * A row gone between picking the page and reading it is left out.
	 *
	 * @return void
	 */
	public function testARowGoneBeforeItIsReadIsLeftOut(): void {
		$this->unionRows = [
			['_id' => '7', '_uuid' => 'u-7', '_union_register_id' => '1', '_union_schema_id' => '2'],
			['_id' => '9', '_uuid' => 'u-9', '_union_register_id' => '1', '_union_schema_id' => '2'],
		];
		$mapper = $this->makeMapper(platform: 'mysql');
		$this->served = ['9' => $this->unionRows[1]];
		$method = new \ReflectionMethod(MagicMapper::class, 'unionPageInFull');

		$rows = $method->invoke($mapper, $this->unionRows, [[$this->pair(name: 'a')]], []);

		$this->assertSame(['u-9'], array_column($rows, '_uuid'));
	}//end testARowGoneBeforeItIsReadIsLeftOut()

	/**
	 * A batch over the column budget projects metadata only, so its page is not read again.
	 *
	 * @return void
	 */
	public function testAPageOverTheColumnBudgetIsNotReadAgain(): void {
		$this->unionRows = [['_id' => '7', '_uuid' => 'u-7', '_union_register_id' => '1', '_union_schema_id' => '5']];

		$this->makeMapper(platform: 'postgres')->searchAcrossMultipleTables(
			query: ['_search' => 'zaak'],
			registerSchemaPairs: [$this->pair(name: 'wide'), $this->pair(name: 'a')]
		);

		$this->assertSame([], $this->pageReads);
		$this->assertSame(['u-7'], $this->converted);
	}//end testAPageOverTheColumnBudgetIsNotReadAgain()

	/**
	 * A search over many batches takes its total from each batch's first statement, and runs no count.
	 *
	 * @return void
	 */
	public function testAManyBatchTotalIsTheSumOfTheBatchesWindowCounts(): void {
		$this->batchTables = ['large' => range(0, 1799), 'small' => range(1800, 2400)];
		$mapper = $this->makeMapper(platform: 'mysql');
		$pairs  = array_map(fn (int $index): array => $this->pair(name: 'a'), range(1, 51));

		$mapper->searchAcrossMultipleTables(query: ['_limit' => 3, '_offset' => 1500], registerSchemaPairs: $pairs);

		$this->assertSame(2401, (new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->unionRowTotal);
		$prepared = array_values(array_filter(array_column($this->events, 'prepare')));
		$this->assertSame([], array_values(array_filter($prepared, static fn (string $sql): bool => str_contains($sql, 'SUM(cnt)'))));
		$this->assertSame(2, count(array_filter($prepared, static fn (string $sql): bool => str_contains($sql, 'COUNT(*) OVER ()'))));
	}//end testAManyBatchTotalIsTheSumOfTheBatchesWindowCounts()

	/**
	 * An ordered search over more than one batch projects only the ordered column, sums the window counts and runs no count.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#scenario-an-ordered-search-over-several-batches
	 *
	 * @return void
	 */
	public function testAnOrderedSearchOverSeveralBatchesProjectsTheOrderAndSumsTheWindowCounts(): void {
		$this->batchTables = ['large' => range(0, 1799), 'small' => range(1800, 2400)];
		$mapper = $this->makeMapper(platform: 'mysql');
		$pairs  = array_map(fn (int $index): array => $this->pair(name: ['b', 'a'][$index % 2]), range(1, 51));

		$mapper->searchAcrossMultipleTables(
			query: ['_search' => 'e', '_order' => ['title' => 'asc'], '_limit' => 3, '_offset' => 1500],
			registerSchemaPairs: $pairs
		);

		$this->assertSame(2401, (new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->unionRowTotal);
		$prepared = array_values(array_filter(array_column($this->events, 'prepare')));
		$this->assertSame([], array_values(array_filter($prepared, static fn (string $sql): bool => str_contains($sql, 'SUM(cnt)'))));
		$windowed = array_values(array_filter($prepared, static fn (string $sql): bool => str_contains($sql, 'COUNT(*) OVER ()')));
		$this->assertSame(2, count($windowed));
		foreach ($windowed as $sql) {
			$this->assertStringContainsString('AS `title`', $sql);
			$this->assertStringNotContainsString('AS `count`', $sql);
			$this->assertStringNotContainsString('AS `status`', $sql);
		}
	}//end testAnOrderedSearchOverSeveralBatchesProjectsTheOrderAndSumsTheWindowCounts()

	/**
	 * One batch that cannot tell its total leaves the total to the caller.
	 *
	 * @return void
	 */
	public function testABatchWithoutItsTotalLeavesTheTotalUnknown(): void {
		$method = new \ReflectionMethod(MagicMapper::class, 'unionBatchTotal');
		$mapper = $this->makeMapper(platform: 'mysql');

		$this->assertSame(7, $method->invoke($mapper, 3, 4));
		$this->assertNull($method->invoke($mapper, 3, null));
		$this->assertNull($method->invoke($mapper, null, 4));
	}//end testABatchWithoutItsTotalLeavesTheTotalUnknown()

	/**
	 * A page spanning two tables is read again in one statement, one arm per table.
	 *
	 * @return void
	 */
	public function testAPageOverTwoTablesIsReadAgainInOneStatement(): void {
		$this->unionRows = [
			['_id' => '7', '_uuid' => 'u-7', '_union_register_id' => '1', '_union_schema_id' => '2'],
			['_id' => '9', '_uuid' => 'u-9', '_union_register_id' => '1', '_union_schema_id' => '3'],
		];

		$this->makeMapper(platform: 'mysql')->searchAcrossMultipleTables(
			query: ['_search' => 'zaak'],
			registerSchemaPairs: [$this->pair(name: 'a'), $this->pair(name: 'b')]
		);

		$prepared = array_values(array_filter(array_column($this->events, 'prepare')));
		$reads    = array_values(array_filter($prepared, static fn (string $sql): bool => str_contains($sql, ' _id IN (')));
		$this->assertCount(1, $reads);
		$this->assertStringContainsString('FROM oc_openregister_table_1_2 WHERE', $reads[0]);
		$this->assertStringContainsString(' UNION ALL SELECT ', $reads[0]);
		$this->assertStringContainsString('FROM oc_openregister_table_1_3 WHERE', $reads[0]);
		$this->assertSame([[7, 9]], $this->pageReads);
		$this->assertSame(['u-7', 'u-9'], $this->converted);
	}//end testAPageOverTwoTablesIsReadAgainInOneStatement()

	/**
	 * Existence comes from one information_schema.tables read; a table it does not return stays unknown.
	 *
	 * @return void
	 */
	public function testTableExistenceIsReadForEveryPairAtOnce(): void {
		$this->existingTables = ['oc_openregister_table_1_2', 'OC_OPENREGISTER_TABLE_1_4'];
		$mapper = $this->makeMapper(platform: 'mysql');
		$method = new \ReflectionMethod(MagicMapper::class, 'primeTableExistenceForPairs');

		$method->invoke($mapper, [$this->pair(name: 'a'), $this->pair(name: 'b'), $this->pair(name: 'c')]);

		$memo = (new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->tableExists;
		$this->assertSame(['openregister_table_1_2' => true, 'openregister_table_1_4' => true], $memo);
		$this->assertCount(1, $this->catalogueReads);
		$this->assertStringStartsWith('SELECT table_name AS tbl FROM information_schema.tables WHERE table_name IN (?, ?, ?)', $this->catalogueReads[0]);

		// Known tables are not read again, and one unknown table keeps the one-table path.
		$method->invoke($mapper, [$this->pair(name: 'a'), $this->pair(name: 'b')]);
		$this->assertCount(1, $this->catalogueReads);
	}//end testTableExistenceIsReadForEveryPairAtOnce()

	/**
	 * The search reads the columns of only the tables that hold rows.
	 *
	 * @return void
	 */
	public function testColumnsAreReadOnlyForTheTablesThatGetAnArm(): void {
		foreach (['columnExistsCache', 'columnTypeCache'] as $cache) {
			MagicMapperFields::set($cache, null, []);
		}

		$this->existingTables = ['oc_openregister_table_1_2', 'oc_openregister_table_1_3', 'oc_openregister_table_1_4'];
		// The row probe answers with the first two tables; the third holds no row.
		$this->unionRows = [
			['_id' => '7', '_uuid' => 'u-7', '_union_register_id' => '1', '_union_schema_id' => '2', 'probe_index' => 0],
			['_id' => '9', '_uuid' => 'u-9', '_union_register_id' => '1', '_union_schema_id' => '3', 'probe_index' => 1],
		];

		$this->makeMapper(platform: 'mysql')->searchAcrossMultipleTables(
			query: ['_search' => 'zaak'],
			registerSchemaPairs: [$this->pair(name: 'a'), $this->pair(name: 'b'), $this->pair(name: 'c')]
		);

		// The batched column read (the one-table reads after it are this mock's: its rows carry no table name).
		$columnReads = array_values(
			array_filter(
				$this->catalogueReads,
				static fn (string $sql): bool => str_contains($sql, 'information_schema.columns WHERE table_name IN (')
			)
		);
		$this->assertStringStartsWith('SELECT table_name AS tbl FROM information_schema.tables', $this->catalogueReads[0]);
		$this->assertCount(1, $columnReads);
		$this->assertStringContainsString('WHERE table_name IN (?, ?) AND', $columnReads[0]);
	}//end testColumnsAreReadOnlyForTheTablesThatGetAnArm()
}//end class
