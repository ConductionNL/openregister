<?php

/**
 * Tests for reading the object out of a lifecycle event.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Mcp\Listener\ContextChatLifecycleEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * An update yields its new state; other events yield nothing.
 */
final class ContextChatLifecycleEventTest extends TestCase {

	/**
	 * Each lifecycle event yields its object; only a delete is a delete.
	 *
	 * @return void
	 */
	public function testObjectOfEachEvent(): void {
		$old     = new ObjectEntity();
		$new     = new ObjectEntity();
		$events  = new ContextChatLifecycleEvent();
		$created = new ObjectCreatedEvent($new);
		$deleted = new ObjectDeletedEvent($old);
		$updated = new ObjectUpdatedEvent($new, $old);

		$this->assertSame($new, $events->objectOf(event: $created));
		$this->assertSame($old, $events->objectOf(event: $deleted));
		$this->assertSame($new, $events->objectOf(event: $updated));
		$this->assertNull($events->objectOf(event: new Event()));
		$this->assertTrue($events->isDelete(event: $deleted));
		$this->assertFalse($events->isDelete(event: $updated));
	}//end testObjectOfEachEvent()
}//end class
