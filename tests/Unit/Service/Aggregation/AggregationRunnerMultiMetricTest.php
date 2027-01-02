<?php

/**
 * Unit tests for multi-metric aggregation requests (REQ-AGG-102).
 *
 * A `metrics` list (`[{metric}, {metric, field}, ...]`) computes every
 * requested metric in one call; each result carries a `values` map keyed
 * by {@see AggregationQuery::metricResponseKey()} (`count`, `sum_price`, …)
 * instead of a single scalar `value`. Covers: ungrouped, single-field
 * grouped, multi-field grouped, the PHP-fallback path, and the "any single
 * metric bails natively → the whole multi-metric attempt falls through to
 * PHP" contract documented on `AggregationRunner::tryNativeMultiMetric()`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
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
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\IUserSession;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * No `covers` metadata, deliberately — `beStrictAboutCoverageMetadata="true"`
 * discards the coverage of any test that touches a collaborator it did not
 * name, and naming two was still not enough. See
 * {@see AggregationJoinAndCompositeGroupByTest} and #2847.
 */
class AggregationRunnerMultiMetricTest extends TestCase {

	/**
	 * Five rows across two statuses; `amount` drives the sum/avg/min/max
	 * metrics. open: [10, 20] (sum=30, avg=15); in-progress: [30]; total
	 * sum = 30 + 20 + ... — see per-test comments for the exact arithmetic.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function dataset(): array {
		return [
			['status' => 'open',        'amount' => 10, 'isDraft' => false],
			['status' => 'open',        'amount' => 20, 'isDraft' => true],
			['status' => 'in-progress', 'amount' => 5,  'isDraft' => false],
		];
	}

	// -----------------------------------------------------------------------
	// Native path (SQLite: grouped and ungrouped both run as SQL).
	// -----------------------------------------------------------------------

	/**
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-count-and-sum-in-one-call
	 */
	public function testNativeGroupedMultiMetricCarriesValuesMap(): void {
		$runner = $this->makeNativeRunner();

		$result = $runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(
				metric: 'count',
				layout: new AggregationLayout(
					groupBy: ['field' => 'status'],
					metrics: [
					['metric' => 'count'],
					['metric' => 'sum', 'field' => 'amount'],
				]
				)
			)
		);

		$this->assertSame('sqlite', $result['backend']);
		$folded = [];
		foreach ($result['groups'] as $group) {
			$this->assertArrayHasKey('key', $group);
			$this->assertArrayHasKey('values', $group);
			$this->assertArrayNotHasKey('value', $group, 'multi-metric groups MUST carry `values`, not `value`');
			// SQLite's native SUM() returns an int for whole-number columns
			// (unlike Postgres's ::numeric cast, which always yields a
			// float) — cast for a type-agnostic comparison, same convention
			// AggregationRunnerMultiFieldGroupByTest::foldMulti() uses.
			$folded[(string)$group['key']] = [
				'count' => $group['values']['count'],
				'sum_amount' => (float)$group['values']['sum_amount'],
			];
		}

