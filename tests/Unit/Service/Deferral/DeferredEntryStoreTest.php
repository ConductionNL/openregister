<?php

/**
 * Unit tests for DeferredEntryStore (openregister#4707).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deferral;

use OCA\OpenRegister\Service\Deferral\DeferredEntryStore;
use OCA\OpenRegister\Service\Deferral\DeferredEntryStub;
use OCA\OpenRegister\Tests\Support\InMemoryDeferredEntryStore;
use PHPUnit\Framework\TestCase;

/**
 * An oversized entry is kept aside and handed back once.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
 */
class DeferredEntryStoreTest extends TestCase {

	/**
	 * The stub is small, names the uuid, and the entry comes back whole exactly once.
	 *
	 * @return void
	 */
	public function testAnEntryComesBackOnce(): void {
		$aside = new InMemoryDeferredEntryStore(test: $this);
		$entry = ['uuid' => 'case-1', 'trigger' => 'updated', 'oldData' => ['body' => str_repeat('x', 50000)]];

		$stub = $aside->store->put(entry: $entry);

		self::assertSame('case-1', $stub['uuid']);
		self::assertTrue((new DeferredEntryStub())->isStub(entry: $stub));
		self::assertLessThan(100, strlen((string)json_encode($stub)));
		self::assertSame($entry, $aside->store->take(stub: $stub));
		self::assertNull($aside->store->take(stub: $stub), 'a second job gets nothing');
	}//end testAnEntryComesBackOnce()

	/**
	 * An ordinary entry is not a stub, and a stub with a malformed id reads nothing.
	 *
	 * @return void
	 */
	public function testOnlyAWellFormedStubReadsTheStore(): void {
		$aside = new InMemoryDeferredEntryStore(test: $this);
		$aside->files['x.json'] = '{"uuid":"x"}';

		self::assertFalse((new DeferredEntryStub())->isStub(entry: ['uuid' => 'x']));
		self::assertNull($aside->store->take(stub: [DeferredEntryStore::ASIDE_KEY => '../x']));
		self::assertNull($aside->store->take(stub: [DeferredEntryStore::ASIDE_KEY => 'x']));
		self::assertArrayHasKey('x.json', $aside->files);
	}//end testOnlyAWellFormedStubReadsTheStore()
}//end class
