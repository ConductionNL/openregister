<?php

/**
 * SchemaMapper: the list-answer cache pass-throughs, and the reads that
 * answer nothing without a query for a blank slug or a non-schema entity.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperOptions;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\SchemaListing\SchemaPage;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaListing\SchemaPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
class SchemaMapperListAnswerAndGuardsTest extends TestCase {

	/**
	 * A mapper on a connection that must not be queried.
	 *
	 * @param ICacheFactory|null $cacheFactory The cache factory.
	 *
	 * @return SchemaMapper
	 */
	private function mapper(?ICacheFactory $cacheFactory = null): SchemaMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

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
				logger: $this->createMock(LoggerInterface::class),
				options: new SchemaMapperOptions(cacheFactory: $cacheFactory)
			)
		);
	}//end mapper()

	/**
	 * A kept list answer is written to and read back from the local cache.
	 *
	 * @return void
	 */
	public function testAListAnswerIsKeptAndReadBackFromTheLocalCache(): void {
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('set')->with('list-key', '{"results":[]}', SchemaListAnswerCache::TTL);
		$cache->expects($this->once())->method('get')->with('list-key')->willReturn('{"results":[]}');
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('createLocal')->with('openregister_schema_list')->willReturn($cache);

		$mapper = $this->mapper(cacheFactory: $factory);
		$mapper->keepListAnswer(key: 'list-key', encoded: '{"results":[]}');

		$this->assertSame('{"results":[]}', $mapper->cachedListAnswer(key: 'list-key'));
	}//end testAListAnswerIsKeptAndReadBackFromTheLocalCache()

	/**
	 * Without a cache factory nothing is kept and nothing is read back.
	 *
	 * @return void
	 */
	public function testWithoutACacheNothingIsReadBack(): void {
		$mapper = $this->mapper();
		$mapper->keepListAnswer(key: 'list-key', encoded: 'x');

		$this->assertNull($mapper->cachedListAnswer(key: 'list-key'));
	}//end testWithoutACacheNothingIsReadBack()

	/**
	 * A blank slug finds no schema by its former slug, without a query.
	 *
	 * @return void
	 */
	public function testABlankSlugFindsNoFormerSlugSchema(): void {
		$mapper = $this->mapper();

		$this->assertSame([], (new ReflectionMethod(SchemaMapper::class, 'schemasWithFormerSlug'))->invoke($mapper, '   ', 5));
		$page = new SchemaPage(query: new ListQuery(limit: 5), multitenancy: false);
		$this->assertSame([], (new ReflectionMethod(SchemaMapper::class, 'findByFormerSlug'))->invoke($mapper, '', $page));
	}//end testABlankSlugFindsNoFormerSlugSchema()

	/**
	 * An entity that is not a schema has no scoped properties to govern.
	 *
	 * @return void
	 */
	public function testANonSchemaEntityIsNotGoverned(): void {
		$result = (new ReflectionMethod(SchemaMapper::class, 'assertScopedPropertiesAreGoverned'))->invoke($this->mapper(), new Mapping());

		$this->assertNull($result);
	}//end testANonSchemaEntityIsNotGoverned()
}//end class
