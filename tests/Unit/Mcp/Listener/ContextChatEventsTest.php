<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\BackgroundJob\IntegrationsJobHandlesInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Mcp\Listener\ContextChatEvents;
use OCA\OpenRegister\Service\Deferral\DeferralOptions;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Reading an event's object and deferring the work.
 */
class ContextChatEventsTest extends TestCase {

	/**
	 * Create and delete carry their object, update its new state, anything else none.
	 *
	 * @return void
	 */
	public function testEachEventGivesItsObject(): void {
		$events = new ContextChatEvents(deferral: null);
		$old    = new ObjectEntity();
		$new    = new ObjectEntity();

		$this->assertSame(expected: $new, actual: $events->objectOf(event: new ObjectCreatedEvent(object: $new)));
		$this->assertSame(expected: $new, actual: $events->objectOf(event: new ObjectUpdatedEvent(newObject: $new, oldObject: $old)));
		$this->assertSame(expected: $old, actual: $events->objectOf(event: new ObjectDeletedEvent(object: $old)));
		$this->assertNull(actual: $events->objectOf(event: new Event()));
		$this->assertTrue(condition: $events->isDeletion(event: new ObjectDeletedEvent(object: $old)));
		$this->assertFalse(condition: $events->isDeletion(event: new ObjectCreatedEvent(object: $new)));
	}//end testEachEventGivesItsObject()

	/**
	 * Without a deferral nothing defers; with one, the entry names the job and dedupes on the uuid.
	 *
	 * @return void
	 */
	public function testDeferralQueuesOneJobPerUuid(): void {
		$this->assertFalse(condition: (new ContextChatEvents(deferral: null))->defers());

		$deferral = $this->createMock(originalClassName: ListenerDeferralInterface::class);
		$deferral->method('isDeferralEnabled')->willReturn(true);
		$deferral->expects($this->once())->method('deferEntry')->with(
			$this->callback(callback: static fn (DeferredEntry $entry): bool => $entry->jobClass === IntegrationsJobHandlesInterface::CONTEXT_CHAT_SUBMISSION
				&& $entry->entry === ['uuid' => 'u-1', 'schemaId' => '7']),
			$this->callback(callback: static fn (DeferralOptions $options): bool => $options->dedupeKey === 'u-1')
		);

		$events = new ContextChatEvents(deferral: $deferral);
		$this->assertTrue(condition: $events->defers());
		$events->defer(uuid: 'u-1', schemaId: '7');
	}//end testDeferralQueuesOneJobPerUuid()
}//end class
