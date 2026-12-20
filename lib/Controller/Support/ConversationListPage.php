<?php

/**
 * OpenRegister conversation list page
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
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ConversationScope;
use OCP\AppFramework\Db\Entity;

/**
 * One page of the current user's conversations in an organisation, active or
 * archived (soft-deleted). Split out of ConversationController.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ConversationListPage {
	/**
	 * Hold the services and the current user.
	 *
	 * @param ConversationControllerServices $services The conversation controller services.
	 * @param string                         $userId   The current user.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function __construct(
		private readonly ConversationControllerServices $services,
		private readonly string $userId,
	) {
	}//end __construct()

	/**
	 * The page a list request asks for: `_deleted` picks the archived
	 * conversations, `limit` and `offset` the page (see paging()).
	 *
	 * @param array<string, mixed> $params           The request parameters
	 * @param string|null          $organisationUuid The active organisation
	 *
	 * @return array{results: array, total: int, limit: int, offset: int}
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function answer(array $params, ?string $organisationUuid): array {
		$page  = $this->paging(params: $params);
		$scope = new ConversationScope(userId: $this->userId, organisation: $organisationUuid);
		if (filter_var($params['_deleted'] ?? false, FILTER_VALIDATE_BOOLEAN) === true) {
			return $this->deleted(scope: $scope, page: $page) + $page;
		}

		return $this->active(scope: $scope, page: $page) + $page;
	}//end answer()

	/**
	 * The `limit` (default 50) and `offset` of a list request; the
	 * underscored spellings are read when the plain ones are absent.
	 *
	 * @param array<string, mixed> $params The request parameters
	 *
	 * @return array{limit: int, offset: int}
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function paging(array $params): array {
		return [
			'limit' => (int)($params['limit'] ?? $params['_limit'] ?? 50),
			'offset' => (int)($params['offset'] ?? $params['_offset'] ?? 0),
		];
	}//end paging()

	/**
	 * One page of archived conversations.
	 *
	 * @param ConversationScope              $scope The user and organisation
	 * @param array{limit: int, offset: int} $page  The page
	 *
	 * @return array{results: array, total: int}
	 */
	private function deleted(ConversationScope $scope, array $page): array {
		$mapper        = $this->services->mappers->conversationMapper;
		$conversations = $mapper->findDeletedByUser(
			scope: $scope,
			page: new ListQuery(limit: $page['limit'], offset: $page['offset'])
		);
		return ['results' => $this->serialized(conversations: $conversations), 'total' => $mapper->countDeletedByUser(scope: $scope)];
	}//end deleted()

	/**
	 * One page of active conversations.
	 *
	 * @param ConversationScope              $scope The user and organisation
	 * @param array{limit: int, offset: int} $page  The page
	 *
	 * @return array{results: array, total: int}
	 */
	private function active(ConversationScope $scope, array $page): array {
		$mapper        = $this->services->mappers->conversationMapper;
		$conversations = $mapper->findByUser(
			scope: $scope,
			page: new ListQuery(limit: $page['limit'], offset: $page['offset'])
		);
		return ['results' => $this->serialized(conversations: $conversations), 'total' => $mapper->countByUser(scope: $scope)];
	}//end active()

	/**
	 * Serialize a list of conversations.
	 *
	 * @param array<Entity&ConversationInterface> $conversations The conversations
	 *
	 * @return array The serialized conversations
	 */
	private function serialized(array $conversations): array {
		return array_map(fn (Entity&ConversationInterface $conv) => $conv->jsonSerialize(), $conversations);
	}//end serialized()
}//end class
