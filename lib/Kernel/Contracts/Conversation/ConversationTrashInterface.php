<?php

/**
 * ConversationTrashInterface: Soft-deletes and restores a conversation.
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

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Soft-deletes and restores a conversation.
 *
 * One role of ConversationMapper; ConversationMapperInterface extends every role.
 */
interface ConversationTrashInterface {

	/**
	 * Soft delete a conversation
	 *
	 * @param int $id \OCA\OpenRegister\Mcp\Db\Conversation ID
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation The updated conversation entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	public function softDelete(int $id): Entity;

	/**
	 * Restore a soft-deleted conversation
	 *
	 * @param int $id \OCA\OpenRegister\Mcp\Db\Conversation ID
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation The updated conversation entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 */
	public function restore(int $id): Entity;
}//end interface
