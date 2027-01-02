<?php

/**
 * The query and the buckets of a single-table terms facet, call by call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetLazyParts;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Every query-builder call a terms facet over one magic table makes, and the facet built from the rows.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetFieldLabel::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\FacetLabelLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeletedLens::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TermsFacetUnion::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Support\FilterParams::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableTermsFacet::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\FacetColumnFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\FacetResults::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TermsFacetTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MagicFacetHandlerTableTermsTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const KNOWN = '0d4a0f1e-5b8c-4c1e-9a7d-3f2b6c8e9a01';

	private const OTHER = '7e2c9b41-1d3a-4f6e-8b5c-2a9d0e7f4c12';

	private const UNKNOWN = '9f8e7d6c-5b4a-4321-8fed-cba987654321';

	/**
	 * Every information_schema probe, one table name per probe.
	 *
	 * @var array<int, string>
	 */
	private array $probes = [];

	/**
	 * Every name lookup, one list of ids per call.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $lookups = [];

	/**
	 * Every debug and warning message logged.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * A handler over a recording connection.
	 *
	 * @param array<string, mixed> $world columns (table => columns), rows (row sets in query order), filtered (bool).
	 *
	 * @return MagicFacetHandler The handler.
	 */
	private function handler(array $world): MagicFacetHandler {
		$this->queuedRows = $world['rows'] ?? [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQLPlatform::class));
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($world): IPreparedStatement {
				if (($world['probeFails'] ?? false) === true) {
					throw new RuntimeException('permission denied for information_schema');
				}

				$statement = $this->createMock(IPreparedStatement::class);
				$statement->method('execute')->willReturnCallback(
					function (array $params) use ($statement, $world): IResult {
						$this->probes[] = $params[0];
						$rows = array_map(static fn (string $col): array => ['col' => $col], $world['columns'][$params[0]] ?? []);
						$rows[] = false;
						$statement->method('fetch')->willReturnOnConsecutiveCalls(...$rows);
						return $this->createMock(IResult::class);
					}
				);
				return $statement;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->messages[] = $level . ': ' . $message;
				}
			);
		}

		$cacheHandler = $this->createMock(CacheHandler::class);
		$cacheHandler->method('getMultipleObjectNames')->willReturnCallback(
			function (array $ids): array {
				$this->lookups[] = array_values($ids);
				return array_intersect_key([self::KNOWN => 'Ontvangen', self::OTHER => 'Afgehandeld'], array_flip($ids));
			}
		);

		$searchHandler = null;
		if (($world['filtered'] ?? false) === true) {
			$searchHandler = $this->createMock(MagicSearchHandler::class);
			$searchHandler->method('buildFilteredQuery')->willReturnCallback(
				function (array $query, MagicReadTable $table) {
					$qb = $this->recordingBuilder();
					$this->queryLog[] = '#' . $this->builderCount . ' buildFilteredQuery(' . $this->renderArgs([$query, $table->schema->getId(), $table->tableName, $table->registerId]) . ')';
					return $qb;
				}
			);
		}

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('nc_');

		$services  = [ObjectNameCacheInterface::class => $cacheHandler, IConfig::class => $config];
		if (isset($world['labelCache']) === true) {
			$services[ICacheFactory::class] = $world['labelCache'];
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(fn (string $id): bool => isset($services[$id]));
		$container->method('get')->willReturnCallback(
			fn (string $id): object => $services[$id] ?? throw new RuntimeException('Not in this test container: ' . $id)
		);

		return new MagicFacetHandler(
			db: $db,
			logger: $logger,
			searchHandler: $searchHandler,
			lazy: new MagicFacetLazyParts(container: $container)
		);
	}//end handler()

	/**
	 * A register with id 7.
	 *
	 * @return Register The register.
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(7);
		return $register;
	}//end register()

	/**
	 * A schema with id 3 and the given properties.
	 *
	 * @param array<string, array> $properties The property definitions.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	/**
	 * The facets without the timing block.
	 *
	 * @param array<string, mixed> $facets The facets.
	 *
	 * @return array<string, mixed> The facets.
	 */
	private function withoutMetrics(array $facets): array {
		unset($facets['_metrics']);
		return $facets;
	}//end withoutMetrics()

	/**
	 * Without a search handler the facet builds its own query: the deleted
	 * lens, @self filters, object filters and the search term, with UUID
	 * buckets named in one lookup and the NULL group as the missing bucket.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-facet-counts-exclude-deleted-objects
	 * @e2e deletion-audit-trail::facet-counts-exclude-deleted-objects
	 *
	 * @return void
	 */
	public function testAnObjectFieldFacetBuildsItsOwnFilteredQuery(): void {
		$schema = $this->schema(
			[
				'status' => ['type' => 'string', 'format' => 'uuid', '$ref' => 'status'],
				'tags' => ['type' => 'array'],
				'title' => ['type' => 'string'],
			]
		);
		$facets = $this->handler(
			[
				'columns' => ['nc_openregister_table_7_3' => ['status', 'tags', 'title', '_owner']],
				'rows' => [
					[
						['facet_value' => null, 'doc_count' => '4'],
						['facet_value' => '["' . self::KNOWN . '","' . self::UNKNOWN . '"]', 'doc_count' => '2'],
						['facet_value' => self::KNOWN, 'doc_count' => '3'],
						['facet_value' => 'open', 'doc_count' => '1'],
					],
				],
			]
		)->getSimpleFacets(
			self::facetTarget('openregister_table_7_3', $this->register(), $schema),
			[
				'_facets' => ['status' => ['type' => 'terms', 'title' => 'Status']],
				'@self' => ['owner' => 'alice', 'missing' => 'x', 'organisation' => ['o1', 'o2']],
				'tags' => 'red',
				'title' => ['a', 'b'],
				'_search' => ' Zaak ',
			]
		);

		$this->assertSame(
			[
				'status' => [
					'type' => 'terms',
					'buckets' => [
						['key' => self::KNOWN, 'results' => 5, 'label' => 'Ontvangen'],
						['key' => self::UNKNOWN, 'results' => 2, 'label' => '9f8e7d6c...'],
						['key' => 'open', 'results' => 1, 'label' => 'open'],
					],
					'missing' => ['results' => 4],
					'title' => 'Status',
				],
			],
			$this->withoutMetrics($facets)
		);
		$this->assertSame(
			[
				'#1 selectAlias(status, facet_value)',
				'#1 addSelect(COUNT(*) as doc_count)',
				'#1 from(openregister_table_7_3, NULL)',
				'#1 groupBy(status)',
				'#1 orderBy(CASE WHEN status IS NULL THEN 0 ELSE 1 END, ASC)',
				'#1 addOrderBy(doc_count, DESC)',
				'#1 setMaxResults(10000)',
				'#1 andWhere(_deleted IS NULL)',
				'#1 param :p1 = alice, 2',
				'#1 expr.eq(_owner, :p1, NULL)',
				'#1 andWhere(eq(_owner, :p1, NULL))',
				'#1 param :p2 = ["red"], 2',
				'#1 andWhere(tags::jsonb @> :p2)',
				'#1 param :p3 = ["a","b"], 102',
				'#1 expr.in(title, :p3, NULL)',
				'#1 andWhere(in(title, :p3, NULL))',
				'#1 expr.orX()',
				'#1 param :p4 = %zaak%, 2',
				'#1 expr.like(LOWER(status), :p4, NULL)',
				'#1 param :p5 = %Zaak%, 2',
				'#1 param :p6 = %zaak%, 2',
				'#1 expr.like(LOWER(title), :p6, NULL)',
				'#1 param :p7 = %Zaak%, 2',
				'#1 andWhere(orX()+[LOWER(status) ILIKE LOWER(:p5), LOWER(title) ILIKE LOWER(:p7)])',
				'#1 executeQuery()',
			],
			$this->queryLog
		);
		$this->assertSame(['nc_openregister_table_7_3'], $this->probes);
		$this->assertSame([[self::KNOWN, self::UNKNOWN]], $this->lookups);
	}//end testAnObjectFieldFacetBuildsItsOwnFilteredQuery()

	/**
	 * With a search handler the facet groups the handler's filtered query on
	 * the aliased column, and the register is handed on. No unfiltered query is
	 * built beside it: that one used to be built on every call and thrown away.
	 *
	 * @return void
	 */
	public function testWithASearchHandlerTheFilteredQueryIsGrouped(): void {
		$schema = $this->schema(['status' => ['type' => 'string']]);
		$facets = $this->handler(
			[
				'columns' => ['nc_openregister_table_7_3' => ['status']],
				'filtered' => true,
				'rows' => [[['facet_value' => 'open', 'doc_count' => '6'], ['facet_value' => 'closed', 'doc_count' => '2']]],
			]
		)->getSimpleFacets(self::facetTarget('openregister_table_7_3', $this->register(), $schema), ['_facets' => ['status' => ['type' => 'terms']], 'q' => 1]);

		$this->assertSame(
			[
				'status' => [
					'type' => 'terms',
					'buckets' => [
						['key' => 'open', 'results' => 6, 'label' => 'open'],
						['key' => 'closed', 'results' => 2, 'label' => 'closed'],
					],
					'missing' => ['results' => 0],
				],
			],
			$this->withoutMetrics($facets)
		);
		$this->assertSame(
			[
				'#1 buildFilteredQuery({"q":1}, 3, openregister_table_7_3, 7)',
				'#1 selectAlias(t.status, facet_value)',
				'#1 addSelect(COUNT(*) as doc_count)',
				'#1 groupBy(t.status)',
				'#1 orderBy(CASE WHEN t.status IS NULL THEN 0 ELSE 1 END, ASC)',
				'#1 addOrderBy(doc_count, DESC)',
				'#1 setMaxResults(10000)',
				'#1 executeQuery()',
			],
			$this->queryLog,
			'only the search handler\'s query is built; no unfiltered query is built beside it and thrown away'
		);
		$this->assertSame([], $this->lookups);
	}//end testWithASearchHandlerTheFilteredQueryIsGrouped()

	/**
	 * A metadata facet labels through the field label, not the batch lookup,
	 * and a repeated facet is served from the per-request cache.
	 *
	 * @return void
	 */
	public function testAMetadataFacetLabelsPerValueAndIsCached(): void {
		$handler = $this->handler(
			[
				'columns' => ['nc_openregister_table_7_3' => ['_owner']],
				'rows' => [[['facet_value' => self::OTHER, 'doc_count' => '2'], ['facet_value' => 'bob', 'doc_count' => '1']]],
			]
		);
		$query = ['_facets' => ['@self' => ['owner' => ['type' => 'terms']]]];
		$first = $handler->getSimpleFacets(self::facetTarget('openregister_table_7_3', $this->register(), $this->schema([])), $query);
		$second = $handler->getSimpleFacets(self::facetTarget('openregister_table_7_3', $this->register(), $this->schema([])), $query);

		$expected = [
			'@self' => [
				'owner' => [
					'type' => 'terms',
					'buckets' => [
						['key' => self::OTHER, 'results' => 2, 'label' => 'Afgehandeld'],
						['key' => 'bob', 'results' => 1, 'label' => 'bob'],
					],
					'missing' => ['results' => 0],
				],
			],
		];
		$this->assertSame($expected, $this->withoutMetrics($first));
		$this->assertSame($expected, $this->withoutMetrics($second));
		$this->assertSame(
			[
				'#1 selectAlias(_owner, facet_value)',
				'#1 addSelect(COUNT(*) as doc_count)',
				'#1 from(openregister_table_7_3, NULL)',
				'#1 groupBy(_owner)',
				'#1 orderBy(CASE WHEN _owner IS NULL THEN 0 ELSE 1 END, ASC)',
				'#1 addOrderBy(doc_count, DESC)',
				'#1 setMaxResults(10000)',
				'#1 andWhere(_deleted IS NULL)',
				'#1 executeQuery()',
			],
			$this->queryLog
		);
		$this->assertSame(1, $this->builderCount);
		$this->assertSame([[self::OTHER]], $this->lookups);
	}//end testAMetadataFacetLabelsPerValueAndIsCached()

	/**
	 * A property that names an integration reference type is never looked up
	 * as an object name: its UUID values are their own label.
	 *
	 * @return void
	 */
	public function testAReferenceTypePropertyIsNotLookedUp(): void {
		$schema = $this->schema(['group' => ['type' => 'string', 'referenceType' => 'nextcloud-group']]);
		$facets = $this->handler(
			[
				'columns' => ['nc_openregister_table_7_3' => ['group']],
				'rows' => [[['facet_value' => self::KNOWN, 'doc_count' => '1']]],
			]
		)->getSimpleFacets(self::facetTarget('openregister_table_7_3', $this->register(), $schema), ['_facets' => ['group' => ['type' => 'terms']]]);

		$this->assertSame(
			['group' => ['type' => 'terms', 'buckets' => [['key' => self::KNOWN, 'results' => 1, 'label' => self::KNOWN]], 'missing' => ['results' => 0]]],
			$this->withoutMetrics($facets)
		);
		$this->assertSame(
			[
				'#1 selectAlias(group, facet_value)',
				'#1 addSelect(COUNT(*) as doc_count)',
				'#1 from(openregister_table_7_3, NULL)',
				'#1 groupBy(group)',
				'#1 orderBy(CASE WHEN group IS NULL THEN 0 ELSE 1 END, ASC)',
				'#1 addOrderBy(doc_count, DESC)',
				'#1 setMaxResults(10000)',
				'#1 andWhere(_deleted IS NULL)',
				'#1 executeQuery()',
			],
			$this->queryLog
		);
		$this->assertSame([], $this->lookups);
	}//end testAReferenceTypePropertyIsNotLookedUp()

	/**
	 * A column the table lacks gives an empty facet without a query, and
	 * the empty result is cached too.
	 *
	 * @return void
	 */
	public function testAMissingColumnGivesAnEmptyFacetWithoutAQuery(): void {
		$handler = $this->handler(['columns' => ['nc_openregister_table_7_3' => ['title']]]);
		$query = ['_facets' => ['status' => ['type' => 'terms']]];
		$first = $handler->getSimpleFacets(self::facetTarget('openregister_table_7_3', $this->register(), $this->schema([])), $query);
		$second = $handler->getSimpleFacets(self::facetTarget('openregister_table_7_3', $this->register(), $this->schema([])), $query);

		$expected = ['status' => ['type' => 'terms', 'buckets' => [], 'missing' => ['results' => 0]]];
		$this->assertSame($expected, $this->withoutMetrics($first));
		$this->assertSame($expected, $this->withoutMetrics($second));
		$this->assertSame([], $this->queryLog);
		$this->assertSame(['debug: [MagicFacetHandler] Column does not exist for facet'], $this->messages);
	}//end testAMissingColumnGivesAnEmptyFacetWithoutAQuery()

	/**
	 * A schema without string properties searches the metadata columns, only those the table has.
	 *
	 * @return void
	 */
	public function testASearchWithoutStringPropertiesLooksInTheMetadataColumnsTheTableHas(): void {
		$this->handler(
			[
				'columns' => ['nc_openregister_table_7_3' => ['status', '_name', '_summary']],
				'rows' => [[['facet_value' => 'open', 'doc_count' => '1']]],
			]
		)->getSimpleFacets(
			self::facetTarget('openregister_table_7_3', $this->register(), $this->schema(['aantal' => ['type' => 'integer']])),
			['_facets' => ['status' => ['type' => 'terms']], '_search' => 'Lantaarnpaal']
		);

		$searched = array_values(preg_grep('/^#1 expr\.like\(/', $this->queryLog));
		$this->assertSame(['#1 expr.like(LOWER(_name), :p1, NULL)', '#1 expr.like(LOWER(_summary), :p3, NULL)'], $searched, 'the uuid column the table lacks is skipped');
		$this->assertContains('#1 andWhere(orX()+[LOWER(_name) ILIKE LOWER(:p2), LOWER(_summary) ILIKE LOWER(:p4)])', $this->queryLog);
	}//end testASearchWithoutStringPropertiesLooksInTheMetadataColumnsTheTableHas()

	/**
	 * A table name that already carries the instance prefix is probed as it
	 * is, not with the prefix doubled, so its columns are found.
	 *
	 * @return void
	 */
	public function testAnAlreadyPrefixedTableIsProbedWithoutADoubledPrefix(): void {
		$facets = $this->handler(
			[
				'columns' => ['nc_openregister_table_7_3' => ['status']],
				'rows' => [[['facet_value' => 'open', 'doc_count' => '2']]],
			]
		)->getSimpleFacets(
			self::facetTarget('nc_openregister_table_7_3', $this->register(), $this->schema(['status' => ['type' => 'string']])),
			['_facets' => ['status' => ['type' => 'terms']]]
		);

		$this->assertSame(['nc_openregister_table_7_3'], $this->probes);
		$this->assertSame([['key' => 'open', 'results' => 2, 'label' => 'open']], $facets['status']['buckets']);
	}//end testAnAlreadyPrefixedTableIsProbedWithoutADoubledPrefix()

	/**
	 * A column probe that fails is logged and the facet comes back empty, without a query.
	 *
	 * @return void
	 */
	public function testAFailedColumnProbeIsLoggedAndGivesAnEmptyFacet(): void {
		$facets = $this->handler(['probeFails' => true])->getSimpleFacets(
			self::facetTarget('openregister_table_7_3', $this->register(), $this->schema([])),
			['_facets' => ['status' => ['type' => 'terms']]]
		);

		$this->assertSame(['status' => ['type' => 'terms', 'buckets' => [], 'missing' => ['results' => 0]]], $this->withoutMetrics($facets));
		$this->assertSame([], $this->queryLog);
		$this->assertSame(
			['warning: [MagicFacetHandler] Failed to check column existence', 'debug: [MagicFacetHandler] Column does not exist for facet'],
			$this->messages
		);
	}//end testAFailedColumnProbeIsLoggedAndGivesAnEmptyFacet()

	/**
	 * #4705: a label stored under the old caller-less distributed key is never served.
	 *
	 * The labels come from the object name cache, which filters them by the
	 * caller's read right, on every request; the handler neither reads nor
	 * writes the old `openregister_facet_labels` entries.
	 *
	 * @return void
	 */
	public function testLabelsAreNotSharedThroughADistributedCache(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->expects($this->never())->method('createDistributed');
		$world = [
			'columns' => ['nc_openregister_table_7_3' => ['status']],
			'labelCache' => $factory,
		];
		$schema = $this->schema(['status' => ['type' => 'string', 'format' => 'uuid', '$ref' => 'status']]);
		$query = ['_facets' => ['status' => ['type' => 'terms']]];
		$rows = [['facet_value' => self::UNKNOWN, 'doc_count' => '2'], ['facet_value' => self::OTHER, 'doc_count' => '1']];

		$first = $this->handler($world + ['rows' => [$rows]])->getSimpleFacets(self::facetTarget('openregister_table_7_3', $this->register(), $schema), $query);
		$second = $this->handler($world + ['rows' => [$rows]])->getSimpleFacets(self::facetTarget('openregister_table_7_3', $this->register(), $schema), $query);

		$this->assertCount(2, $this->lookups, 'each request asks the name cache, which applies the caller\'s read check');
		$labels = array_column($second['status']['buckets'], 'label', 'key');
		$this->assertSame('Afgehandeld', $labels[self::OTHER]);
		$this->assertSame(substr(self::UNKNOWN, 0, 8) . '...', $labels[self::UNKNOWN], 'a uuid the name cache does not admit gets the short-uuid label');
		$this->assertSame(array_column($first['status']['buckets'], 'label'), array_column($second['status']['buckets'], 'label'));
	}//end testLabelsAreNotSharedThroughADistributedCache()

	/**
	 * The facet target of one magic table.
	 *
	 * @return MagicTableTarget
	 */
	private static function facetTarget(string $tableName, Register $register, Schema $schema): MagicTableTarget {
		$target            = new MagicTableTarget(register: $register, schema: $schema);
		$target->tableName = $tableName;
		return $target;
	}//end facetTarget()
}//end class
