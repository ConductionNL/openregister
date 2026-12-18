<?php

/**
 * ConversationLookupInterface: Finds one conversation by id or uuid.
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
 * Finds one conversation by id or uuid.
 *
 * One role of ConversationMapper; ConversationMapperInterface extends every role.
 */
interface ConversationLookupInterface {

	/**
	 * Find a conversation by its ID
	 *
	 * @param int $id \OCA\OpenRegister\Mcp\Db\Conversation ID
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation The conversation entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 */
	public function find(int $id): Entity;

	/**
	 * Find a conversation by its UUID
	 *
	 * @param string $uuid \OCA\OpenRegister\Mcp\Db\Conversation UUID
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation The conversation entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 */
	public function findByUuid(string $uuid): Entity;
}//end interface