		$this->assertSame(['count' => 2, 'sum_amount' => 30.0], $folded['open']);
		$this->assertSame(['count' => 1, 'sum_amount' => 5.0], $folded['in-progress']);

	}//end testNativeGroupedMultiMetricCarriesValuesMap()

	/**
	 * An ungrouped multi-metric ask runs as SQL on SQLite too, one statement
	 * per metric, with the same figures the PHP path computes.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-an-ungrouped-figure-runs-as-sql-on-every-supported-database
	 */
	public function testNativeUngroupedMultiMetricRunsAsSqlOnSqlite(): void {
		$runner = $this->makeNativeRunner();

		$result = $runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(
				metric: 'count',
				layout: new AggregationLayout(
					metrics: [
					['metric' => 'count'],
					['metric' => 'sum', 'field' => 'amount'],
				]
				)
			)
		);

		$this->assertSame('sqlite', $result['backend']);
		$this->assertSame(3, $result['values']['count']);
		$this->assertEquals(35.0, $result['values']['sum_amount']);
		$this->assertArrayNotHasKey('value', $result);

	}//end testNativeUngroupedMultiMetricRunsAsSqlOnSqlite()

	/**
	 * A boolean filter from the query string counts the rows the list
	 * endpoint counts, on the native path and on the PHP path alike.
	 *
	 * The SQLite table stores the flag as an integer, as MySQL's TINYINT
	 * does, so the text 'true' compared as text would match the false rows.
	 *
	 * @param string $runner  The runner factory.
	 * @param string $backend The backend the figure comes from.
	 * @param string $value   The filter value as the query string carries it.
	 * @param int    $count   The rows the list endpoint counts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-a-boolean-filter-counts-what-the-list-endpoint-counts
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-true-does-not-match-the-false-rows-on-mysql
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('booleanFilterCases')]
	public function testABooleanFilterCountsWhatTheListCounts(string $runner, string $backend, string $value, int $count): void {
		$result = $this->{$runner}()->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(metric: 'count', filter: ['isDraft' => $value])
		);

		$this->assertSame($backend, $result['backend']);
		$this->assertSame($count, $result['value']);
	}//end testABooleanFilterCountsWhatTheListCounts()

	/**
	 * Both paths, both spellings.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: int}>
	 */
	public static function booleanFilterCases(): array {
		return [
			'native true'  => ['makeNativeRunner', 'sqlite', 'true', 1],
			'native false' => ['makeNativeRunner', 'sqlite', 'false', 2],
			'native 1'     => ['makeNativeRunner', 'sqlite', '1', 1],
			'php true'     => ['makePhpFallbackRunner', 'php-fallback', 'true', 1],
			'php false'    => ['makePhpFallbackRunner', 'php-fallback', 'false', 2],
			'php 0'        => ['makePhpFallbackRunner', 'php-fallback', '0', 2],
		];
	}//end booleanFilterCases()

	// -----------------------------------------------------------------------
	// PHP-fallback path (forced via an unrecognised platform).
	// -----------------------------------------------------------------------

	public function testPhpFallbackUngroupedMultiMetric(): void {
		$runner = $this->makePhpFallbackRunner();

		$result = $runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(
				metric: 'count',
				layout: new AggregationLayout(
					metrics: [
					['metric' => 'count'],
					['metric' => 'sum', 'field' => 'amount'],
					['metric' => 'avg', 'field' => 'amount'],
				]
				)
			)
		);

		$this->assertSame('php-fallback', $result['backend']);
		$this->assertSame(3, $result['values']['count']);
		$this->assertSame(35.0, $result['values']['sum_amount']);
		$this->assertEqualsWithDelta(35.0 / 3.0, $result['values']['avg_amount'], 0.0001);

	}//end testPhpFallbackUngroupedMultiMetric()

	/**
	 * A per-metric `condition` scopes ONE figure to a subset of the rows.
	 *
	 * This is the debit/credit split: two sums over the SAME field, separated
	 * only by another column. Dataset is open:[10,20] and in-progress:[5], so
	 * an unconditioned sum is 35 and the two conditioned ones are 30 and 5.
	 *
	 * Without the feature both entries derive `sum_amount`, the second
	 * overwrites the first, and the caller gets ONE unconditioned 35 where it
	 * asked for two figures — a plausible number, not an error.
	 *
	 * @return void
	 */
	public function testConditionalMetricsSplitTheRows(): void {
		$result = $this->makePhpFallbackRunner()->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(
				metric: 'sum',
				field: 'amount',
				layout: new AggregationLayout(
					metrics: [
					[
						'metric' => 'sum',
						'field' => 'amount',
						'condition' => ['status' => 'open'],
						'as' => 'openTotal',
					],
					[
						'metric' => 'sum',
						'field' => 'amount',
						'condition' => ['status' => 'in-progress'],
						'as' => 'wipTotal',
					],
					['metric' => 'sum', 'field' => 'amount'],
				]
				)
			)
		);

		$this->assertSame('php-fallback', $result['backend']);
		$this->assertSame(30.0, $result['values']['openTotal'], 'open: 10 + 20');
		$this->assertSame(5.0, $result['values']['wipTotal'], 'in-progress: 5');
		$this->assertSame(35.0, $result['values']['sum_amount'], 'unconditioned total');

	}//end testConditionalMetricsSplitTheRows()

	/**
	 * A conditional spec never takes the native path.
	 *
	 * The native path aggregates every entry over the same filtered row set and
	 * keys from metric+field, so it would drop the condition and collide the
	 * aliases — answering wrongly and fast. It must bail to PHP instead.
	 *
	 * @return void
	 */
	public function testConditionalMetricsRefuseTheNativePath(): void {
		$result = $this->makeNativeRunner()->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(
				metric: 'sum',
				field: 'amount',
				layout: new AggregationLayout(
					groupBy: ['status'],
					metrics: [
					[
						'metric' => 'sum',
						'field' => 'amount',
						'condition' => ['status' => 'open'],
						'as' => 'openTotal',
					],
					['metric' => 'count'],
				]
				)
			)
		);

		$this->assertSame(
			'php-fallback',
			$result['backend'],
			'a conditional metric MUST fall back to PHP, not run natively and drop the condition'
		);

	}//end testConditionalMetricsRefuseTheNativePath()

	public function testPhpFallbackGroupedMultiMetric(): void {
		$runner = $this->makePhpFallbackRunner();

		$result = $runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(
				metric: 'count',
				layout: new AggregationLayout(
					groupBy: ['field' => 'status'],
					metrics: [
					['metric' => 'count'],
					['metric' => 'sum', 'field' => 'amount'],
				]
				)
			)
		);

		$folded = [];
		foreach ($result['groups'] as $group) {
			$folded[(string)$group['key']] = $group['values'];
		}

		$this->assertSame(['count' => 2, 'sum_amount' => 30.0], $folded['open']);
		$this->assertSame(['count' => 1, 'sum_amount' => 5.0], $folded['in-progress']);

	}//end testPhpFallbackGroupedMultiMetric()

	// -----------------------------------------------------------------------
	// Legacy single-metric requests are unaffected (regression).
	// -----------------------------------------------------------------------

	public function testLegacySingleMetricRequestStillReturnsScalarValue(): void {
		$runner = $this->makePhpFallbackRunner();

		$result = $runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(metric: 'count')
		);

		$this->assertSame(3, $result['value']);
		$this->assertArrayNotHasKey('values', $result);

	}//end testLegacySingleMetricRequestStillReturnsScalarValue()

	public function testOneElementMetricsListBehavesLikeLegacySingleMetric(): void {
		$runner = $this->makePhpFallbackRunner();

		$result = $runner->runAdhoc(
			register: $this->makeRegister(),
			schema: $this->makeSchema(),
			query: AggregationQuery::create(
				metric: 'count',
				layout: new AggregationLayout(
					metrics: [['metric' => 'count']]
				)
			)
		);

		$this->assertSame(3, $result['value']);
		$this->assertArrayNotHasKey('values', $result);

	}//end testOneElementMetricsListBehavesLikeLegacySingleMetric()

	// -----------------------------------------------------------------------
	// Helpers.
	// -----------------------------------------------------------------------

	/**
	 * Runner whose IDBConnection executes real SQL against an in-memory
	 * SQLite database seeded with {@see dataset()}.
	 *
	 * @return AggregationRunner
	 */
	private function makeNativeRunner(): AggregationRunner {
		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->exec('CREATE TABLE "oc_register_1_schema_x" ("_deleted" TEXT, "_archived" TEXT, "_status" TEXT, "_organisation" TEXT, "status" TEXT, "amount" INTEGER, "is_draft" INTEGER)');
		$insert = $pdo->prepare('INSERT INTO "oc_register_1_schema_x" ("_deleted", "_organisation", "status", "amount", "is_draft") VALUES (NULL, ?, ?, ?, ?)');
		foreach ($this->dataset() as $row) {
			$insert->execute(['__no_active_org__', $row['status'], $row['amount'], (int) $row['isDraft']]);
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(SqlitePlatform::class));
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($pdo): IPreparedStatement {
				$pdoStmt = $pdo->prepare(str_replace('*PREFIX*', 'oc_', $sql));
				$stmt = $this->createMock(IPreparedStatement::class);
				$stmt->method('execute')->willReturnCallback(
					function ($bindings = []) use ($pdoStmt): IResult {
						$pdoStmt->execute(($bindings ?? []));
						return $this->createMock(IResult::class);
					}
				);
				$stmt->method('fetch')->willReturnCallback(static fn () => $pdoStmt->fetch(PDO::FETCH_ASSOC));
				return $stmt;
			}
		);

		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->method('getTableNameForRegisterSchema')->willReturn('register_1_schema_x');

		$entities = [];
		foreach ($this->dataset() as $row) {
			$entity = new ObjectEntity();
			$entity->setObject($row);
			$entities[] = $entity;
		}

		$magicMapper->method('findAllInRegisterSchemaTable')->willReturn($entities);

		return $this->makeRunner(db: $db, magicMapper: $magicMapper);
	}//end makeNativeRunner()

	/**
	 * Runner whose platform is unrecognised (forcing the PHP fallback).
	 *
	 * @return AggregationRunner
	 */
	private function makePhpFallbackRunner(): AggregationRunner {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(AbstractPlatform::class));

		$entities = [];
		foreach ($this->dataset() as $row) {
			$entity = new ObjectEntity();
			$entity->setObject($row);
			$entities[] = $entity;
		}

		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->method('findAllInRegisterSchemaTable')->willReturn($entities);
		$magicMapper->method('getTableNameForRegisterSchema')->willReturn('register_1_schema_x');

		return $this->makeRunner(db: $db, magicMapper: $magicMapper);
	}//end makePhpFallbackRunner()

	private function makeRunner(IDBConnection $db, MagicMapper $magicMapper): AggregationRunner {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$organisationService = $this->createMock(OrganisationService::class);
		$organisationService->method('getActiveOrganisation')->willReturn(null);

		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->method('hasPermission')->willReturn(true);

		$cache = $this->createMock(AggregationCache::class);
		$cache->method('get')->willReturn(null);

		$translationHandler = $this->createMock(TranslationHandler::class);
		$translationHandler->method('getTranslatableProperties')->willReturn([]);

		$languageService = $this->createMock(LanguageService::class);
		$languageService->method('shouldReturnAllTranslations')->willReturn(false);

		return new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $magicMapper),
					db: $db
				),
				cache: $cache
			),
			access: new AggregationAccess(
				permissionHandler: $permissionHandler,
				organizationHandler: $this->orgHandlerScopedTo('__no_active_org__')
			),
			caller: new AggregationCaller(
				userSession: $userSession,
				organisationService: $organisationService,
				placeholders: new PlaceholderResolver($userSession)
			),
			presentation: new AggregationPresentation(
				translationHandler: $translationHandler,
				languageService: $languageService
			)
		);

	}//end makeRunner()

	private function makeRegister(): Register {
		$register = new Register();
		$register->setSlug('bookkeeping');
		$register->setSchemas([1]);
		return $register;
	}//end makeRegister()

	private function makeSchema(): Schema {
		$schema = new Schema();
		$schema->setSlug('items');
		$schema->setId(1);
		$schema->setProperties(
			[
				'status'  => ['type' => 'string'],
				'amount'  => ['type' => 'number'],
				'isDraft' => ['type' => 'boolean'],
			]
		);
		return $schema;
	}//end makeSchema()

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
