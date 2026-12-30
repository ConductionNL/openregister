<?php

/**
 * Unit tests for WatcherCountCache: primed counts, the count map and its cap, and forgetting.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Notifications\Db\WatcherMapperInterface;
use OCA\OpenRegister\Service\Interaction\WatcherCountCache;
use OCA\OpenRegister\Service\Interaction\WatcherStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The per-request watcher counts.
 */
class WatcherCountCacheTest extends TestCase {

	private WatcherMapperInterface&MockObject $mapper;

	private LoggerInterface&MockObject $logger;

	private WatcherCountCache $cache;

	protected function setUp(): void {
		$this->mapper = $this->createMock(WatcherMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->cache = new WatcherCountCache(
			store: new WatcherStore(mapper: $this->mapper, schemaMapper: $this->createMock(SchemaMapperInterface::class), logger: $this->logger)
		);
	}

	public function testAnEmptyUuidCountsZeroWithoutAQuery(): void {
		$this->mapper->expects($this->never())->method('countsByObject');
		$this->mapper->expects($this->never())->method('countsForObjects');

		$this->assertSame(0, $this->cache->count(objectUuid: ''));
	}

	public function testTheCompleteMapIsLoadedOnceAndAnswersAbsentAsZero(): void {
		$this->mapper->expects($this->once())->method('countsByObject')->willReturn(['a' => 3]);
		$this->mapper->expects($this->never())->method('countsForObjects');

		$this->assertSame(3, $this->cache->count(objectUuid: 'a'));
		$this->assertSame(0, $this->cache->count(objectUuid: 'b'));
	}

	public function testAnObjectMissingFromACappedMapIsCountedAlone(): void {
		$capped = array_fill_keys(array_map(static fn (int $i): string => 'u' . $i, range(1, WatcherMapperInterface::COUNT_MAP_LIMIT)), 1);
		$this->mapper->method('countsByObject')->willReturn($capped);
		$this->mapper->expects($this->once())->method('countsForObjects')->with(['other'])->willReturn(['other' => 4]);

		$this->assertSame(4, $this->cache->count(objectUuid: 'other'));
	}

	public function testPrimedCountsWinAndAreReadOncePerUuid(): void {
		$this->mapper->expects($this->once())->method('countsForObjects')->with(['a', 'b'])->willReturn(['a' => 2]);
		$this->mapper->expects($this->never())->method('countsByObject');

		$this->cache->prime(objectUuids: ['a', 'b', 'a', '']);
		$this->cache->prime(objectUuids: ['a', 'b']);

		$this->assertSame(2, $this->cache->count(objectUuid: 'a'));
		$this->assertSame(0, $this->cache->count(objectUuid: 'b'));
	}

	public function testForgetDropsWhatTheRequestKnew(): void {
		$this->mapper->expects($this->exactly(2))->method('countsByObject')->willReturnOnConsecutiveCalls(['a' => 1], ['a' => 2]);

		$this->assertSame(1, $this->cache->count(objectUuid: 'a'));
		$this->cache->forget();
		$this->assertSame(2, $this->cache->count(objectUuid: 'a'));
	}

	public function testAFailingMapIsLoggedAndCountsZero(): void {
		$this->mapper->method('countsByObject')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('db down'));

		$this->assertSame(0, $this->cache->count(objectUuid: 'a'));
	}
}
