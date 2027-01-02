<?php

/**
 * Unit tests for the ad-hoc cache integration in
 * `AggregationRunner::runAdhoc()`.
 *
 * Covers:
 *  - Cache miss falls through to the underlying dispatch and stores the result.
 *  - Cache hit short-circuits the dispatch and flips `cached: true` in the envelope.
 *  - Identical queries hit the same cache entry; differing queries miss.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationSlot;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\AggregationReads;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationAccess;
use OCA\OpenRegister\Service\Aggregation\AggregationCaller;
use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * No `covers` metadata, deliberately — `beStrictAboutCoverageMetadata="true"`
 * discards the coverage of any test that touches a collaborator it did not
 * name. See {@see AggregationJoinAndCompositeGroupByTest} and #2847.
 */
class AggregationRunnerAdhocCacheTest extends TestCase {

	private MagicMapper&MockObject $magicMapper;
	private RegisterMapper&MockObject $registerMapper;
	private SchemaMapper&MockObject $schemaMapper;
	private PlaceholderResolver $placeholderResolver;
	private IDBConnection&MockObject $db;
	private AggregationCache&MockObject $cache;
	private PermissionHandler&MockObject $permissionHandler;
	private IUserSession&MockObject $userSession;
	private OrganisationService&MockObject $organisationService;
	private TranslationHandler&MockObject $translationHandler;
	private LanguageService&MockObject $languageService;
	private AggregationRunner $runner;

