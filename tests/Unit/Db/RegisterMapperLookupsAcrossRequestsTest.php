<?php

/**
 * RegisterMapper keeps its register lookups across requests.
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
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperServices;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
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
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A second request answers a register lookup from the cache; a register write makes it read again.
 *
 * Each "request" is a fresh mapper after MagicCatalogueCache::reset(), which is
 * what a new PHP request starts from; the caches live on between them.
 */
class RegisterMapperLookupsAcrossRequestsTest extends TestCase {
	use ResultRowReaderTrait;

	/**
	 * The SQL of every query the registers table answered.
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
	 * @param bool $withCache Whether the container holds a cache factory.
	 *
	 * @return RegisterMapper
	 */
	private function request(bool $withCache = true): RegisterMapper {
		MagicCatalogueCache::reset();

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createLocal')->willReturn($this->local);
		$factory->method('createDistributed')->willReturn($this->shared);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => ($withCache === true && $id === ICacheFactory::class ? $factory : null)
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('1.0.0');

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());

		return new RegisterMapper(
			db: $db,
			tenancy: new TenancyServices(
				organisationMapper: $this->createMock(OrganisationMapper::class),
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			appConfig: $appConfig,
			services: new RegisterMapperServices(
				schemaMapper: $this->createMock(SchemaMapper::class),
				container: $container,
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}//end request()

	/**
	 * A query builder over two registers, 3 (schemas 5 and 7) and 4 (schema 7).
	 *
	 * The SQL it reports names what was selected and the parameters it was given.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$selected   = [];
		$parameters = [];

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('eq');
		$expr->method('orX')->willReturn($this->createMock(ICompositeExpression::class));
		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('lower')->willReturn($this->createMock(IQueryFunction::class));

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('func')->willReturn($func);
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
		foreach (['from', 'where', 'andWhere', 'orderBy', 'setMaxResults'] as $chain) {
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
				$this->queries[] = 'SELECT '.implode(',', $selected);
				$rows = [
					['id' => 3, 'uuid' => 'uuid-3', 'slug' => 'three', 'schemas' => '[5,7]'],
					['id' => 4, 'uuid' => 'uuid-4', 'slug' => 'four', 'schemas' => '[7]'],
				];
				if ($selected !== ['id', 'schemas']) {
					$rows = array_values(array_filter($rows, static fn (array $row): bool => in_array($row['id'], $parameters, true)));
				}

				$result = $this->createMock(IResult::class);
				$this->stubRowReader(result: $result, next: static function () use (&$rows) {
					return (array_shift($rows) ?? false);
				});
				$result->method('closeCursor')->willReturn(true);
				return $result;
			}
		);

		return $qb;
	}//end queryBuilder()

	/**
	 * A later request finds a register without a query, and each id keeps its own answer.
	 *
	 * @return void
	 */
	public function testALaterRequestFindsTheRegisterWithoutAQuery(): void {
		$this->assertSame('three', $this->request()->find(3, _rbac: false, _multitenancy: false)->getSlug());
		$this->assertCount(1, $this->queries);

		$later = $this->request();
		$this->assertSame('three', $later->find(3, _rbac: false, _multitenancy: false)->getSlug());
		$this->assertCount(1, $this->queries);

		$this->assertSame('four', $later->find(4, _rbac: false, _multitenancy: false)->getSlug());
		$this->assertCount(2, $this->queries);
	}//end testALaterRequestFindsTheRegisterWithoutAQuery()

	/**
	 * A later request answers the registers of a schema without reading every register.
	 *
	 * @return void
	 */
	public function testALaterRequestAnswersTheRegistersOfASchemaWithoutAQuery(): void {
		$this->assertSame([3, 4], $this->request()->getAllRegisterIdsWithSchema(schemaId: 7));
		$this->assertSame([3], $this->request()->getAllRegisterIdsWithSchema(schemaId: 5));
		$this->assertSame(['SELECT id,schemas'], $this->queries);
	}//end testALaterRequestAnswersTheRegistersOfASchemaWithoutAQuery()

	/**
	 * After a register write, the next request reads the register again.
	 *
	 * @return void
	 */
	public function testAWriteMakesTheNextRequestReadAgain(): void {
		$this->request()->find(3, _rbac: false, _multitenancy: false);
		$this->request()->getAllRegisterIdsWithSchema(schemaId: 7);
		$this->assertCount(2, $this->queries);

		$this->request()->clearFindCache(registerId: 3);

		$next = $this->request();
		$next->find(3, _rbac: false, _multitenancy: false);
		$next->getAllRegisterIdsWithSchema(schemaId: 7);
		$this->assertCount(4, $this->queries);
	}//end testAWriteMakesTheNextRequestReadAgain()

	/**
	 * A register that does not exist is a miss in every request; the lookup's miss is kept too.
	 *
	 * Only the miss diagnostics (which run on a miss alone) ask again.
	 *
	 * @return void
	 */
	public function testAMissingRegisterStaysMissingWithFewerQueries(): void {
		$first  = $this->queriesOfAMiss();
		$second = $this->queriesOfAMiss();

		$this->assertGreaterThan(0, $second);
		$this->assertLessThan($first, $second);
	}//end testAMissingRegisterStaysMissingWithFewerQueries()

	/**
	 * Look up register 99 in a new request and count the queries it took.
	 *
	 * @return int The queries.
	 */
	private function queriesOfAMiss(): int {
		$before = count($this->queries);
		try {
			$this->request()->find(99, _rbac: false, _multitenancy: false);
			$this->fail('A missing register must not be found.');
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return (count($this->queries) - $before);
		}
	}//end queriesOfAMiss()

	/**
	 * Without a cache factory every request asks the database, as before.
	 *
	 * @return void
	 */
	public function testWithoutACacheEveryRequestAsks(): void {
		$this->request(withCache: false)->find(3, _rbac: false, _multitenancy: false);
		$this->request(withCache: false)->find(3, _rbac: false, _multitenancy: false);
		$this->assertCount(2, $this->queries);
	}//end testWithoutACacheEveryRequestAsks()
}//end class
