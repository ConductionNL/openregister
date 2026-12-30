<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of InverseRelationCache: per entity/property entries, seeded
 * empty entries that count as cached, referencing objects indexed under every
 * batch entity they point at (scalar, list or {value} reference, any inversedBy
 * field), once per object, each remembered, and clear().
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\InverseBatch;
use OCA\OpenRegister\Service\Object\InverseRelationCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\InverseRelationCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseBatch::class)]
final class InverseRelationCacheTest extends TestCase {

	/**
	 * Uuids passed to the remember closure, in order.
	 *
	 * @var array<int, string|null>
	 */
	private array $remembered = [];

	private function cache(): InverseRelationCache {
		return new InverseRelationCache(function (ObjectEntity $object): void {
			$this->remembered[] = $object->getUuid();
		});
	}//end cache()

	private function object(string $uuid, array $data = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		return $object;
	}//end object()

	private function batch(array $entityUuids, array $fields): InverseBatch {
		$batch = new InverseBatch();
		$batch->propName = 'cases';
		$batch->entityUuids = $entityUuids;
		$batch->inversedByFields = $fields;
		return $batch;
	}//end batch()

	public function testSeededEntriesCountAsCached(): void {
		$cache = $this->cache();
		$a     = $this->object('a');

		$this->assertFalse($cache->hasCachedInverse($a, ['cases']));
		$this->assertSame([], $cache->cachedObjects('a', 'cases'));

		$cache->initializeInverseCacheEntries(['a', 'b'], 'cases');
		$this->assertTrue($cache->hasCachedInverse($a, ['notes', 'cases']));
		$this->assertFalse($cache->hasCachedInverse($a, ['notes']));
		$this->assertFalse($cache->hasCachedInverse($this->object('c'), ['cases']));

		$cache->clear();
		$this->assertFalse($cache->hasCachedInverse($a, ['cases']));
	}//end testSeededEntriesCountAsCached()

	public function testReferencingObjectsAreIndexedPerMatchedEntity(): void {
		$cache = $this->cache();
		$scalar = $this->object('r1', ['client' => 'a']);
		$list   = $this->object('r2', ['client' => ['a', 'b', 'z']]);
		$valued = $this->object('r3', ['owner' => ['value' => 'b']]);
		$none   = $this->object('r4', ['client' => 'z', 'owner' => null]);
		$many   = $this->object('r5', ['owner' => ['value' => ['a']]]);

		$cache->indexReferencingObjects([$scalar, $list, $valued, $none, $many], $this->batch(['a', 'b'], ['client', 'owner']));

		$this->assertSame([$scalar, $list, $many], $cache->cachedObjects('a', 'cases'));
		$this->assertSame([$list, $valued], $cache->cachedObjects('b', 'cases'));
		$this->assertSame([], $cache->cachedObjects('z', 'cases'));
		$this->assertSame([], $cache->cachedObjects('a', 'notes'));
		$this->assertSame(['r1', 'r2', 'r2', 'r3', 'r5'], $this->remembered);
	}//end testReferencingObjectsAreIndexedPerMatchedEntity()

	public function testAnObjectIsCachedOnceEvenWhenItPointsTwice(): void {
		$cache = $this->cache();
		$twice = $this->object('r1', ['client' => 'a', 'owner' => 'a']);

		$cache->initializeInverseCacheEntries(['a'], 'cases');
		$cache->indexReferencingObjects([$twice], $this->batch(['a'], ['client', 'owner']));
		$cache->indexReferencingObjects([$this->object('r1', ['client' => 'a'])], $this->batch(['a'], ['client']));

		$this->assertSame([$twice], $cache->cachedObjects('a', 'cases'));
		$this->assertSame(['r1', 'r1', 'r1'], $this->remembered);
	}//end testAnObjectIsCachedOnceEvenWhenItPointsTwice()

	public function testMatchingIsStrict(): void {
		$cache = $this->cache();
		$cache->indexReferencingObjects([$this->object('r1', ['client' => 1])], $this->batch(['1'], ['client']));

		$this->assertSame([], $cache->cachedObjects('1', 'cases'));
		$this->assertSame([], $this->remembered);
	}//end testMatchingIsStrict()
}//end class
