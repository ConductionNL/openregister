<?php

/**
 * OpenRegister conversation listing
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ConversationInterface;
use OCA\OpenRegister\Kernel\Contracts\ConversationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ConversationScope;
use OCP\AppFramework\Db\Entity;

/**
 * One page of a user's conversations in an organisation: the active ones,
 * or the archived (soft-deleted) ones.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ConversationListing {

	/**
	 * Lists conversations through the conversation mapper.
	 *
	 * @param ConversationMapperInterface $conversationMapper Finds and counts a user's conversations.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function __construct(
		private readonly ConversationMapperInterface $conversationMapper,
	) {
	}//end __construct()

	/**
	 * One page of a user's conversations in an organisation.
	 *
	 * @param ConversationScope              $scope   The user and the active organisation
	 * @param array{limit: int, offset: int} $page    The page
	 * @param bool                           $deleted True for the archived conversations, false for the active ones
	 *
	 * @return array{results: array, total: int} The serialized page and the total count
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function page(ConversationScope $scope, array $page, bool $deleted): array {
		$query = new ListQuery(limit: $page['limit'], offset: $page['offset']);
		if ($deleted === true) {
			return $this->serialized(
				conversations: $this->conversationMapper->findDeletedByUser(scope: $scope, page: $query),
				total: $this->conversationMapper->countDeletedByUser(scope: $scope)
			);
		}

		return $this->serialized(
			conversations: $this->conversationMapper->findByUser(scope: $scope, page: $query),
			total: $this->conversationMapper->countByUser(scope: $scope)
		);
	}//end page()

	/**
	 * A page of conversations, serialized, with the total count.
	 *
	 * @param array<Entity&ConversationInterface> $conversations The conversations on the page
	 * @param int                                 $total         The total count
	 *
	 * @return array{results: array, total: int} The serialized page and the total count
	 */
	private function serialized(array $conversations, int $total): array {
		return [
			'results' => array_map(fn (Entity&ConversationInterface $conv) => $conv->jsonSerialize(), $conversations),
			'total'   => $total,
		];
	}//end serialized()
}//end class
