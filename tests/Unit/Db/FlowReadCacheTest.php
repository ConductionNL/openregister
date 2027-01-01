<?php

/**
 * FlowReadCache: the flow lookups every object write asks are shared across requests until a flow is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowTriggerSet;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowReadCache;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Answers are held under a generation that every flow or trigger write replaces.
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowReadCache::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTriggerMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowTriggerSet::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowReadCacheTest extends TestCase {
	use RecordsQueries;

	/**
	 * The values the array-backed cache holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * A factory whose distributed cache is an array, or none at all.
	 *
	 * @param bool $available Whether a cache backend is available.
	 *
	 * @return ICacheFactory
	 */
	private function factory(bool $available=true): ICacheFactory {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key) => ($this->store[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn($available);
		$factory->method('createDistributed')->willReturn($cache);

		return $factory;
	}//end factory()

	/**
	 * The selects that ran.
	 *
	 * @return int How many queries executed a read.
	 */
	private function reads(): int {
		return count(
			array_filter(
				array: $this->queries,
				callback: static fn (array $calls): bool => in_array(needle: 'executeQuery()', haystack: $calls, strict: true)
			)
		);
	}//end reads()

	/**
	 * A held answer is reused until forget(), then read again.
	 *
	 * @return void
	 */
	public function testAnAnswerIsHeldUntilForgotten(): void {
		$cache = new FlowReadCache(cacheFactory: $this->factory());
		$calls = 0;
		$read = function () use (&$calls): array {
			$calls++;
			return ['f-' . $calls];
		};

		$this->assertSame(expected: ['f-1'], actual: $cache->remember(question: 'q', read: $read));
		$this->assertSame(expected: ['f-1'], actual: $cache->remember(question: 'q', read: $read));
		$this->assertSame(expected: 1, actual: $calls);
		$this->assertSame(expected: ['f-2'], actual: $cache->remember(question: 'other', read: $read), message: 'another question reads');

		$cache->forget();
		$this->assertSame(expected: ['f-3'], actual: $cache->remember(question: 'q', read: $read), message: 'read again after a write');
	}//end testAnAnswerIsHeldUntilForgotten()

	/**
	 * Without a cache backend every question is read.
	 *
	 * @return void
	 */
	public function testWithoutABackendEveryQuestionIsRead(): void {
		$cache = new FlowReadCache(cacheFactory: $this->factory(available: false));
		$calls = 0;
		$read = function () use (&$calls): array {
			$calls++;
			return [];
		};

		$cache->remember(question: 'q', read: $read);
		$cache->remember(question: 'q', read: $read);
		$cache->forget();
		$this->assertSame(expected: 2, actual: $calls);
	}//end testWithoutABackendEveryQuestionIsRead()

	/**
	 * A failing cache answers from the database instead of failing the write.
	 *
	 * @return void
	 */
	public function testAFailingCacheReadsTheDatabase(): void {
		$broken = $this->createMock(ICache::class);
		$broken->method('get')->willThrowException(new RuntimeException('down'));
		$broken->method('set')->willThrowException(new RuntimeException('down'));
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($broken);

		$cache = new FlowReadCache(cacheFactory: $factory);
		$cache->forget();
		$this->assertSame(expected: ['f-1'], actual: $cache->remember(question: 'q', read: static fn (): array => ['f-1']));
	}//end testAFailingCacheReadsTheDatabase()

	/**
	 * A second request (a new mapper) reuses the index answers of the first, until a trigger write.
	 *
	 * @return void
	 */
	public function testAnotherRequestReusesTheIndexAnswersUntilATriggerWrite(): void {
		$this->results = [[['flow_uuid' => 'f-1']], [['flow_uuid' => 'f-1'], ['flow_uuid' => 'f-2']]];
		$db = $this->recordingDb();
		$reads = new FlowReadCache(cacheFactory: $this->factory());
		$zaak = new RegisterSchemaRef(register: 'zaken', schema: 'zaak');

		$first = new FlowTriggerMapper(db: $db, reads: $reads);
		$this->assertSame(expected: ['f-1'], actual: $first->flowUuidsSubscribedTo(event: 'object.created', table: $zaak));
		$this->assertSame(expected: 1, actual: $this->reads());

		$second = new FlowTriggerMapper(db: $db, reads: $reads);
		$this->assertSame(expected: ['f-1'], actual: $second->flowUuidsSubscribedTo(event: 'object.created', table: $zaak));
		$this->assertSame(expected: 1, actual: $this->reads(), message: 'the next request reads nothing');

		$second->replaceFor(
			set: new FlowTriggerSet(
				flowUuid: 'f-2',
				triggers: [['event' => 'object.created', 'register' => 'zaken', 'schema' => 'zaak']],
				enabled: true
			)
		);

		$third = new FlowTriggerMapper(db: $db, reads: $reads);
		$this->assertSame(expected: ['f-1', 'f-2'], actual: $third->flowUuidsSubscribedTo(event: 'object.created', table: $zaak));
		$this->assertSame(expected: 2, actual: $this->reads(), message: 'read again after a trigger write');
	}//end testAnotherRequestReusesTheIndexAnswersUntilATriggerWrite()
	/**
	 * The calendar-trigger lookup of every object write is shared too, and read again after a flow write.
	 *
	 * @return void
	 */
	public function testTheNodeTypeLookupIsSharedUntilAFlowWrite(): void {
		$agenda = ['id' => 1, 'uuid' => 'f-1', 'name' => 'Agenda'];
		$termijn = ['id' => 2, 'uuid' => 'f-2', 'name' => 'Termijn'];
		$this->results = [[$agenda], [$agenda, $termijn]];
		$db = $this->recordingDb();
		$reads = new FlowReadCache(cacheFactory: $this->factory());

		$first = (new FlowMapper(db: $db, reads: $reads))->findWithNodeType(nodeType: 'openregister.trigger-calendar');
		$second = (new FlowMapper(db: $db, reads: $reads))->findWithNodeType(nodeType: 'openregister.trigger-calendar');
		$this->assertSame(expected: 1, actual: $this->reads(), message: 'the next request reads nothing');
		$this->assertSame(expected: ['f-1'], actual: array_map(static fn (Flow $flow): ?string => $flow->getUuid(), $second));
		$this->assertSame(expected: $first[0]->getUuid(), actual: $second[0]->getUuid());

		$flow = new Flow();
		$flow->setUuid('f-2');
		(new FlowMapper(db: $db, reads: $reads))->insert($flow);
		$third = (new FlowMapper(db: $db, reads: $reads))->findWithNodeType(nodeType: 'openregister.trigger-calendar');
		$this->assertSame(expected: 2, actual: $this->reads(), message: 'read again after a flow write');
		$this->assertCount(expectedCount: 2, haystack: $third);
	}//end testTheNodeTypeLookupIsSharedUntilAFlowWrite()

	/**
	 * A factory that cannot build the distributed cache leaves no cache: every question is read.
	 *
	 * @return void
	 */
	public function testAFactoryThatCannotBuildTheCacheReadsEveryQuestion(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willThrowException(new RuntimeException('no backend'));
		$cache = new FlowReadCache(cacheFactory: $factory);
		$calls = 0;
		$read  = function () use (&$calls): array {
			$calls++;
			return ['f-1'];
		};

		$this->assertSame(expected: ['f-1'], actual: $cache->remember(question: 'q', read: $read));
		$this->assertSame(expected: ['f-1'], actual: $cache->remember(question: 'q', read: $read));
		$this->assertSame(expected: 2, actual: $calls);
	}//end testAFactoryThatCannotBuildTheCacheReadsEveryQuestion()
}//end class
