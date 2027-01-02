<?php

/**
 * SchemaMapper keeps its identifier probes across requests.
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

use OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperOptions;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Tests\Support\ResultRowReaderTrait;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\MagicCatalogueCacheTest;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IMemcache;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A second request finds a schema without a query; a schema write makes the next one probe again.
 *
 * Each "request" is a fresh mapper after MagicCatalogueCache::reset(); the caches live on between them.
 */
class SchemaMapperProbeAcrossRequestsTest extends TestCase {
	use ResultRowReaderTrait;

	private const ROW = [
		'id' => 7,
		'uuid' => 'uuid-seven',
		'slug' => 'seven',
		'title' => 'Seven',
		'application' => 'app',
		'updated' => '2026-12-12 10:00:00',
		'description' => 'The stored row',
	];

	/**
	 * The select clause of every query that ran.
	 *
	 * @var list<string>
	 */
	private array $queries = [];

	/**
	 * The host-local cache double.
	 *
	 * @var IMemcache
	 */
	private IMemcache $local;

	/**
	 * The distributed cache double.
	 *
	 * @var IMemcache
	 */
	private IMemcache $shared;

	protected function setUp(): void {
		parent::setUp();
		MagicCatalogueCache::reset();
		$this->local  = MagicCatalogueCacheTest::memoryCache();
		$this->shared = MagicCatalogueCacheTest::memoryCache();
	}//end setUp()

	protected function tearDown(): void {
		MagicCatalogueCache::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A mapper for one request.
	 *
	 * @param bool $distributed Whether the host has a distributed cache.
	 *
	 * @return SchemaMapper
	 */
	private function request(bool $distributed = true): SchemaMapper {
		MagicCatalogueCache::reset();

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('isAvailable')->willReturn($distributed);
		$factory->method('createLocal')->willReturn($this->local);
		$factory->method('createDistributed')->willReturn($this->shared);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('1.0.0');

		return new SchemaMapper(
			db: $db,
			tenancy: new TenancyServices(
				organisationMapper: $this->createMock(OrganisationMapper::class),
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			appConfig: $appConfig,
			services: new SchemaMapperServices(
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				validator: $this->createMock(PropertyValidatorHandler::class),
				logger: $this->createMock(LoggerInterface::class),
				options: new SchemaMapperOptions(cacheFactory: $factory)
			)
		);
	}//end request()

	/**
	 * A query builder over schema 7: a probe answers its narrow columns, `*` the whole row.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$selected   = [];
		$parameters = [];

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('eq');
		$expr->method('in')->willReturn('in');
		$expr->method('orX')->willReturn($this->createMock(ICompositeExpression::class));
		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('lower')->willReturn($this->createMock(IQueryFunction::class));

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('func')->willReturn($func);
		$qb->method('createFunction')->willReturn($this->createMock(IQueryFunction::class));
		$qb->method('createNamedParameter')->willReturnCallback(
			static function (mixed $value) use (&$parameters): string {
				$parameters[] = $value;
				return ':p'.count($parameters);
			}
		);
		$qb->method('select')->willReturnCallback(
			static function (...$columns) use (&$selected, &$qb): IQueryBuilder {
				$selected = $columns;
				return $qb;
			}
		);
		foreach (['from', 'where', 'andWhere', 'orderBy', 'addOrderBy', 'setMaxResults'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('getSQL')->willReturnCallback(
			static function () use (&$selected): string {
				return 'SELECT '.implode(',', $selected);
			}
		);
		$qb->method('getParameters')->willReturnCallback(
			static function () use (&$parameters): array {
				return $parameters;
			}
		);
		$qb->method('getParameterTypes')->willReturn([]);
		$qb->method('executeQuery')->willReturnCallback(
			function () use (&$selected, &$parameters): IResult {
				$this->queries[] = implode(',', $selected);
				$rows = [];
				if (in_array(7, $parameters, true) === true) {
					$rows = [array_intersect_key(self::ROW, array_flip($selected))];
					if ($selected === ['*']) {
						$rows = [self::ROW];
					}
				}

				$result = $this->createMock(IResult::class);
				$this->stubRowReader(result: $result, next: static function () use (&$rows) {
					return (array_shift($rows) ?? false);
				});
				$result->method('fetchAll')->willReturnCallback(static function () use (&$rows): array {
					$all  = $rows;
					$rows = [];
					return $all;
				});
				$result->method('closeCursor')->willReturn(true);
				return $result;
			}
		);

		return $qb;
	}//end queryBuilder()

	/**
	 * A later request finds the schema without a query: the probe and the row both come from the caches.
	 *
	 * @return void
	 */
	public function testALaterRequestFindsTheSchemaWithoutAQuery(): void {
		$this->assertSame('The stored row', $this->request()->find(7, [], true, false)->getDescription());
		$this->assertSame(['id,uuid,slug,title,application,updated', '*'], $this->queries);

		$this->assertSame('The stored row', $this->request()->find(7, [], true, false)->getDescription());
		$this->assertCount(2, $this->queries);
	}//end testALaterRequestFindsTheSchemaWithoutAQuery()

	/**
	 * After a schema write the next request probes again.
	 *
	 * @return void
	 */
	public function testAWriteMakesTheNextRequestProbeAgain(): void {
		$this->request()->find(7, [], true, false);
		$this->request()->clearFindCache(schemaId: 7);
		$this->request()->find(7, [], true, false);

		$this->assertSame(
			['id,uuid,slug,title,application,updated', '*', 'id,uuid,slug,title,application,updated', '*'],
			$this->queries
		);
	}//end testAWriteMakesTheNextRequestProbeAgain()

	/**
	 * Without a distributed cache every request probes, as before.
	 *
	 * @return void
	 */
	public function testWithoutADistributedCacheEveryRequestProbes(): void {
		$this->request(distributed: false)->find(7, [], true, false);
		$this->request(distributed: false)->find(7, [], true, false);

		$this->assertSame(['id,uuid,slug,title,application,updated', '*', 'id,uuid,slug,title,application,updated'], $this->queries);
	}//end testWithoutADistributedCacheEveryRequestProbes()
}//end class
