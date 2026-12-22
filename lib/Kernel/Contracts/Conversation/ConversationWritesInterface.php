<?php

/**
 * ConversationWritesInterface: Stores conversations: insert, start, update and delete.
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
use OCA\OpenRegister\Kernel\Contracts\Value\NewConversation;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;

/**
 * Stores conversations: insert, start, update and delete.
 *
 * One role of ConversationMapper; ConversationMapperInterface extends every role.
 */
interface ConversationWritesInterface {

	/**
	 * Insert a new conversation entity
	 *
	 * Inserts conversation entity into database with automatic UUID and timestamp
	 * generation. Dispatches ConversationCreatedEvent after successful insertion.
	 *
	 * @param Entity $entity The conversation entity to insert
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation The inserted conversation entity with database-generated ID
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Start a conversation: build it from the given fields and insert it.
	 *
	 * @param NewConversation $conversation The fields of the new conversation
	 *
	 * @return Entity&ConversationInterface The inserted conversation
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function start(NewConversation $conversation): Entity;

	/**
	 * Update a conversation entity
	 *
	 * Updates conversation entity in database with automatic updated timestamp.
	 * Dispatches ConversationUpdatedEvent with both old and new entity states.
	 *
	 * @param Entity $entity The conversation entity to update
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation The updated conversation entity
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If conversation not found
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete a conversation entity
	 *
	 * @param Entity $entity The conversation entity to delete
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation The deleted conversation entity
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	public function delete(Entity $entity): Entity;
}//end interface
