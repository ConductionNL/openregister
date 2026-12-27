<?php

/**
 * ContextChatLifecycleEvent — reads the object out of an object lifecycle
 * event.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-
 * eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;

/**
 * Which object a lifecycle event is about, and whether it was deleted. Split
 * out of ContextChatSubmissionListener.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
final class ContextChatLifecycleEvent {

	/**
	 * The object a lifecycle event is about: the new state for an update.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return ObjectEntity|null The object, or null for an event that is no object lifecycle event.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function objectOf(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectUpdatedEvent) {
			return $event->getNewObject();
		}

		if ($event instanceof ObjectCreatedEvent || $event instanceof ObjectDeletedEvent) {
			return $event->getObject();
		}

		return null;
	}//end objectOf()

	/**
	 * Whether the event reports a deleted object.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return bool True for an ObjectDeletedEvent.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function isDelete(Event $event): bool {
		return $event instanceof ObjectDeletedEvent;
	}//end isDelete()
}//end class
