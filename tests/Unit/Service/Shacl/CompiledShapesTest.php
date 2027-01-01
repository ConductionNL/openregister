<?php

/**
 * CompiledShapes: compiled once per slice set, then read from the caches.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Service\Shacl\CompiledShapes;
use OCA\OpenRegister\Service\Shacl\ShapeGraph;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The cache key follows the schema version and the slice bodies.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
#[CoversClass(CompiledShapes::class)]
#[CoversClass(ShapeGraph::class)]
final class CompiledShapesTest extends TestCase {

	private const SLICE = ['format' => 'turtle', 'body' => '@prefix sh: <http://www.w3.org/ns/shacl#> . <http://example.org/s> sh:targetClass <http://example.org/A> ; sh:path <http://example.org/p> ; sh:minCount 1 .'];

	/**
	 * An in-memory distributed cache that records what was set.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = [];

	/**
	 * CompiledShapes over the recording cache.
	 *
	 * @return CompiledShapes
	 */
	private function shapes(): CompiledShapes {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->stored[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value, int $ttl): bool {
				$this->assertSame(CompiledShapes::TTL, $ttl);
				$this->stored[$key] = $value;
				return true;
			}
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->expects($this->once())->method('createDistributed')->with('openregister-shacl')->willReturn($cache);

		return new CompiledShapes($factory);
	}//end shapes()

	/**
	 * The first read compiles and stores; later reads, also in a new request, do not.
	 *
	 * @return void
	 */
	public function testTheTreeIsCompiledOnceAndCached(): void {
		$compiled = $this->shapes()->for(['id' => 7, 'version' => 3], [self::SLICE]);

		$this->assertArrayHasKey('http://example.org/s', $compiled['shapes']);
		$this->assertCount(1, $this->stored);
		$this->assertSame($compiled, $this->shapes()->for(['id' => 7, 'version' => 3], [self::SLICE]));
		$this->assertCount(1, $this->stored);
	}//end testTheTreeIsCompiledOnceAndCached()

	/**
	 * A new schema version or another slice body compiles again under its own key.
	 *
	 * @return void
	 */
	public function testAVersionOrBodyChangeCompilesAgain(): void {
		$shapes = $this->shapes();
		$shapes->for(['id' => 7, 'version' => 3], [self::SLICE]);
		$shapes->for(['id' => 7, 'version' => 4], [self::SLICE]);
		$shapes->for(['id' => 7, 'version' => 4], [['format' => 'turtle', 'body' => self::SLICE['body'].' ']]);

		$this->assertCount(3, $this->stored);
		$this->assertStringStartsWith('shapes-7-3-'.ShapeGraph::fingerprintOf([self::SLICE]), array_key_first($this->stored));
	}//end testAVersionOrBodyChangeCompilesAgain()
}//end class
