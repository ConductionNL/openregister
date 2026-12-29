<?php

/**
 * ChatMessageMembershipInterface: whether a chat message belongs to a conversation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Tells a caller outside the message store whether a message is part of a conversation.
 *
 * Extended by Notifications/Db/MessageMapperInterface, so the chat feedback code asks it
 * without naming the message mapper.
 */
interface ChatMessageMembershipInterface {

	/**
	 * Whether the message exists and belongs to the conversation.
	 *
	 * @param int $messageId      The message id.
	 * @param int $conversationId The conversation id.
	 *
	 * @return bool False for an unknown message.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function belongsToConversation(int $messageId, int $conversationId): bool;
}//end interface
