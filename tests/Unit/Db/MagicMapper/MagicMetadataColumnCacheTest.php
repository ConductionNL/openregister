<?php

/**
 * MagicMetadataColumnCache: the cross-request answers about magic table metadata columns.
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

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnCache;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\ICache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnCache::class)]
class MagicMetadataColumnCacheTest extends TestCase {

	/**
	 * In-memory stand-in for the distributed cache.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * The process-wide map slot the answer stores bind to.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $healthyMap = null;

	/**
	 * A mapper declaring two metadata columns.
	 *
	 * @param list<array{name: string, type: string}> $columns The declared metadata columns.
	 *
	 * @return MagicMapperInterface
	 */
	private function mapper(
		array $columns = [['name' => '_archived', 'type' => 'datetime'], ['name' => '_status', 'type' => 'string']]
	): MagicMapperInterface {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('getMetadataColumnDefinitions')->willReturn($columns);
		return $mapper;
	}//end mapper()

	/**
	 * A cache backed by $this->store that counts its reads.
	 *
	 * @param int $reads Incremented on every get().
	 *
	 * @return ICache
	 */
	private function cache(int &$reads = 0): ICache {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(function (string $key) use (&$reads) {
			$reads++;
			return $this->store[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(function (string $key, $value) {
			$this->store[$key] = $value;
			return true;
		});
		$cache->method('remove')->willReturnCallback(function (string $key) {
			unset($this->store[$key]);
			return true;
		});
		return $cache;
	}//end cache()

	/**
	 * An answer store on the shared slot.
	 *
	 * @param ICache|null $cache The distributed cache.
	 *
	 * @return MagicMetadataColumnCache
	 */
	private function answers(?ICache $cache): MagicMetadataColumnCache {
		return new MagicMetadataColumnCache(magicMapper: $this->mapper(), cache: $cache, healthyMap: $this->healthyMap);
	}//end answers()

	/**
	 * Without a cache nothing is known and nothing is stored.
	 *
	 * @return void
	 */
	public function testWithoutACacheNothingIsKnownOrStored(): void {
		$answers = $this->answers(cache: null);

		$answers->markHealthy(tableName: 't_a');
		$answers->markFailed(tableName: 't_b', names: ['_status']);
		$answers->forget(tableName: 't_a');

		$this->assertNull($answers->read(tableName: 't_a'));
		$this->assertNull($answers->read(tableName: 't_b'));
		$this->assertNull($this->healthyMap);
	}//end testWithoutACacheNothingIsKnownOrStored()

	/**
	 * A table marked healthy reads back as healthy, from the map, in a new store.
	 *
	 * @return void
	 */
	public function testAHealthyTableReadsBackFromTheMap(): void {
		$this->answers(cache: $this->cache())->markHealthy(tableName: 't_a');

		$this->assertSame(true, $this->store['meta_ok_'.$this->answers(cache: null)->version().'_t_a']);
		$this->assertArrayHasKey('t_a', $this->store['meta_ok_map_'.$this->answers(cache: null)->version()]);

		// A fresh process: the slot is empty, so the map is read from the cache once.
		$this->healthyMap = null;
		$reads = 0;
		$answers = $this->answers(cache: $this->cache($reads));
		$this->assertSame([], $answers->read(tableName: 't_a'));
		$this->assertSame(1, $reads);
	}//end testAHealthyTableReadsBackFromTheMap()

	/**
	 * A failed table reads back as its missing columns and leaves the map.
	 *
	 * @return void
	 */
	public function testAFailedTableReadsBackAsItsMissingColumns(): void {
		$answers = $this->answers(cache: $this->cache());
		$this->store['meta_ok_map_'.$answers->version()] = ['t_a' => time() + 600];
		$answers->markFailed(tableName: 't_a', names: ['_archived', '_status']);

		$this->assertSame(['_archived', '_status'], $answers->read(tableName: 't_a'));
		$this->assertArrayNotHasKey('t_a', $this->store['meta_ok_map_'.$answers->version()]);
	}//end testAFailedTableReadsBackAsItsMissingColumns()

	/**
	 * Forget removes both keys and the map entry.
	 *
	 * @return void
	 */
	public function testForgetRemovesEveryAnswer(): void {
		$answers = $this->answers(cache: $this->cache());
		$answers->markHealthy(tableName: 't_a');
		$answers->markFailed(tableName: 't_b', names: ['_status']);

		$answers->forget(tableName: 't_a');
		$answers->forget(tableName: 't_b');

		$this->assertNull($answers->read(tableName: 't_a'));
		$this->assertNull($answers->read(tableName: 't_b'));
		$this->assertSame([], $this->store['meta_ok_map_'.$answers->version()]);
	}//end testForgetRemovesEveryAnswer()

	/**
	 * An expired map entry is not trusted; an unexpired one is.
	 *
	 * @return void
	 */
	public function testAnExpiredMapEntryIsIgnored(): void {
		$version = $this->answers(cache: null)->version();
		$this->store['meta_ok_map_'.$version] = ['t_old' => time() - 1, 't_new' => time() + 600, 't_bad' => 'soon'];

		$answers = $this->answers(cache: $this->cache());

		$this->assertNull($answers->read(tableName: 't_old'));
		$this->assertNull($answers->read(tableName: 't_bad'));
		$this->assertSame([], $answers->read(tableName: 't_new'));
	}//end testAnExpiredMapEntryIsIgnored()

	/**
	 * A cache that throws makes every read "unknown" and every write a no-op.
	 *
	 * @return void
	 */
	public function testABrokenCacheIsTolerated(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willThrowException(new RuntimeException('cache down'));
		$cache->method('set')->willThrowException(new RuntimeException('cache down'));
		$cache->method('remove')->willThrowException(new RuntimeException('cache down'));
		$answers = $this->answers(cache: $cache);

		$answers->markHealthy(tableName: 't_a');
		$answers->markFailed(tableName: 't_a', names: ['_status']);
		$answers->forget(tableName: 't_a');

		$this->assertNull($answers->read(tableName: 't_a'));
	}//end testABrokenCacheIsTolerated()

	/**
	 * A map write the cache refuses still leaves the process copy vouching for the table.
	 *
	 * @return void
	 */
	public function testARefusedMapWriteStillVouchesInThisProcess(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		$cache->method('set')->willReturnCallback(function (string $key) {
			if (str_starts_with($key, 'meta_ok_map_') === true) {
				throw new RuntimeException('cache down');
			}

			return true;
		});
		$answers = $this->answers(cache: $cache);

		$answers->markHealthy(tableName: 't_a');

		$this->assertSame([], $answers->read(tableName: 't_a'));
	}//end testARefusedMapWriteStillVouchesInThisProcess()

	/**
	 * Two stores on the same slot share one process copy of the map.
	 *
	 * @return void
	 */
	public function testStoresOnTheSameSlotShareTheMap(): void {
		$first = $this->answers(cache: $this->cache());
		$second = $this->answers(cache: $this->cache());

		$first->markHealthy(tableName: 't_a');
		// Wipe the distributed cache: only the shared process copy can answer now.
		$this->store = [];

		$this->assertSame([], $second->read(tableName: 't_a'));
	}//end testStoresOnTheSameSlotShareTheMap()

	/**
	 * The version changes with the metadata column list and ignores its order.
	 *
	 * @return void
	 */
	public function testTheVersionFollowsTheColumnList(): void {
		$one = new MagicMetadataColumnCache(magicMapper: $this->mapper([['name' => '_a', 'type' => 'string'], ['name' => '_b', 'type' => 'int']]));
		$reordered = new MagicMetadataColumnCache(magicMapper: $this->mapper([['name' => '_b', 'type' => 'int'], ['name' => '_a', 'type' => 'string']]));
		$changed = new MagicMetadataColumnCache(magicMapper: $this->mapper([['name' => '_a', 'type' => 'string'], ['name' => '_b', 'type' => 'string']]));

		$this->assertSame(12, strlen($one->version()));
		$this->assertSame($one->version(), $reordered->version());
		$this->assertNotSame($one->version(), $changed->version());
	}//end testTheVersionFollowsTheColumnList()
}//end class
