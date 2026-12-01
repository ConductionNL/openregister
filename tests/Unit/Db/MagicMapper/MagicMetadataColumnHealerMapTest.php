<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-healer-reads-one-cache-entry/tasks.md#task-1
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\ICache;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The healthy-table map: one distributed-cache entry vouches for every table
 * inspected healthy, so a request touching many tables reads one key.
 */
class MagicMetadataColumnHealerMapTest extends TestCase {

	/**
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface $mapper;

	/**
	 * Keys read from the cache, in order.
	 *
	 * @var list<string>
	 */
	private array $reads = [];

	/**
	 * The cache contents.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	protected function setUp(): void {
		MagicMetadataColumnHealer::reset();
		$this->mapper = $this->createMock(MagicMapperInterface::class);
		$this->mapper->method('getMetadataColumnDefinitions')->willReturn([['name' => '_id', 'type' => 'bigint', 'primary' => true]]);
	}

	protected function tearDown(): void {
		MagicMetadataColumnHealer::reset();
	}

	public function testManyTablesInTheMapCostOneCacheRead(): void {
		$healer = $this->healer();
		$key = 'meta_ok_map_' . $healer->version();
		$this->store[$key] = ['t_1' => time() + 600, 't_2' => time() + 600, 't_3' => time() + 600];
		$this->mapper->expects($this->never())->method('getExistingTableColumns');

		foreach (['t_1', 't_2', 't_3'] as $table) {
			$this->assertSame([], $healer->ensure($table));
		}

		$this->assertSame([$key], $this->reads, 'one read of the map, no per-table key');
	}

	public function testAnExpiredOrMissingEntryFallsBackToTheTablesOwnKey(): void {
		$healer = $this->healer();
		$version = $healer->version();
		$this->store['meta_ok_map_' . $version] = ['t_old' => time() - 1];
		$this->store['meta_ok_' . $version . '_t_old'] = true;
		$this->store['meta_ok_' . $version . '_t_new'] = true;
		$this->mapper->expects($this->never())->method('getExistingTableColumns');

		$this->assertSame([], $healer->ensure('t_old'));
		$this->assertSame([], $healer->ensure('t_new'));

		$this->assertSame(
			['meta_ok_map_' . $version, 'meta_ok_' . $version . '_t_old', 'meta_ok_' . $version . '_t_new'],
			$this->reads
		);
	}

	public function testAnInspectedHealthyTableIsAddedToTheMap(): void {
		$this->mapper->method('getExistingTableColumns')->willReturn(['_id' => []]);
		$healer = $this->healer();
		$this->store['meta_ok_map_' . $healer->version()] = ['t_a' => time() + 600];

		$this->assertSame([], $healer->ensure('t_b'));

		$map = $this->store['meta_ok_map_' . $healer->version()];
		$this->assertSame(['t_a', 't_b'], array_keys($map), 'merged into the map read before');
		$this->assertGreaterThan(time() + MagicMetadataColumnHealer::HEALTHY_TTL - 5, $map['t_b']);
	}

	public function testForgetTakesTheTableOutOfTheMapAsStoredNow(): void {
		$healer = $this->healer();
		$key = 'meta_ok_map_' . $healer->version();
		$this->store[$key] = ['t_a' => time() + 600];
		$this->assertSame([], $healer->ensure('t_a'));
		$this->store[$key] = ['t_a' => time() + 600, 't_other' => time() + 600];

		$healer->forget('t_a');

		$this->assertSame(['t_other'], array_keys($this->store[$key]), 're-read first: an entry written meanwhile is kept');
		MagicMetadataColumnHealer::reset();
		$this->mapper->expects($this->once())->method('getExistingTableColumns')->willReturn(['_id' => []]);
		$this->assertSame([], $this->healer()->ensure('t_a'), 'a forgotten table is inspected again');
	}

	public function testATableThatCannotBeHealedLeavesTheMap(): void {
		$this->mapper->method('getExistingTableColumns')->willReturn([]);
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeStatement')->willThrowException(new \RuntimeException('no ALTER'));
		$healer = $this->healer(db: $db);
		$key = 'meta_ok_map_' . $healer->version();
		$this->store[$key] = ['t_x' => time() + 600, 't_keep' => time() + 600];

		$outcome = $healer->heal('t_x');

		$this->assertSame(['_id'], array_keys($outcome['failed']));

		$this->assertSame(['t_keep'], array_keys($this->store[$key]));
	}

	private function healer(?IDBConnection $db = null): MagicMetadataColumnHealer {
		$db = $db ?? $this->createMock(IDBConnection::class);

		return new MagicMetadataColumnHealer(new MagicTableSql($db, $this->createMock(IConfig::class), new NullLogger()), $this->mapper, $this->cache());
	}

	private function cache(): ICache {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(function (string $key): mixed {
			$this->reads[] = $key;
			return $this->store[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->store[$key] = $value;
			return true;
		});
		$cache->method('remove')->willReturnCallback(function (string $key): bool {
			unset($this->store[$key]);
			return true;
		});

		return $cache;
	}
}//end class
