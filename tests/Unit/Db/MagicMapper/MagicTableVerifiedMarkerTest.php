<?php

/**
 * MagicTableVerifiedMarker: a passed column check is remembered across requests,
 * keyed on the stored table version and the app version, and forgotten on a rebuild.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\MagicMapper\MagicTableVerifiedMarker;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicTableVerifiedMarker
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicTableHandler
 * @uses   \OCA\OpenRegister\Db\MagicMapper
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicTableSql
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicTableTarget
 */
class MagicTableVerifiedMarkerTest extends TestCase {

	private const CACHE_KEY = 'verified-marker-test_7_9';

	/**
	 * The values the array-backed cache holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * The stored app config values, by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Start every test with an empty process-scoped table cache.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		MagicMapper::clearAllStaticCaches();
		$this->config = ['table_version_' . self::CACHE_KEY => 'v1', 'installed_version' => '2.2.0'];
	}//end setUp()

	/**
	 * Leave no process-scoped table state behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		MagicMapper::clearAllStaticCaches();
		parent::tearDown();
	}//end tearDown()

	/**
	 * An array-backed cache.
	 *
	 * @return ICache
	 */
	private function cache(): ICache {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key) => $this->store[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, $value): bool {
			$this->store[$key] = $value;
			return true;
		});
		$cache->method('remove')->willReturnCallback(function (string $key): bool {
			unset($this->store[$key]);
			return true;
		});
		$cache->method('clear')->willReturnCallback(function (): bool {
			$this->store = [];
			return true;
		});
		return $cache;
	}//end cache()

	/**
	 * App config answering from $this->config.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default
		);
		return $appConfig;
	}//end appConfig()

	/**
	 * A marker on the array-backed cache.
	 *
	 * @return MagicTableVerifiedMarker
	 */
	private function marker(): MagicTableVerifiedMarker {
		return new MagicTableVerifiedMarker(cache: $this->cache(), appConfig: $this->appConfig());
	}//end marker()

	/**
	 * A handler on the given mapper and marker.
	 *
	 * @param MagicMapperInterface     $mapper The mapper.
	 * @param MagicTableVerifiedMarker $marker The marker.
	 *
	 * @return MagicTableHandler
	 */
	private function handler(MagicMapperInterface $mapper, MagicTableVerifiedMarker $marker): MagicTableHandler {
		return new MagicTableHandler(
			sql: new MagicTableSql(
				db: $this->createMock(IDBConnection::class),
				config: $this->createMock(IConfig::class),
				logger: $this->createMock(LoggerInterface::class)
			),
			appConfig: $this->appConfig(),
			magicMapper: $mapper,
			verified: $marker
		);
	}//end handler()

	/**
	 * The register+schema target of the test table.
	 *
	 * @return MagicTableTarget
	 */
	private function target(): MagicTableTarget {
		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(9);
		return new MagicTableTarget(register: $register, schema: $schema);
	}//end target()

	/**
	 * A mapper whose table is current; it fails the test when the table catalogue is read.
	 *
	 * @param bool $schemaChanged What hasRegisterSchemaChanged answers.
	 *
	 * @return MagicMapperInterface
	 */
	private function mapperWithoutCatalogueReads(bool $schemaChanged): MagicMapperInterface {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('getCacheKey')->willReturn(self::CACHE_KEY);
		$mapper->method('hasRegisterSchemaChanged')->willReturn($schemaChanged);
		$mapper->expects($this->never())->method('checkTableExistsInDatabase');
		$mapper->expects($this->never())->method('getExistingTableColumns');
		return $mapper;
	}//end mapperWithoutCatalogueReads()

	/**
	 * A check is remembered once stored, and forgotten again.
	 *
	 * @return void
	 */
	public function testRememberAndForget(): void {
		$marker = $this->marker();
		$this->assertFalse($marker->isRemembered(cacheKey: self::CACHE_KEY));

		$marker->remember(cacheKey: self::CACHE_KEY);
		$this->assertTrue($marker->isRemembered(cacheKey: self::CACHE_KEY));

		$marker->forget(cacheKey: self::CACHE_KEY);
		$this->assertFalse($marker->isRemembered(cacheKey: self::CACHE_KEY));

		$marker->remember(cacheKey: self::CACHE_KEY);
		$marker->forget();
		$this->assertFalse($marker->isRemembered(cacheKey: self::CACHE_KEY));
	}//end testRememberAndForget()

	/**
	 * A new stored table version or a new app version does not find the old marker.
	 *
	 * @return void
	 */
	public function testANewTableOrAppVersionIsNotRemembered(): void {
		$marker = $this->marker();
		$marker->remember(cacheKey: self::CACHE_KEY);

		$this->config['table_version_' . self::CACHE_KEY] = 'v2';
		$this->assertFalse($marker->isRemembered(cacheKey: self::CACHE_KEY));

		$this->config['table_version_' . self::CACHE_KEY] = 'v1';
		$this->assertTrue($marker->isRemembered(cacheKey: self::CACHE_KEY));

		$this->config['installed_version'] = '2.3.0';
		$this->assertFalse($marker->isRemembered(cacheKey: self::CACHE_KEY));
	}//end testANewTableOrAppVersionIsNotRemembered()

	/**
	 * Without a cache nothing is remembered and nothing fails.
	 *
	 * @return void
	 */
	public function testWithoutACacheNothingIsRemembered(): void {
		$marker = new MagicTableVerifiedMarker(cache: null, appConfig: $this->appConfig());
		$marker->remember(cacheKey: self::CACHE_KEY);
		$marker->forget(cacheKey: self::CACHE_KEY);
		$marker->forget();
		$this->assertFalse($marker->isRemembered(cacheKey: self::CACHE_KEY));
	}//end testWithoutACacheNothingIsRemembered()

	/**
	 * A failing cache answers "not remembered" instead of failing the write.
	 *
	 * @return void
	 */
	public function testAFailingCacheIsNotRemembered(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willThrowException(new \RuntimeException('down'));
		$cache->method('set')->willThrowException(new \RuntimeException('down'));
		$cache->method('remove')->willThrowException(new \RuntimeException('down'));
		$marker = new MagicTableVerifiedMarker(cache: $cache, appConfig: $this->appConfig());

		$marker->remember(cacheKey: self::CACHE_KEY);
		$marker->forget(cacheKey: self::CACHE_KEY);
		$this->assertFalse($marker->isRemembered(cacheKey: self::CACHE_KEY));
	}//end testAFailingCacheIsNotRemembered()

	/**
	 * A remembered check lets a fresh request skip the table probe and the column read.
	 *
	 * @return void
	 */
	public function testARememberedCheckSkipsTheCatalogue(): void {
		$marker = $this->marker();
		$marker->remember(cacheKey: self::CACHE_KEY);
		$handler = $this->handler(mapper: $this->mapperWithoutCatalogueReads(schemaChanged: false), marker: $marker);

		$this->assertTrue($handler->ensureTargetTable(target: $this->target()));
		$this->assertTrue(MagicMapper::isTableColumnsVerified(cacheKey: self::CACHE_KEY));
	}//end testARememberedCheckSkipsTheCatalogue()

	/**
	 * A changed schema never takes the remembered shortcut.
	 *
	 * @return void
	 */
	public function testAChangedSchemaIgnoresTheMarker(): void {
		$marker = $this->marker();
		$marker->remember(cacheKey: self::CACHE_KEY);
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('getCacheKey')->willReturn(self::CACHE_KEY);
		$mapper->method('hasRegisterSchemaChanged')->willReturn(true);

		$verified = new \ReflectionMethod(MagicTableHandler::class, 'isVerifiedAndCurrent');
		$target = $this->target();
		$target->cacheKey = self::CACHE_KEY;

		$this->assertFalse($verified->invoke($this->handler(mapper: $mapper, marker: $marker), $target));
		$this->assertFalse(MagicMapper::isTableColumnsVerified(cacheKey: self::CACHE_KEY));
	}//end testAChangedSchemaIgnoresTheMarker()

	/**
	 * A column check that passes is remembered for the next request.
	 *
	 * @return void
	 */
	public function testAPassedColumnCheckIsRemembered(): void {
		$marker = $this->marker();
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('buildTableColumnsFromSchema')->willReturn(['title' => ['type' => 'string']]);
		$mapper->method('getExistingTableColumns')->willReturn(['title' => ['type' => 'string']]);
		$mapper->method('findMissingColumns')->willReturn([]);
		$mapper->method('findJsonbColumnsNeedingRetype')->willReturn([]);
		$mapper->method('findRelationColumnsNeedingRetype')->willReturn([]);

		$target = $this->target();
		$target->cacheKey = self::CACHE_KEY;
		$target->tableName = 'oc_openregister_table_7_9';
		$verify = new \ReflectionMethod(MagicTableHandler::class, 'verifyColumns');

		$this->assertTrue($verify->invoke($this->handler(mapper: $mapper, marker: $marker), $target));
		$this->assertTrue($marker->isRemembered(cacheKey: self::CACHE_KEY));
	}//end testAPassedColumnCheckIsRemembered()

	/**
	 * Clearing a table's cache forgets its marker.
	 *
	 * @return void
	 */
	public function testClearingTheCacheForgetsTheMarker(): void {
		$marker = $this->marker();
		$marker->remember(cacheKey: self::CACHE_KEY);
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('getCacheKey')->willReturn(self::CACHE_KEY);

		$this->handler(mapper: $mapper, marker: $marker)->clearCache(registerId: 7, schemaId: 9);

		$this->assertFalse($marker->isRemembered(cacheKey: self::CACHE_KEY));
	}//end testClearingTheCacheForgetsTheMarker()
}//end class
