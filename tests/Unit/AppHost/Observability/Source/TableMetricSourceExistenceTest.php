<?php

/**
 * Tests for how TableMetricSource asks whether a table exists: once per
 * table per request, not at all while the cache remembers it, and a table
 * dropped after it was remembered emits zero samples without a warning.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-observability/spec.md#requirement-declarative-metrics-execution
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source;

use OCA\OpenRegister\AppHost\Observability\MetricDescriptor;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCP\DB\Exception as DbException;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives collect() with a counting tableExists() and an array-backed cache.
 */
class TableMetricSourceExistenceTest extends TestCase {

	/** @var array<string, mixed> What the cache holds. */
	private array $stored = [];

	/** @var array<int, array{0: string, 1: mixed, 2: int}> set() calls. */
	private array $sets = [];

	/** @var IDBConnection&MockObject */
	private IDBConnection $db;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var IResult&MockObject */
	private IResult $result;

	/** @var ICacheFactory&MockObject */
	private ICacheFactory $cacheFactory;

	protected function setUp(): void {
		$this->result = $this->createMock(IResult::class);

		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->willReturn($this->createMock(IQueryFunction::class));

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('func')->willReturn($func);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('executeQuery')->willReturn($this->result);

		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getQueryBuilder')->willReturn($qb);

		$this->logger = $this->createMock(LoggerInterface::class);

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->stored[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value, int $ttl = 0): bool {
				$this->stored[$key] = $value;
				$this->sets[] = [$key, $value, $ttl];
				return true;
			}
		);
		$cache->method('remove')->willReturnCallback(
			function (string $key): bool {
				unset($this->stored[$key]);
				return true;
			}
		);

		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->cacheFactory->method('createLocal')->with('openregister_metric_tables')->willReturn($cache);
	}

	private function source(bool $withCache = true): TableMetricSource {
		$cacheFactory = null;
		if ($withCache === true) {
			$cacheFactory = $this->cacheFactory;
		}

		return new TableMetricSource(db: $this->db, logger: $this->logger, cacheFactory: $cacheFactory);
	}

	/**
	 * @param array<string, mixed> $source
	 */
	private function descriptor(array $source): MetricDescriptor {
		return new MetricDescriptor(
			name: 'rows',
			type: 'gauge',
			kind: 'tableCount',
			source: ['kind' => 'tableCount'] + $source
		);
	}

	public function testOneRequestAsksOncePerTableEvenWithoutACache(): void {
		$this->db->expects($this->exactly(2))->method('tableExists')->willReturnCallback(
			fn (string $table): bool => $table === 'app_items'
		);
		$this->result->method('fetchOne')->willReturn('3');
		$source = $this->source(withCache: false);

		$first = $source->collect('app', $this->descriptor(source: ['table' => 'app_items']));
		$second = $source->collect('app', $this->descriptor(source: ['table' => 'app_items']));
		$missing = $source->collect('app', $this->descriptor(source: ['table' => 'app_gone']));
		$missingAgain = $source->collect('app', $this->descriptor(source: ['table' => 'app_gone']));

		$this->assertSame([['labels' => [], 'value' => 3]], $first[0]->samples);
		$this->assertSame([['labels' => [], 'value' => 3]], $second[0]->samples);
		$this->assertSame([], $missing[0]->samples);
		$this->assertSame([], $missingAgain[0]->samples);
	}

	public function testAnExistingTableIsRememberedForFiveMinutesAndAMissingOneIsNot(): void {
		$this->db->method('tableExists')->willReturnCallback(fn (string $table): bool => $table === 'app_items');
		$this->result->method('fetchOne')->willReturn('1');

		$this->source()->collect('app', $this->descriptor(source: ['table' => 'app_items']));
		$this->source()->collect('app', $this->descriptor(source: ['table' => 'app_gone']));

		$this->assertSame([['app_items', true, 300]], $this->sets);
	}

	public function testALaterRequestSkipsTheLookupWhileTheCacheRemembersTheTable(): void {
		$this->stored['app_items'] = true;
		$this->db->expects($this->never())->method('tableExists');
		$this->result->method('fetchOne')->willReturn('7');

		$samples = $this->source()->collect('app', $this->descriptor(source: ['table' => 'app_items']));

		$this->assertSame([['labels' => [], 'value' => 7]], $samples[0]->samples);
	}

	public function testATableDroppedSinceItWasRememberedEmitsNothingWithoutAWarningAndIsForgotten(): void {
		$this->stored['app_items'] = true;
		$this->db->expects($this->never())->method('tableExists');
		$this->result->method('fetchOne')->willThrowException(
			new class('Table app_items does not exist') extends DbException {
				public function getReason(): ?int {
					return self::REASON_DATABASE_OBJECT_NOT_FOUND;
				}
			}
		);
		$this->logger->expects($this->never())->method('warning');
		$source = $this->source();

		$samples = $source->collect('app', $this->descriptor(source: ['table' => 'app_items']));
		$again = $source->collect('app', $this->descriptor(source: ['table' => 'app_items']));

		$this->assertSame([], $samples[0]->samples);
		$this->assertSame([], $again[0]->samples);
		$this->assertArrayNotHasKey('app_items', $this->stored);
	}

	public function testAnyOtherDatabaseFailureIsStillLogged(): void {
		$this->db->method('tableExists')->willReturn(true);
		$this->result->method('fetchOne')->willThrowException(
			new class('deadlock') extends DbException {
				public function getReason(): ?int {
					return self::REASON_DEADLOCK;
				}
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'[AppHost\\Metrics] tableCount "rows" (app app) failed: deadlock',
			$this->anything()
		);

		$samples = $this->source()->collect('app', $this->descriptor(source: ['table' => 'app_items']));

		$this->assertSame([], $samples[0]->samples);
		$this->assertSame(['app_items' => true], $this->stored);
	}
}