	protected function setUp(): void {
		parent::setUp();

		$this->magicMapper = $this->createMock(MagicMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->cache = $this->createMock(AggregationCache::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->organisationService = $this->createMock(OrganisationService::class);
		$this->translationHandler = $this->createMock(TranslationHandler::class);
		$this->languageService = $this->createMock(LanguageService::class);
		$this->placeholderResolver = new PlaceholderResolver($this->userSession);

		$this->userSession->method('getUser')->willReturn(null);
		$this->organisationService->method('getActiveOrganisation')->willReturn(null);
		$this->permissionHandler->method('hasPermission')->willReturn(true);

		// Default: no translatable properties (projection is a no-op) and
		// do not request all translations. Individual tests override these.
		$this->translationHandler->method('getTranslatableProperties')->willReturn([]);
		$this->languageService->method('shouldReturnAllTranslations')->willReturn(false);

		// Wire a Postgres platform mock so detectDatabasePlatform() can
		// resolve cleanly when the runner annotates the cache-write
		// envelope's `backend` field. The PHP-fallback path is exercised
		// because tryNativeAggregation() returns null on the empty table
		// name (next setUp lines), but detectDatabasePlatform is still
		// called outside that branch.
		$this->db->method('getDatabasePlatform')->willReturn(
			$this->createMock(PostgreSQLPlatform::class)
		);

		// Force the PHP-fallback path by returning an empty table name —
		// tryNativeAggregation returns null on empty table name, then the
		// runner calls bucketInPhp() which hydrates magicMapper's empty
		// findAllInRegisterSchemaTable() result.
		$this->magicMapper->method('getTableNameForRegisterSchema')->willReturn('');
		$this->magicMapper->method('findAllInRegisterSchemaTable')->willReturn([]);

		$this->runner = new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->magicMapper),
					db: $this->db
				),
				cache: $this->cache
			),
			access: new AggregationAccess(
				permissionHandler: $this->permissionHandler,
				organizationHandler: $this->orgHandlerScopedTo('__no_active_org__')
			),
			caller: new AggregationCaller(
				userSession: $this->userSession,
				organisationService: $this->organisationService,
				placeholders: $this->placeholderResolver
			),
			presentation: new AggregationPresentation(
				translationHandler: $this->translationHandler,
				languageService: $this->languageService
			)
		);

	}//end setUp()

	/**
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-cache-miss-populates-second-call-hits
	 */
	public function testCacheHitFlipsCachedFlagAndSkipsDispatch(): void {
		$stored = ['groups' => [['key' => '2026-05-01T00:00:00Z', 'value' => 7]], 'backend' => 'postgres', 'cached' => false];

		// Cache hit: getAdhoc returns the stored envelope; the runner MUST
		// NOT execute the underlying dispatch (magicMapper::findAll would
		// be called by bucketInPhp on a miss; assert it's not called).
		$this->cache->method('get')->willReturn($stored);
		$this->magicMapper->expects($this->never())->method('findAllInRegisterSchemaTable');
		$this->cache->expects($this->never())->method('set');

		$query = AggregationQuery::create(
			metric: 'count',
			layout: new AggregationLayout(
				dateBucket: ['field' => 'created', 'start' => '2026-05-01T00:00:00Z', 'end' => '2026-05-22T00:00:00Z', 'gap' => 'day']
			)
		);

		$result = $this->runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: $query
		);

		$this->assertSame([['key' => '2026-05-01T00:00:00Z', 'value' => 7]], $result['groups']);
		$this->assertTrue($result['cached'], 'cache hit MUST flip cached flag to true');
		$this->assertSame('postgres', $result['backend']);

	}//end testCacheHitFlipsCachedFlagAndSkipsDispatch()

	/**
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-cache-miss-populates-second-call-hits
	 */
	public function testCacheMissPopulatesCacheWithEnvelope(): void {
		// Cache miss: dispatch runs, envelope is written back via setAdhoc.
		$this->cache->method('get')->willReturn(null);

		$stored = null;
		$this->cache->expects($this->once())
			->method('set')
			->willReturnCallback(function ($_slot, array $result) use (&$stored) {
				$stored = $result;
			});

		$query = AggregationQuery::create(
			metric: 'count',
			layout: new AggregationLayout(
				dateBucket: ['field' => 'created', 'start' => '2026-05-01T00:00:00Z', 'end' => '2026-05-22T00:00:00Z', 'gap' => 'day']
			)
		);

		$result = $this->runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: $query
		);

		$this->assertFalse($result['cached'], 'cache miss MUST emit cached=false');
		$this->assertSame('php-fallback', $result['backend'], 'empty table forces PHP fallback');
		$this->assertIsArray($stored);
		$this->assertSame($result, $stored, 'envelope written to cache MUST equal envelope returned to caller');

	}//end testCacheMissPopulatesCacheWithEnvelope()

	public function testCachePassesResolvedQueryToBothGetAndSet(): void {
		$capturedGet = null;
		$capturedSet = null;
		$this->cache->method('get')->willReturnCallback(function (AggregationSlot $slot) use (&$capturedGet) {
			$capturedGet = $slot;
			return null;
		});
		$this->cache->method('set')->willReturnCallback(function (AggregationSlot $slot) use (&$capturedSet) {
			$capturedSet = $slot;
		});

		$query = AggregationQuery::create(
			metric: 'count',
			filter: ['status' => 'open']
		);

		$this->runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: $query
		);

		$this->assertNotNull($capturedGet);
		$this->assertNotNull($capturedSet);
		$this->assertSame(
			[$capturedGet->registerSlug, $capturedGet->schemaSlug, $capturedGet->name, $capturedGet->filter],
			[$capturedSet->registerSlug, $capturedSet->schemaSlug, $capturedSet->name, $capturedSet->filter],
			'cache read and cache write MUST use the same slot of the resolved query'
		);

	}//end testCachePassesResolvedQueryToBothGetAndSet()

	/**
	 * Task 2: a grouped aggregation on a `translatable: true` field MUST
	 * project each group `key` to the negotiated display language instead
	 * of returning the raw language-keyed map. Exercised through a cache
	 * hit (the projection runs after the cache boundary) with a REAL
	 * TranslationHandler + LanguageService so the language chain / fallback
	 * logic is genuinely driven, not mocked.
	 *
	 * Covers both wire shapes: the native SQL path returns a JSON string,
	 * the PHP-fallback path returns an associative array.
	 *
	 * @return void
	 */
	public function testGroupedTranslatableKeysProjectToNegotiatedLanguage(): void {
		$languageService = new LanguageService();
		$translationHandler = new TranslationHandler(
			$languageService,
			$this->createMock(\Psr\Log\LoggerInterface::class)
		);

		$runner = new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->magicMapper),
					db: $this->db
				),
				cache: $this->cache
			),
			access: new AggregationAccess(
				permissionHandler: $this->permissionHandler,
				organizationHandler: $this->orgHandlerScopedTo('__no_active_org__')
			),
			caller: new AggregationCaller(
				userSession: $this->userSession,
				organisationService: $this->organisationService,
				placeholders: $this->placeholderResolver
			),
			presentation: new AggregationPresentation(
				translationHandler: $translationHandler,
				languageService: $languageService
			)
		);

		// Group keys come back raw from the DB: native SQL as a JSON string,
		// PHP-fallback as a real associative array. Both must project.
		$stored = [
			'groups' => [
				['key' => '{"nl":"Open","en":"Open case"}', 'value' => 5],
				['key' => ['nl' => 'Gesloten', 'en' => 'Closed'], 'value' => 2],
			],
			'backend' => 'postgres',
			'cached' => false,
		];
		$this->cache->method('get')->willReturn($stored);

		$query = AggregationQuery::create(
			metric: 'count',
			layout: new AggregationLayout(
				groupBy: ['field' => 'stage']
			)
		);

		$result = $runner->runAdhoc(
			register: $this->makeTranslatableRegister(),
			schema: $this->makeTranslatableSchema(),
			query: $query
		);

		$keys = array_column($result['groups'], 'key');
		$this->assertSame(
			['Open', 'Gesloten'],
			$keys,
			'translatable group keys MUST project to the negotiated (default nl) language'
		);

	}//end testGroupedTranslatableKeysProjectToNegotiatedLanguage()

	/**
	 * A schema whose `stage` property is translatable.
	 *
	 * @return Schema
	 */
	private function makeTranslatableSchema(): Schema {
		$schema = new Schema();
		$schema->setSlug('cases');
		$schema->setId(2);
		$schema->setProperties(
			[
				'stage' => [
					'type' => 'string',
					'translatable' => true,
				],
			]
		);
		return $schema;
	}//end makeTranslatableSchema()

	/**
	 * A register whose default/only language is Dutch.
	 *
	 * @return Register
	 */
	private function makeTranslatableRegister(): Register {
		$register = new Register();
		$register->setSlug('caseregister');
		$register->setSchemas([2]);
		// Default language is derived from the first entry in languages.
		$register->setLanguages(['nl', 'en']);
		return $register;
	}//end makeTranslatableRegister()

	private function makeSchema(): Schema {
		$schema = new Schema();
		$schema->setSlug('calllogs');
		$schema->setId(1);
		return $schema;
	}//end makeSchema()

	private function makeRegister(): Register {
		$register = new Register();
		$register->setSlug('openconnector');
		$register->setSchemas([1]);
		return $register;
	}//end makeRegister()


	/**
	 * A MagicOrganizationHandler that reports the caller scoped to exactly one
	 * organisation. The fixtures in these tests seed rows carrying that same
	 * value in `_organisation`, so the rendered predicate matches them — which
	 * is what the old hard-coded `_organisation = :activeOrg` did implicitly.
	 *
	 * @param string $orgUuid The organisation the caller is scoped to.
	 *
	 * @return MagicOrganizationHandler
	 */
	private function orgHandlerScopedTo(string $orgUuid): MagicOrganizationHandler {
		$handler = $this->createMock(MagicOrganizationHandler::class);
		$handler->method('resolveOrganizationScope')->willReturn(
			['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => [$orgUuid]]
		);

		return $handler;
	}//end orgHandlerScopedTo()

}//end class
