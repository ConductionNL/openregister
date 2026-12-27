<?php

/**
 * ConversationEvents dispatches one typed event per conversation change, carrying the conversations it was given.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Db;

use OCA\OpenRegister\Event\ConversationCreatedEvent;
use OCA\OpenRegister\Event\ConversationDeletedEvent;
use OCA\OpenRegister\Event\ConversationUpdatedEvent;
use OCA\OpenRegister\Mcp\Db\Conversation;
use OCA\OpenRegister\Mcp\Db\ConversationEvents;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConversationEvents::class)]
#[UsesClass(Conversation::class)]
#[UsesClass(ConversationCreatedEvent::class)]
#[UsesClass(ConversationUpdatedEvent::class)]
#[UsesClass(ConversationDeletedEvent::class)]
class ConversationEventsTest extends TestCase {

	/**
	 * Events the dispatcher received.
	 *
	 * @var array<int, Event>
	 */
	private array $dispatched = [];

	private function events(): ConversationEvents {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->dispatched[] = $event;
			}
		);

		return new ConversationEvents($dispatcher);
	}

	public function testEachChangeDispatchesItsOwnEventWithTheConversationsGiven(): void {
		$events = $this->events();
		$new = new Conversation();
		$new->setTitle('after');
		$old = new Conversation();
		$old->setTitle('before');

		$events->created($new);
		$events->updated($new, $old);
		$events->deleted($old);

		$this->assertCount(3, $this->dispatched);
		$this->assertInstanceOf(ConversationCreatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getConversation());
		$this->assertInstanceOf(ConversationUpdatedEvent::class, $this->dispatched[1]);
		$this->assertSame($new, $this->dispatched[1]->getNewConversation());
		$this->assertSame($old, $this->dispatched[1]->getOldConversation());
		$this->assertInstanceOf(ConversationDeletedEvent::class, $this->dispatched[2]);
		$this->assertSame($old, $this->dispatched[2]->getConversation());
	}
}
