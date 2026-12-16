<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * Characterises when the mapper has a location cache: only from an available
 * cache factory, and never by failing the read when the container or the
 * factory throws.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class MagicMapperLocationCacheTest extends TestCase {
	private function cacheWith(ContainerInterface $container): ?ICache {
		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty($mapper, 'container'))->setValue($mapper, $container);

		return (new ReflectionMethod($mapper, 'locationCache'))->invoke($mapper);
	}//end cacheWith()

	private function containerGiving(mixed $service): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		return $container;
	}//end containerGiving()

	public function testAnAvailableFactoryGivesItsDistributedCache(): void {
		$cache   = $this->createMock(ICache::class);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->expects($this->once())->method('createDistributed')->with('openregister_magic_location')->willReturn($cache);

		$this->assertSame($cache, $this->cacheWith($this->containerGiving($factory)));
	}//end testAnAvailableFactoryGivesItsDistributedCache()

	public function testAnUnavailableFactoryGivesNoCache(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(false);
		$factory->expects($this->never())->method('createDistributed');

		$this->assertNull($this->cacheWith($this->containerGiving($factory)));
	}//end testAnUnavailableFactoryGivesNoCache()

	public function testSomethingElseThanAFactoryGivesNoCache(): void {
		$this->assertNull($this->cacheWith($this->containerGiving(new \stdClass())));
	}//end testSomethingElseThanAFactoryGivesNoCache()

	public function testAThrowingContainerGivesNoCache(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no cache'));

		$this->assertNull($this->cacheWith($container));
	}//end testAThrowingContainerGivesNoCache()

	public function testAThrowingFactoryGivesNoCache(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willThrowException(new RuntimeException('redis down'));

		$this->assertNull($this->cacheWith($this->containerGiving($factory)));
	}//end testAThrowingFactoryGivesNoCache()
}//end class
