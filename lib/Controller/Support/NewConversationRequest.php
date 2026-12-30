<?php

/**
 * OpenRegister new conversation request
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

use OCA\OpenRegister\Kernel\Contracts\AgentMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ChatServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NewConversation;
use OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim;
use Psr\Log\LoggerInterface;

/**
 * Reads the fields of a new conversation from a create request: its agent
 * (by id or by UUID) and its title (the requested one, or a unique default
 * when there is an agent).
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class NewConversationRequest {

	/**
	 * Reads create requests with the agents, the title service and the log.
	 *
	 * @param AgentMapperInterface $agentMapper Finds an agent by UUID.
	 * @param ChatServiceInterface $chatService Mints a unique default title.
	 * @param LoggerInterface      $logger      Logs an unknown agent UUID.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function __construct(
		private readonly AgentMapperInterface $agentMapper,
		private readonly ChatServiceInterface $chatService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A new conversation owned by a user in an organisation; the request
	 * cannot set either. The mapper mints the uuid and timestamps when it
	 * inserts it.
	 *
	 * @param array<string, mixed> $data             The request parameters
	 * @param string               $userId           The current user
	 * @param string|null          $organisationUuid The active organisation
	 *
	 * @return NewConversation The fields of the conversation, not yet inserted
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function conversation(array $data, string $userId, ?string $organisationUuid): NewConversation {
		$agentId = $this->agentIdOf(data: $data);
		$title   = $this->titleFor(
			requested: ($data['title'] ?? null),
			claim: $this->defaultTitleClaim(userId: $userId, agentId: $agentId)
		);

		return new NewConversation(
			userId: $userId,
			agentId: $agentId,
			title: $title,
			organisation: $organisationUuid,
			metadata: $data['metadata'] ?? []
		);
	}//end conversation()

	/**
	 * The requested agent id as an int, or null when the request names none.
	 *
	 * Cast before the title claim: TitleClaim takes an int, and this file is strict.
	 *
	 * @param array<string, mixed> $data The request parameters
	 *
	 * @return int|null The agent id
	 */
	private function agentIdOf(array $data): ?int {
		$agentId = $this->requestedAgentId(data: $data);
		if ($agentId === null) {
			return null;
		}

		return (int) $agentId;
	}//end agentIdOf()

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
			return $this->agentMapper->findByUuid($agentUuid)->getId();
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[ConversationController] Agent UUID not found',
				context: ['file' => __FILE__, 'line' => __LINE__, 'agentUuid' => $agentUuid]
			);
			return null;
		}
	}//end agentIdByUuid()

	/**
	 * The claim for a unique default title, when there is an agent to title the conversation after.
	 *
	 * @param string   $userId  The current user
	 * @param int|null $agentId The agent id, or null
	 *
	 * @return TitleClaim|null The claim, or null without an agent
	 */
	private function defaultTitleClaim(string $userId, ?int $agentId): ?TitleClaim {
		if ($agentId === null) {
			return null;
		}

		return new TitleClaim(baseTitle: 'New Conversation', userId: $userId, agentId: $agentId);
	}//end defaultTitleClaim()

	/**
	 * The title of a new conversation: the requested one, else a unique
	 * default when there is an agent, else none.
	 *
	 * @param mixed           $requested The title the request asked for, or null
	 * @param TitleClaim|null $claim     The claim for a default title, null without an agent
	 *
	 * @return string|null The title as a string, or null
	 */
	private function titleFor(mixed $requested, ?TitleClaim $claim): ?string {
		$title = $requested;
		if ($requested === null && $claim !== null) {
			$title = $this->chatService->ensureUniqueTitle(claim: $claim);
		}

		if ($title === null) {
			return null;
		}

		return (string) $title;
	}//end titleFor()
}//end class
