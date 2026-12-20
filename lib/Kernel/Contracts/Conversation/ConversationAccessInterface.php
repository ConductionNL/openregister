<?php

/**
 * ConversationAccessInterface: Says whether a user may read or change a conversation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Conversation;

use OCA\OpenRegister\Kernel\Contracts\ConversationInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ConversationScope;
use OCP\AppFramework\Db\Entity;

/**
 * Says whether a user may read or change a conversation.
 *
 * One role of ConversationMapper; ConversationMapperInterface extends every role.
 */
interface ConversationAccessInterface {

	/**
	 * Check if user can access a conversation
	 *
	 * Access rules:
	 * - User must be the owner of the conversation
	 * - Conversation must belong to the user's current organisation (if provided)
	 *
	 * @param Entity&ConversationInterface $conversation Conversation entity
	 * @param ConversationScope $scope The user and, optionally, their current organisation.
	 *
	 * @return bool True if user can access
	 */
	public function canUserAccessConversation(Entity $conversation, ConversationScope $scope): bool;

	/**
	 * Check if user can modify a conversation
	 *
	 * Modification rules:
	 * - User must be the owner of the conversation
	 *
	 * @param Entity&ConversationInterface $conversation Conversation entity
	 * @param string $userId User ID
	 *
	 * @return bool True if user can modify
	 */
	public function canUserModifyConversation(Entity $conversation, string $userId): bool;
}//end interface
