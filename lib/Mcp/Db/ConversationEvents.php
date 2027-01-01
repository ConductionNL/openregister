<?php

/**
 * OpenRegister Conversation Events
 *
 * The lifecycle events a conversation write dispatches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mapper
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Mcp\Db;

use OCA\OpenRegister\Event\ConversationCreatedEvent;
use OCA\OpenRegister\Event\ConversationDeletedEvent;
use OCA\OpenRegister\Event\ConversationUpdatedEvent;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The lifecycle events of a conversation: created, updated (with its old state) and deleted.
 *
 * Split out of ConversationMapper (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ConversationEvents {
	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher The event dispatcher.
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
	) {
	}//end __construct()

	/**
	 * Tell listeners a conversation was created.
	 *
	 * @param Conversation $conversation The inserted conversation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function created(Conversation $conversation): void {
		$this->dispatcher->dispatchTyped(new ConversationCreatedEvent(conversation: $conversation));
	}//end created()

	/**
	 * Tell listeners a conversation changed, with its state before the change.
	 *
	 * @param Conversation $newConversation The conversation as stored now.
	 * @param Conversation $oldConversation The conversation before the update.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function updated(Conversation $newConversation, Conversation $oldConversation): void {
		$this->dispatcher->dispatchTyped(
			new ConversationUpdatedEvent(
				newConversation: $newConversation,
				oldConversation: $oldConversation
			)
		);
	}//end updated()

	/**
	 * Tell listeners a conversation was deleted.
	 *
	 * @param Conversation $conversation The deleted conversation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function deleted(Conversation $conversation): void {
		$this->dispatcher->dispatchTyped(new ConversationDeletedEvent(conversation: $conversation));
	}//end deleted()
}//end class
