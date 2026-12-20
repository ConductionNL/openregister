<?php

/**
 * OpenRegister new conversation draft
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

use OCA\OpenRegister\Kernel\Contracts\Value\NewConversation;
use OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim;

/**
 * The fields of a conversation the current user starts: owned by that user
 * in the active organisation (the request cannot set either), with the
 * requested agent and title. Split out of ConversationController.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class NewConversationDraft {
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
	 * A new conversation, not yet inserted; the mapper mints the uuid and
	 * timestamps when it inserts it.
	 *
	 * @param array<string, mixed> $data             The request parameters
	 * @param string|null          $organisationUuid The active organisation
	 *
	 * @return NewConversation The fields of the conversation
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function draft(array $data, ?string $organisationUuid): NewConversation {
		$agentId = $this->requestedAgentId(data: $data);
		$title   = $this->titleFor(data: $data, agentId: $agentId);
		if ($agentId !== null) {
			$agentId = (int) $agentId;
		}

		if ($title !== null) {
			$title = (string) $title;
		}

		return new NewConversation(
			userId: $this->userId,
			agentId: $agentId,
			title: $title,
			organisation: $organisationUuid,
			metadata: $data['metadata'] ?? []
		);
	}//end draft()

	/**
	 * The agent of a new conversation: `agentId`, else the id of the agent
	 * `agentUuid` names, else none.
	 *
	 * @param array<string, mixed> $data The request parameters
	 *
	 * @return mixed The agent id, or null
	 */
	private function requestedAgentId(array $data): mixed {
		if (($data['agentId'] ?? null) !== null) {
			return $data['agentId'];
		}

		if (($data['agentUuid'] ?? null) === null) {
			return null;
		}

		return $this->agentIdByUuid(agentUuid: $data['agentUuid']);
	}//end requestedAgentId()

	/**
	 * The id of the agent with a UUID; an unknown agent is logged and gives null.
	 *
	 * @param mixed $agentUuid The agent UUID
	 *
	 * @return int|null The agent id
	 */
	private function agentIdByUuid(mixed $agentUuid): ?int {
		try {
			return $this->services->mappers->agentMapper->findByUuid($agentUuid)->getId();
		} catch (\Exception $e) {
			$this->services->platform->logger->warning(
				message: '[ConversationController] Agent UUID not found',
				context: ['file' => __FILE__, 'line' => __LINE__, 'agentUuid' => $agentUuid]
			);
			return null;
		}
	}//end agentIdByUuid()

	/**
	 * The title of a new conversation: the requested one, else a unique
	 * default when there is an agent, else none.
	 *
	 * @param array<string, mixed> $data    The request parameters
	 * @param mixed                $agentId The agent id, or null
	 *
	 * @return mixed The title, or null
	 */
	private function titleFor(array $data, mixed $agentId): mixed {
		$title = $data['title'] ?? null;
		if ($title !== null || $agentId === null) {
			return $title;
		}

		return $this->services->domain->chatService->ensureUniqueTitle(
			claim: new TitleClaim(baseTitle: 'New Conversation', userId: $this->userId, agentId: $agentId)
		);
	}//end titleFor()
}//end class
