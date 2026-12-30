<?php

/**
 * The import path drives notify_push batch mode through NotifyPushBatch: the pairs it queues go out once, and are then gone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Listener\NotifyPushListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\NotifyPushBatch::class)]
#[UsesClass(\OCA\OpenRegister\Listener\NotifyPushListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\CollectionHint::class)]
final class NotifyPushBatchTest extends TestCase {

	protected function setUp(): void {
		NotifyPushListener::resetStaticState();
	}//end setUp()

	protected function tearDown(): void {
		NotifyPushListener::resetStaticState();
	}//end tearDown()

	/**
	 * Two pairs queued (one twice) flush as two collection hints, after which nothing is pending.
	 *
	 * @return void
	 */
	public function testQueuedPairsFlushOnceEachAndClear(): void {
		$batch = new NotifyPushBatch();
		$batch->setBatchMode(enabled: true);
		$this->assertFalse($batch->hasBatchedCollections());

		$batch->addBatchedCollection(registerSlug: 'zaken', schemaSlug: 'zaak');
		$batch->addBatchedCollection(registerSlug: 'zaken', schemaSlug: 'zaak');
		$batch->addBatchedCollection(registerSlug: 'zaken', schemaSlug: 'besluit');
		$this->assertTrue($batch->hasBatchedCollections());

		$queue = new class {
			/** @var list<array{string, array}> */
			public array $pushed = [];

			public function push(string $type, array $payload): void {
				$this->pushed[] = [$type, $payload];
			}
		};
		$batch->flushBatch(queue: $queue);

		$this->assertSame(
			['or-collection-zaken-zaak', 'or-collection-zaken-besluit'],
			array_map(static fn (array $push): string => $push[1]['message'], $queue->pushed)
		);
		$this->assertFalse($batch->hasBatchedCollections());
	}//end testQueuedPairsFlushOnceEachAndClear()

	/**
	 * A pair with an empty slug is ignored; turning batch mode off drops what was queued.
	 *
	 * @return void
	 */
	public function testEmptySlugsAreIgnoredAndBatchModeOffClears(): void {
		$batch = new NotifyPushBatch();
		$batch->setBatchMode(enabled: true);
		$batch->addBatchedCollection(registerSlug: '', schemaSlug: 'zaak');
		$this->assertFalse($batch->hasBatchedCollections());

		$batch->addBatchedCollection(registerSlug: 'zaken', schemaSlug: 'zaak');
		$batch->setBatchMode(enabled: false);
		$this->assertFalse($batch->hasBatchedCollections());
	}//end testEmptySlugsAreIgnoredAndBatchModeOffClears()
}//end class
