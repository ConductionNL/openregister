<?php

/**
 * Golden test for SchemaMapper::find().
 *
 * Records the query each lookup builds, the log lines it writes, which rows the
 * request cache answers and what it returns or throws, for numeric, slug and
 * uuid identifiers, both flags and a row that exists before or after the
 * filters. Re-record with UPDATE_GOLDEN=1.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesTrait(\OCA\OpenRegister\Db\MultiTenancyTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ParentReference::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyMerge::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDelta::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\MappingMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdentifierArms::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
class SchemaMapperFindGoldenTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const FIXTURE = __DIR__ . '/fixtures/schema-mapper-find-golden.json';

	private const ROW = ['id' => 7, 'uuid' => 'UUID-Seven', 'slug' => 'Seven-Slug', 'title' => 'Seven', 'application' => 'app'];

	private const TWIN = ['id' => 9, 'uuid' => 'UUID-Nine', 'slug' => 'Seven-Slug', 'title' => 'Nine', 'application' => ''];

	private array $logs = [];

	private static function cases(): array {
		$found = [[self::ROW]];
		$cases = [];
		foreach (['7', 7, 'Seven-Slug', 'uuid-seven', '7abc'] as $id) {
			foreach ([[false, false], [true, false], [false, true], [true, true]] as [$rbac, $mt]) {
				$cases[var_export($id, true) . ' rbac ' . var_export($rbac, true) . ' mt ' . var_export($mt, true)] = [$id, $rbac, $mt, $found];
			}
		}

		$cases['missing'] = ['missing', false, false, [[]]];
		$cases['missing numeric'] = ['12', true, true, [[]]];
		$cases['missing rbac only'] = ['13', true, false, [[]]];
		$cases['ambiguous slug'] = ['Seven-Slug', false, false, [[self::ROW, self::TWIN]]];
		$cases['null slug and uuid'] = ['7', false, false, [[['id' => 7, 'uuid' => null, 'slug' => null]]]];

		return $cases;
	}//end cases()

	public function testFindMatchesGolden(): void {
		$actual = [];
		foreach (self::cases() as $name => [$id, $rbac, $mt, $rows]) {
			$this->queryLog = [];
			$this->logs = [];
			$this->builderCount = 0;
			$this->parameterCount = 0;
			$this->queuedRows = $rows;
			$mapper = $this->makeMapper();
			$outcome = [];
			try {
				$schema = $mapper->find($id, [], $rbac, $mt);
				$outcome['found'] = $schema->getId();
			} catch (\Exception $e) {
				$outcome['thrown'] = get_class($e) . ': ' . $e->getMessage();
			}

			$cache = (new \ReflectionProperty(SchemaMapper::class, 'findCache'))->getValue($mapper);
			$outcome['cacheKeys'] = $cache->keys();
			$outcome['queries'] = $this->queryLog;
			$outcome['logs'] = $this->logs;

			// A second lookup by every cached key, under either RBAC flag, must be answered without a query.
			$this->queryLog = [];
			foreach ($cache->keys() as $key) {
				[$cachedId, $m] = explode(':', $key);
				foreach (['0', '1'] as $r) {
					$mapper->find($cachedId, [], $r === '1', $m === '1');
				}
			}

			$outcome['queriesOnCacheHit'] = count($this->queryLog);
			$actual[$name] = $outcome;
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
	}//end testFindMatchesGolden()

	/**
	 * findInIds() builds the same identifier query as find(), narrowed to a set
	 * of ids. The calls are compared as a sorted list: the clause order of a
	 * query builder does not change the SQL it renders.
	 */
	public function testFindInIdsMatchesGolden(): void {
		$cases = [
			'numeric in set' => ['7', [7, 9, 'x', 0], [[self::ROW]]],
			'int in set' => [7, [7], [[self::ROW]]],
			'slug in set' => ['Seven-Slug', ['7', '9'], [[self::ROW]]],
			'no match' => ['other', [7], [[]]],
			'empty set' => ['7', ['x', -1], []],
		];
		$actual = [];
		foreach ($cases as $name => [$id, $ids, $rows]) {
			$this->queryLog = [];
			$this->logs = [];
			$this->builderCount = 0;
			$this->parameterCount = 0;
			$this->queuedRows = $rows;
			$schema = $this->makeMapper()->findInIds($id, $ids);
			$queries = $this->queryLog;
			sort($queries);
			$actual[$name] = ['found' => $schema?->getId(), 'queries' => $queries];
		}

		$fixture = __DIR__ . '/fixtures/schema-mapper-find-in-ids-golden.json';
		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents($fixture, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$this->assertSame(json_decode((string) file_get_contents($fixture), true), $actual);
	}//end testFindInIdsMatchesGolden()

	/**
	 * A preload reads every asked id in one query and answers find() without the organisation filter from it.
	 *
	 * @return void
	 */
	public function testAPreloadAnswersUnfilteredFindsByIdWithOneQuery(): void {
		$this->queryLog = [];
		$this->queuedRows = [[self::ROW, ['id' => 8, 'uuid' => 'UUID-Eight', 'slug' => 'Eight-Slug', 'title' => 'Eight', 'application' => 'app']]];
		$mapper = $this->makeMapper();

		$mapper->preloadUnfiltered(ids: [7, '8', 7, 'x', 0]);

		$executed = array_values(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, 'executeQuery()')));
		$this->assertCount(1, $executed);
		$this->assertNotEmpty(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, '[7,8]')));

		$this->queryLog = [];
		$this->assertSame(7, $mapper->find(7, [], false, false)->getId());
		$this->assertSame(8, $mapper->find('8', [], false, false)->getId());
		$this->assertSame([], $this->queryLog);

		// The filtered key and other identifiers are not preloaded: they keep their own lookup.
		$cache = (new \ReflectionProperty(SchemaMapper::class, 'findCache'))->getValue($mapper);
		$this->assertSame(['7:0', '8:0'], $cache->keys());
	}//end testAPreloadAnswersUnfilteredFindsByIdWithOneQuery()

	/**
	 * Fewer than two ids to read, or ids already cached, read nothing.
	 *
	 * @return void
	 */
	public function testAPreloadOfOneOrOfCachedIdsReadsNothing(): void {
		$this->queryLog = [];
		$this->queuedRows = [[self::ROW, ['id' => 8, 'uuid' => 'UUID-Eight', 'slug' => 'Eight-Slug', 'title' => 'Eight', 'application' => 'app']]];
		$mapper = $this->makeMapper();

		$mapper->preloadUnfiltered(ids: [7]);
		$this->assertSame([], $this->queryLog);

		$mapper->preloadUnfiltered(ids: [7, 8]);
		$this->queryLog = [];
		$mapper->preloadUnfiltered(ids: [8, 7, 7]);
		$this->assertSame([], $this->queryLog);
	}//end testAPreloadOfOneOrOfCachedIdsReadsNothing()

	/**
	 * A filtered preload reads which ids the organisation filter lets through, then those
	 * schemas in one query, and answers find() with and without the filter from them.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 *
	 * @return void
	 */
	public function testAFilteredPreloadAnswersFindsWithTheOrganisationFilter(): void {
		$this->queryLog = [];
		$eight = ['id' => 8, 'uuid' => 'UUID-Eight', 'slug' => 'Eight-Slug', 'title' => 'Eight', 'application' => 'app'];
		$this->queuedRows = [[['id' => 7], ['id' => 8]], [self::ROW, $eight]];
		$mapper = $this->makeMapper();

		$mapper->preloadFiltered(ids: [7, '8', 7, 'x', 0]);

		$executed = array_values(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, 'executeQuery()')));
		$this->assertCount(2, $executed);
		$this->assertNotEmpty(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, '[7,8]')));

		$this->queryLog = [];
		$this->assertSame(7, $mapper->find(7)->getId());
		$this->assertSame(8, $mapper->find('8')->getId());
		$this->assertSame(8, $mapper->find('Eight-Slug')->getId());
		$this->assertSame(7, $mapper->find(7, [], false, false)->getId());
		$this->assertSame([], $this->queryLog);

		$cache = (new \ReflectionProperty(SchemaMapper::class, 'findCache'))->getValue($mapper);
		$keys  = $cache->keys();
		sort($keys);
		$this->assertSame(['7:0', '7:1', '8:0', '8:1', 'eight-slug:1', 'seven-slug:1', 'uuid-eight:1', 'uuid-seven:1'], array_map('strtolower', $keys));
	}//end testAFilteredPreloadAnswersFindsWithTheOrganisationFilter()

	/**
	 * An id the organisation filter refuses is not remembered: find() reads it itself, as before.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 *
	 * @return void
	 */
	public function testAFilteredPreloadLeavesARefusedIdToFind(): void {
		$this->queryLog = [];
		$this->queuedRows = [[['id' => 7]], [self::ROW], [], [], []];
		$mapper = $this->makeMapper();

		$mapper->preloadFiltered(ids: [7, 9]);
		$this->queryLog = [];

		$this->assertSame(7, $mapper->find(7)->getId());
		$this->assertSame([], $this->queryLog);
		try {
			$mapper->find(9);
			$this->fail('A refused id must not be found.');
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			$this->assertNotSame([], $this->queryLog);
		}
	}//end testAFilteredPreloadLeavesARefusedIdToFind()

	/**
	 * Nothing visible, fewer than two ids, or ids already cached under the filter read no schemas.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 *
	 * @return void
	 */
	public function testAFilteredPreloadOfOneCachedOrInvisibleIdsReadsNoSchemas(): void {
		$this->queryLog = [];
		$this->queuedRows = [[]];
		$mapper = $this->makeMapper();

		$mapper->preloadFiltered(ids: [7]);
		$this->assertSame([], $this->queryLog);

		$mapper->preloadFiltered(ids: [7, 8]);
		$executed = array_values(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, 'executeQuery()')));
		$this->assertCount(1, $executed);

		$this->queuedRows = [[['id' => 7], ['id' => 8]], [self::ROW, ['id' => 8, 'uuid' => 'U8', 'slug' => 's8', 'title' => 'E']]];
		$mapper->preloadFiltered(ids: [7, 8]);
		$this->queryLog = [];
		$mapper->preloadFiltered(ids: [8, 7]);
		$this->assertSame([], $this->queryLog);
	}//end testAFilteredPreloadOfOneCachedOrInvisibleIdsReadsNoSchemas()

	/**
	 * A schema whose composition cannot be resolved does not fail the preload; it is left to find().
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 *
	 * @return void
	 */
	public function testAPreloadLeavesASchemaWithABrokenCompositionToFind(): void {
		$broken = ['id' => 8, 'uuid' => 'UUID-Eight', 'slug' => 'Eight-Slug', 'title' => 'Eight', 'application' => 'app', 'one_of' => '["Eight-Slug"]'];

		foreach (['unfiltered' => [[self::ROW, $broken]], 'filtered' => [[['id' => 7], ['id' => 8]], [self::ROW, $broken]]] as $mode => $rows) {
			$this->queryLog   = [];
			$this->queuedRows = $rows;
			$mapper           = $this->makeMapper();

			if ($mode === 'filtered') {
				$mapper->preloadFiltered(ids: [7, 8]);
			} else {
				$mapper->preloadUnfiltered(ids: [7, 8]);
			}

			$cache = (new \ReflectionProperty(SchemaMapper::class, 'findCache'))->getValue($mapper);
			$keys  = array_map('strtolower', $cache->keys());
			$this->assertContains('7:0', $keys, $mode);
			$this->assertNotContains('8:0', $keys, $mode);
			$this->assertNotContains('8:1', $keys, $mode);
		}
	}//end testAPreloadLeavesASchemaWithABrokenCompositionToFind()

	private function makeMapper(): SchemaMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'debug', 'info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					unset($context['file'], $context['line'], $context['error']);
					$this->logs[] = ['log' => $level, 'message' => $message, 'context' => $context];
				}
			);
		}

		return new SchemaMapper(
			db: $db,
			tenancy: new TenancyServices(
				organisationMapper: $this->createMock(OrganisationMapper::class),
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			appConfig: $this->createMock(IAppConfig::class),
			services: new SchemaMapperServices(
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				validator: $this->createMock(PropertyValidatorHandler::class),
				logger: $logger
			)
		);
	}//end makeMapper()
}//end class
