<?php

/**
 * ChatServiceMissingRightInTest
 *
 * Direct tests of ChatService::missingRightIn(): which special right a caller
 * lacks to send a message in a conversation, read from the conversation's
 * organisation (llm_use) and the agent's organisation (agent_use).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-special-rights/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service;

use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Db\Conversation;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Mcp\Service\Chat\ChatServiceHandlers;
use OCA\OpenRegister\Mcp\Service\Chat\ChatServiceStores;
use OCA\OpenRegister\Mcp\Service\Chat\ContextRetrievalHandler;
use OCA\OpenRegister\Mcp\Service\Chat\ConversationManagementHandler;
use OCA\OpenRegister\Mcp\Service\Chat\MessageHistoryHandler;
use OCA\OpenRegister\Mcp\Service\Chat\ResponseGenerationHandler;
use OCA\OpenRegister\Mcp\Service\ChatService;
use OCA\OpenRegister\Notifications\Db\MessageMapperInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Rights read by {@see ChatService::missingRightIn()}.
 */
class ChatServiceMissingRightInTest extends TestCase {

	/**
	 * The rights each user holds per organisation: "<right>@<organisation>" => true.
	 *
	 * @var array<string, array<string, bool>>
	 */
	private array $held = [];

	/**
	 * Every mayUse() call, as "<right>|<user>|<organisation>".
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	/**
	 * A service over one conversation and, optionally, the agent it runs.
	 *
	 * @param Conversation $conversation The conversation the mapper finds.
	 * @param Agent|null $agent The agent the agent mapper finds.
	 * @param int $expectedId The conversation id the mapper must be asked for.
	 *
	 * @return ChatService
	 */
	private function service(Conversation $conversation, ?Agent $agent, int $expectedId = 7): ChatService {
		$conversations = $this->createMock(ConversationMapper::class);
		$conversations->expects($this->once())->method('find')->with($expectedId)->willReturn($conversation);

		$agents = $this->createMock(AgentMapper::class);
		if ($agent === null) {
			$agents->expects($this->never())->method('find');
		} else {
			$agents->expects($this->once())->method('find')->with($conversation->getAgentId())->willReturn($agent);
		}

		$rights = $this->createMock(OrganisationSpecialRightsInterface::class);
		$rights->method('mayUse')->willReturnCallback(
			function (string $right, string $userId, ?string $organisationUuid): bool {
				$this->asked[] = $right . '|' . $userId . '|' . (string)$organisationUuid;
				return ($this->held[$userId][$right . '@' . (string)$organisationUuid] ?? false);
			}
		);

		return new ChatService(
			stores: new ChatServiceStores(
				conversationMapper: $conversations,
				messageMapper: $this->createMock(MessageMapperInterface::class),
				agentMapper: $agents
			),
			handlers: new ChatServiceHandlers(
				contextHandler: $this->createMock(ContextRetrievalHandler::class),
				responseHandler: $this->createMock(ResponseGenerationHandler::class),
				conversationHandler: $this->createMock(ConversationManagementHandler::class),
				historyHandler: $this->createMock(MessageHistoryHandler::class)
			),
			logger: new NullLogger(),
			specialRights: $rights
		);
	}//end service()

	/**
	 * A conversation in an organisation, optionally running an agent.
	 *
	 * @param int|null $agentId The agent id, or null.
	 *
	 * @return Conversation
	 */
	private function conversation(?int $agentId = null): Conversation {
		$conversation = new Conversation();
		$conversation->setId(7);
		$conversation->setOrganisation('org-conv');
		$conversation->setAgentId($agentId);
		return $conversation;
	}//end conversation()

	/**
	 * An agent owned by another organisation.
	 *
	 * @return Agent
	 */
	private function agent(): Agent {
		$agent = new Agent();
		$agent->setId(3);
		$agent->setOrganisation('org-agent');
		return $agent;
	}//end agent()

	/**
	 * Without an agent, llm_use in the conversation's organisation is all it takes.
	 *
	 * @return void
	 */
	public function testNoAgentNeedsOnlyLlmUse(): void {
		$this->held['alice'] = ['llm_use@org-conv' => true];

		$this->assertNull($this->service($this->conversation(), null)->missingRightIn(conversationId: 7, userId: 'alice'));
		$this->assertSame(['llm_use|alice|org-conv'], $this->asked);
	}//end testNoAgentNeedsOnlyLlmUse()

	/**
	 * Lacking llm_use names it, and agent_use is then not even asked.
	 *
	 * @return void
	 */
	public function testMissingLlmUseComesFirst(): void {
		$this->held['bob'] = ['agent_use@org-agent' => true];

		$missing = $this->service($this->conversation(agentId: 3), $this->agent())->missingRightIn(conversationId: 7, userId: 'bob');

		$this->assertSame(OrganisationSpecialRightsInterface::LLM_USE, $missing);
		$this->assertSame(['llm_use|bob|org-conv'], $this->asked);
	}//end testMissingLlmUseComesFirst()

	/**
	 * With an agent, agent_use is read from the agent's organisation, not the conversation's.
	 *
	 * @return void
	 */
	public function testAgentUseIsReadFromTheAgentsOrganisation(): void {
		$this->held['carol'] = ['llm_use@org-conv' => true, 'agent_use@org-conv' => true];

		$missing = $this->service($this->conversation(agentId: 3), $this->agent())->missingRightIn(conversationId: 7, userId: 'carol');

		$this->assertSame(OrganisationSpecialRightsInterface::AGENT_USE, $missing);
		$this->assertSame(['llm_use|carol|org-conv', 'agent_use|carol|org-agent'], $this->asked);
	}//end testAgentUseIsReadFromTheAgentsOrganisation()

	/**
	 * Holding both rights where they are read gives null.
	 *
	 * @return void
	 */
	public function testBothRightsGiveNull(): void {
		$this->held['dave'] = ['llm_use@org-conv' => true, 'agent_use@org-agent' => true];

		$this->assertNull($this->service($this->conversation(agentId: 3), $this->agent())->missingRightIn(conversationId: 7, userId: 'dave'));
	}//end testBothRightsGiveNull()

	/**
	 * The conversation is looked up by the id given, and the rights are asked for the caller given.
	 *
	 * @return void
	 */
	public function testConversationIdAndCallerArePassedThrough(): void {
		$this->held['erin'] = ['llm_use@org-conv' => true];

		$this->service($this->conversation(), null, expectedId: 42)->missingRightIn(conversationId: 42, userId: 'erin');

		$this->assertSame(['llm_use|erin|org-conv'], $this->asked);
	}//end testConversationIdAndCallerArePassedThrough()
}//end class
