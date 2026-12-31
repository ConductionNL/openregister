<?php

/**
 * ObjectEventSlugMaps: the declared register and schema slugs resolved to ids, cached and memoised.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectEventSubscription;
use OCA\OpenRegister\Listener\ObjectEventSlugMaps;
use OCA\OpenRegister\Listener\ObjectEventTrace;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Listener\ObjectEventSlugMapRun::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectEventSubscription::class)]
#[CoversClass(\OCA\OpenRegister\Listener\ObjectEventSlugMaps::class)]
final class ObjectEventSlugMapsTest extends TestCase {

	/** @var ContainerInterface&MockObject */
	private ContainerInterface $container;

	/** @var ICache&MockObject */
	private ICache $cache;

	/** @var RegisterMapperInterface&MockObject */
	private RegisterMapperInterface $registers;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var ObjectEventTrace&MockObject */
	private ObjectEventTrace $tracer;

	private ObjectEventSlugMaps $maps;

	/**
	 * A listener declared for registers "docs", id 7 and "Zaken", and schema "Zaak".
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		ObjectEventSubscription::reset();
		ObjectEventSubscription::subscribe($this->createMock(IEventDispatcher::class), ObjectCreatedEvent::class, 'Listener\\A', ['docs', '7', 'Zaken'], ['Zaak']);

		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnMap([
			[RegisterMapperInterface::class, $this->registers],
			[SchemaMapperInterface::class, $this->schemas],
		]);
		$this->cache = $this->createMock(ICache::class);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createLocal')->with('openregister_event_interest')->willReturn($this->cache);
		$this->tracer = $this->createMock(ObjectEventTrace::class);
		$this->maps = new ObjectEventSlugMaps($this->container, $factory);
	}//end setUp()

	/**
	 * Clear the declarations again.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ObjectEventSubscription::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The register slugs, sorted and without id tokens, are looked up once, cached for a minute and memoised.
	 *
	 * @return void
	 */
	public function testRegisterSlugsAreLookedUpCachedAndMemoised(): void {
		$key = 'r:' . hash('xxh128', 'Zaken,docs');
		$this->cache->expects($this->once())->method('get')->with($key)->willReturn(null);
		$this->registers->expects($this->once())->method('findIdsBySlugs')->with(['Zaken', 'docs'])->willReturn(['zaken' => [1], 'docs' => [2, 3]]);
		$this->cache->expects($this->once())->method('set')->with($key, '{"zaken":[1],"docs":[2,3]}', 60);
		$this->tracer->expects($this->once())->method('mapTime');

		$this->assertSame(['zaken' => [1], 'docs' => [2, 3]], $this->maps->tokenMap(false, $this->tracer));
		$this->assertSame(['zaken' => [1], 'docs' => [2, 3]], $this->maps->tokenMap(false, $this->tracer));
		$this->assertNull($this->maps->takeFailure());
	}//end testRegisterSlugsAreLookedUpCachedAndMemoised()

	/**
	 * Schema slugs use the schema mapper, their own cache key and their own memo, apart from the register map.
	 *
	 * @return void
	 */
	public function testSchemaSlugsUseTheSchemaMapper(): void {
		$this->cache->method('get')->willReturnCallback(static fn (string $key): ?string => $key === 's:' . hash('xxh128', 'Zaak') ? null : '{"zaken":[9]}');
		$this->schemas->expects($this->once())->method('findIdsBySlugs')->with(['Zaak'])->willReturn(['zaak' => [4]]);
		$this->registers->expects($this->never())->method('findIdsBySlugs');

		$this->assertSame(['zaak' => [4]], $this->maps->tokenMap(true, $this->tracer));
		$this->assertSame(['zaken' => [9]], $this->maps->tokenMap(false, $this->tracer));
		$this->assertSame(['zaak' => [4]], $this->maps->tokenMap(true, $this->tracer));
	}//end testSchemaSlugsUseTheSchemaMapper()

	/**
	 * A cached map is used without a lookup; a cached value that is not a JSON array is ignored.
	 *
	 * @return void
	 */
	public function testACachedMapIsUsed(): void {
		$this->cache->method('get')->willReturn('{"zaken":[5]}');
		$this->registers->expects($this->never())->method('findIdsBySlugs');

		$this->assertSame(['zaken' => [5]], $this->maps->tokenMap(false, $this->tracer));
	}//end testACachedMapIsUsed()

	/**
	 * A cached value that is not a JSON array falls through to the lookup.
	 *
	 * @return void
	 */
	public function testAnUnusableCachedValueIsLookedUpAgain(): void {
		$this->cache->method('get')->willReturnOnConsecutiveCalls('"text"', 42);
		$this->registers->expects($this->exactly(2))->method('findIdsBySlugs')->willReturn(['zaken' => [1]]);

		$this->assertSame(['zaken' => [1]], $this->maps->tokenMap(false, $this->tracer));
		$this->assertSame(['zaken' => [1]], (new ObjectEventSlugMaps($this->container, $this->factory()))->tokenMap(false, $this->tracer));
	}//end testAnUnusableCachedValueIsLookedUpAgain()

	/**
	 * A failed lookup yields every token with no ids, and its failure is handed over once.
	 *
	 * @return void
	 */
	public function testAFailedLookupFallsBackToEmptyTokens(): void {
		$failure = new RuntimeException('db down');
		$this->cache->method('get')->willReturn(null);
		$this->registers->method('findIdsBySlugs')->willThrowException($failure);
		$this->cache->expects($this->never())->method('set');

		$this->assertSame(['docs' => [], 'zaken' => []], $this->maps->tokenMap(false, $this->tracer));
		$this->assertSame($failure, $this->maps->takeFailure());
		$this->assertNull($this->maps->takeFailure());
	}//end testAFailedLookupFallsBackToEmptyTokens()

	/**
	 * Without declared slugs the map is empty and nothing is looked up.
	 *
	 * @return void
	 */
	public function testNoDeclaredSlugsGiveAnEmptyMap(): void {
		ObjectEventSubscription::reset();
		ObjectEventSubscription::subscribe($this->createMock(IEventDispatcher::class), ObjectCreatedEvent::class, 'Listener\\B', ['12'], null);
		$this->cache->expects($this->never())->method('get');
		$this->tracer->expects($this->once())->method('mapTime');

		$this->assertSame([], $this->maps->tokenMap(false, $this->tracer));
	}//end testNoDeclaredSlugsGiveAnEmptyMap()

	/**
	 * The cache factory the setUp maps use.
	 *
	 * @return ICacheFactory
	 */
	private function factory(): ICacheFactory {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createLocal')->willReturn($this->cache);

		return $factory;
	}//end factory()
}//end class
