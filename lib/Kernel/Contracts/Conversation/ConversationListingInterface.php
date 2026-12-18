<?php

/**
 * ConversationListingInterface: Lists and counts a user's conversations, live and deleted, and their titles.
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

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ConversationScope;
use OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim;

/**
 * Lists and counts a user's conversations, live and deleted, and their titles.
 *
 * One role of ConversationMapper; ConversationMapperInterface extends every role.
 */
interface ConversationListingInterface {

	/**
	 * Find one page of a user's conversations, newest first.
	 *
	 * @param ConversationScope $scope The owning user, optionally the organisation, and whether
	 *                                 soft-deleted conversations are included.
	 * @param ListQuery         $page  The limit and offset.
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Mcp\Db\Conversation>
	 */
	public function findByUser(ConversationScope $scope, ListQuery $page): array;

	/**
	 * Find one page of a user's soft-deleted conversations (archive)
	 *
	 * @param ConversationScope $scope The owning user and, optionally, the organisation.
	 * @param ListQuery         $page  The limit and offset.
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Conversation[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Mcp\Db\Conversation>
	 */
	public function findDeletedByUser(ConversationScope $scope, ListQuery $page): array;

	/**
	 * Find the live conversation titles of a user-agent pair that start with a wanted title
	 *
	 * Used to check for duplicate conversation names and generate unique titles: the
	 * wanted title itself and its numbered variants all match.
	 *
	 * @param TitleClaim $claim The wanted title and the user-agent pair.
	 *
	 * @return array Array of matching conversation titles
	 *
	 * @psalm-return list<mixed>
	 */
	public function findTitlesByUserAgent(TitleClaim $claim): array;

	/**
	 * Count conversations for a user
	 *
	 * @param ConversationScope $scope The owning user, optionally the organisation, and whether
	 *                                 soft-deleted conversations are included.
	 *
	 * @return int Total count
	 */
	public function countByUser(ConversationScope $scope): int;

	/**
	 * Count soft-deleted conversations for a user (archived)
	 *
	 * @param ConversationScope $scope The owning user and, optionally, the organisation.
	 *
	 * @return int Count of archived conversations
	 */
	public function countDeletedByUser(ConversationScope $scope): int;
}//end interface
