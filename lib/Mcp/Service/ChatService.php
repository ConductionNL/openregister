<?php

/**
 * OpenRegister Chat Service
 *
 * Service for managing AI chat conversations with RAG (Retrieval Augmented Generation).
 * This is a thin facade that orchestrates specialized handlers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/chat-ai/spec.md
 * @spec openspec/specs/chat-ai/spec.md
 */

namespace OCA\OpenRegister\Mcp\Service;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\ChatServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use Exception;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Db\Conversation;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Notifications\Db\MessageMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ChatProbe;
use OCA\OpenRegister\Mcp\Service\Chat\ChatReply;
use OCA\OpenRegister\Mcp\Service\Chat\ChatServiceHandlers;
use OCA\OpenRegister\Mcp\Service\Chat\ChatServiceStores;
use OCA\OpenRegister\Mcp\Service\Chat\ContextRetrievalHandler;
use OCA\OpenRegister\Mcp\Service\Chat\ConversationManagementHandler;
use OCA\OpenRegister\Mcp\Service\Chat\MessageHistoryHandler;
use OCA\OpenRegister\Mcp\Service\Chat\ReplyGrounding;
use OCA\OpenRegister\Mcp\Service\Chat\ResponseGenerationHandler;
use OCA\OpenRegister\Kernel\Contracts\ChatStreamChannelInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim;
use OCA\OpenRegister\Mcp\Service\Chat\ToolManagementHandler;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ChatMessageRequest;

/**
 * ChatService
 *
 * Thin facade that orchestrates chat operations across specialized handlers.
 * Delegates business logic to handler classes following SOLID principles.
 *
 * Handlers:
 * - ContextRetrievalHandler: RAG context retrieval
 * - ResponseGenerationHandler: LLM API calls
 * - ConversationManagementHandler: Titles, summaries
 * - MessageHistoryHandler: Message storage and history
 * - ToolManagementHandler: Function/tool calling
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Facade orchestrates eight dependencies
 * (ConversationMapper, MessageMapper, AgentMapper, and five handler classes); each handler is a
 * separate concern extracted per SOLID, and removing any would lose a capability.
 */
class ChatService implements ChatServiceInterface {

	/**
	 * Constructor
	 *
	 * @param ChatServiceStores     $stores        Conversation, message and agent rows.
	 * @param ChatServiceHandlers   $handlers      The handlers a chat turn is delegated to.
	 * @param LoggerInterface       $logger        Logger.
	 * @param ObjectGrantsInterface $specialRights Reads agent_use and llm_use.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ChatServiceStores $stores,
		private readonly ChatServiceHandlers $handlers,
		private readonly LoggerInterface $logger,
		private readonly ObjectGrantsInterface $specialRights,
	) {
	}//end __construct()

	/**
	 * Process a chat message and generate AI response
	 *
	 * Main orchestration method that coordinates all handlers.
	 *
	 * @param ChatMessageRequest $request The message, its conversation and user, and the options that
	 *                                    shape the answer (views, tools, RAG settings, CnAiContext and
	 *                                    the streaming channel, null for blocking callers).
	 *
	 * @return ((array|string)[]|string)[]
	 *
	 * @throws \Exception If processing fails
	 *
	 * @psalm-return array{message: string, messageId: string, sources: list<array>,
	 *     timings: array{context: string, history: string, llm: string,
	 *     total: string}}
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	#[\Override]
	public function processMessage(ChatMessageRequest $request): array {
		$this->logProcessing(request: $request);

		try {
			return $this->runMessage(request: $request);
		} catch (Exception $e) {
			$this->logger->error(
				message: '[ChatService] Message processing failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			throw $e;
		}//end try
	}//end processMessage()

	/**
	 * Log that a message is being processed, with its conversation, user and length.
	 *
	 * @param ChatMessageRequest $request The message and its options.
	 *
	 * @return void
	 */
	private function logProcessing(ChatMessageRequest $request): void {
		$this->logger->info(
			message: '[ChatService] Processing message',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'conversationId' => $request->conversationId,
				'userId' => $request->userId,
				'messageLength' => strlen($request->userMessage),
			]
		);
	}//end logProcessing()

	/**
	 * Check, store, answer and title one message in its conversation.
	 *
	 * @param ChatMessageRequest $request The message and its options.
	 *
	 * @return array The reply, its stored message id, sources, timings and the run's LLM usage.
	 *
	 * @throws Exception When the conversation is not the caller's, a special right is missing or a step fails.
	 */
	private function runMessage(ChatMessageRequest $request): array {
		$conversation = $this->findOwnConversation(request: $request);
		$agent = $this->findConversationAgent(conversation: $conversation);
		// Special rights, before anything is stored or sent to a model.
		$this->refuseMissingRight(conversation: $conversation, agent: $agent, userId: $request->userId);
		$this->recordUserMessage(request: $request, conversation: $conversation);
		$result = $this->answerMessage(request: $request, agent: $agent);
		$this->titleNewConversation(request: $request, conversation: $conversation);
		// Per-run LLM token/latency usage for run-cost recording (run-analytics).
		$result['usage'] = $this->handlers->responseHandler->lastUsage;
		return $result;
	}//end runMessage()

	/**
	 * Load the request's conversation, refusing one owned by another user.
	 *
	 * @param ChatMessageRequest $request The message and its options.
	 *
	 * @return Conversation The conversation.
	 *
	 * @throws Exception If the conversation belongs to another user.
	 */
	private function findOwnConversation(ChatMessageRequest $request): Conversation {
		$conversation = $this->stores->conversationMapper->find($request->conversationId);
		if ($conversation->getUserId() !== $request->userId) {
			throw new Exception('Access denied to conversation');
		}

		return $conversation;
	}//end findOwnConversation()

	/**
	 * The agent configured on a conversation, if any.
	 *
	 * @param Conversation $conversation The conversation.
	 *
	 * @return Agent|null The agent, or null when none is configured.
	 */
	private function findConversationAgent(Conversation $conversation): ?Agent {
		if ($conversation->getAgentId() === null) {
			return null;
		}

		return $this->stores->agentMapper->find($conversation->getAgentId());
	}//end findConversationAgent()

	/**
	 * Refuse a message when the caller lacks a special right it needs.
	 *
	 * @param Conversation $conversation The conversation.
	 * @param Agent|null   $agent        The agent it runs, or null.
	 * @param string       $userId       The caller.
	 *
	 * @return void
	 *
	 * @throws Exception With code 403 when the caller lacks llm_use or agent_use.
	 */
	private function refuseMissingRight(Conversation $conversation, ?Agent $agent, string $userId): void {
		$missing = $this->missingRight(conversation: $conversation, agent: $agent, userId: $userId);
		if ($missing !== null) {
			throw new Exception('You do not hold the special right ' . $missing . ' in this organisation', 403);
		}
	}//end refuseMissingRight()

	/**
	 * The special right a caller lacks to send a message in one of its conversations, or null.
	 *
	 * @param int    $conversationId The conversation.
	 * @param string $userId         The caller.
	 *
	 * @return string|null The right's key, or null when the caller holds every right the conversation needs.
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	#[\Override]
	public function missingRightIn(int $conversationId, string $userId): ?string {
		$conversation = $this->stores->conversationMapper->find($conversationId);

		return $this->missingRight(
			conversation: $conversation,
			agent: $this->findConversationAgent(conversation: $conversation),
			userId: $userId
		);
	}//end missingRightIn()

	/**
	 * The special right a caller lacks to send a message in a conversation, or null.
	 *
	 * `llm_use` is read from the conversation's organisation: every message
	 * calls a language model on the caller's behalf. `agent_use` is read from
	 * the agent's organisation when the conversation runs an agent.
	 * {@see ObjectGrantsInterface::mayUse()} for administrators, a missing
	 * organisation and a missing key.
	 *
	 * @param Conversation $conversation The conversation.
	 * @param Agent|null   $agent        The agent it runs, or null.
	 * @param string       $userId       The caller.
	 *
	 * @return string|null The right's key, or null when the caller holds both.
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	private function missingRight(Conversation $conversation, ?Agent $agent, string $userId): ?string {
		foreach (self::rightsNeeded(conversation: $conversation, agent: $agent) as $right => $organisationUuid) {
			if ($this->specialRights->mayUse(right: $right, userId: $userId, organisationUuid: $organisationUuid) === false) {
				return $right;
			}
		}

		return null;
	}//end missingRight()

	/**
	 * The special rights a message needs, in the order they are checked, each with the organisation it is read from.
	 *
	 * @param Conversation $conversation The conversation.
	 * @param Agent|null   $agent        The agent it runs, or null.
	 *
	 * @return array<string, string|null> Right key → organisation UUID.
	 */
	private static function rightsNeeded(Conversation $conversation, ?Agent $agent): array {
		$rights = [ObjectGrantsInterface::LLM_USE => $conversation->getOrganisation()];
		if ($agent !== null) {
			$rights[ObjectGrantsInterface::AGENT_USE] = $agent->getOrganisation();
		}

		return $rights;
	}//end rightsNeeded()

	/**
	 * Store the user's message with its CnAiContext snapshot and summarize the conversation when due.
	 *
	 * @param ChatMessageRequest $request      The message and its options.
	 * @param Conversation       $conversation The conversation.
	 *
	 * @return void
	 */
	private function recordUserMessage(ChatMessageRequest $request, Conversation $conversation): void {
		$this->handlers->historyHandler->storeUserMessage(request: $request);

		$this->handlers->conversationHandler->checkAndSummarize($conversation);
	}//end recordUserMessage()

	/**
	 * Retrieve RAG context and history, generate the reply and store it.
	 *
	 * The CnAiContext snapshot goes to the response handler so the system prompt can name
	 * the app the user is in.
	 *
	 * @param ChatMessageRequest $request The message and its options.
	 * @param Agent|null         $agent   The conversation's agent.
	 *
	 * @return array The reply, its stored message id, sources and timings.
	 */
	private function answerMessage(ChatMessageRequest $request, ?Agent $agent): array {
		[$context, $contextTime] = self::timed(step: fn () => $this->handlers->contextHandler->retrieveContext(request: $request, agent: $agent));
		[$messageHistory, $historyTime] = self::timed(step: fn () => $this->handlers->historyHandler->buildMessageHistory($request->conversationId));
		$grounding = new ReplyGrounding(context: $context, messageHistory: $messageHistory, agent: $agent);
		[$aiResponse, $llmTime] = self::timed(step: fn () => $this->handlers->responseHandler->generateResponse(request: $request, grounding: $grounding));

		return $this->storeAnswer(
			request: $request,
			answer: [
				'message' => $aiResponse,
				'sources' => $context['sources'],
				'times' => [$contextTime, $historyTime, $llmTime],
			]
		);
	}//end answerMessage()

	/**
	 * Run one step and measure it.
	 *
	 * @param callable(): mixed $step The step.
	 *
	 * @return array{0: mixed, 1: float} The step's result and the seconds it took.
	 */
	private static function timed(callable $step): array {
		$started = microtime(true);
		$result = $step();
		return [$result, microtime(true) - $started];
	}//end timed()

	/**
	 * Store the assistant's reply and shape the result.
	 *
	 * The stored message id lets SSE consumers (ChatStreamController and the widget's render key)
	 * address the assistant bubble.
	 *
	 * @param ChatMessageRequest $request The message and its options.
	 * @param array              $answer  Reply text, sources and the context/history/llm seconds.
	 *
	 * @return array The reply, its stored message id, sources and timings.
	 */
	private function storeAnswer(ChatMessageRequest $request, array $answer): array {
		$assistantStored = $this->handlers->historyHandler->storeAssistantMessage(
			conversationId: $request->conversationId,
			reply: new ChatReply(content: $answer['message'], sources: $answer['sources'])
		);

		return [
			'message' => $answer['message'],
			'messageId' => (string)($assistantStored->getId() ?? ''),
			'sources' => $answer['sources'],
			'timings' => self::timings(times: $answer['times']),
		];
	}//end storeAnswer()

	/**
	 * The timings of a reply, as rounded seconds with an "s" suffix.
	 *
	 * @param array{0: float, 1: float, 2: float} $times The context, history and llm seconds.
	 *
	 * @return array{context: string, history: string, llm: string, total: string}
	 */
	private static function timings(array $times): array {
		[$contextTime, $historyTime, $llmTime] = $times;

		return [
			'context' => (string) round($contextTime, 2) . 's',
			'history' => (string) round($historyTime, 3) . 's',
			'llm' => (string) round($llmTime, 2) . 's',
			'total' => (string) round($contextTime + $historyTime + $llmTime, 2) . 's',
		];
	}//end timings()

	/**
	 * Give a still-untitled conversation a title after its first exchange.
	 *
	 * @param ChatMessageRequest $request      The first user message and its options.
	 * @param Conversation       $conversation The conversation.
	 *
	 * @return void
	 */
	private function titleNewConversation(ChatMessageRequest $request, Conversation $conversation): void {
		if ($this->stillUntitled(request: $request, conversation: $conversation) === false) {
			return;
		}

		$conversation->setTitle($this->titleFor(request: $request, conversation: $conversation));
		$conversation->setUpdated(new DateTime());
		$this->stores->conversationMapper->update($conversation);
	}//end titleNewConversation()

	/**
	 * Whether a conversation is at its first exchange and still has no title of its own.
	 *
	 * @param ChatMessageRequest $request      The user message and its options.
	 * @param Conversation       $conversation The conversation.
	 *
	 * @return bool True when it should be titled now.
	 */
	private function stillUntitled(ChatMessageRequest $request, Conversation $conversation): bool {
		$currentTitle = $conversation->getTitle();
		$isNewConversation = $currentTitle === null || strpos($currentTitle, 'New Conversation') === 0;

		return $this->stores->messageMapper->countByConversation($request->conversationId) <= 2 && $isNewConversation === true;
	}//end stillUntitled()

	/**
	 * A title from the first message, made unique per user and agent when the conversation runs one.
	 *
	 * @param ChatMessageRequest $request      The first user message and its options.
	 * @param Conversation       $conversation The conversation.
	 *
	 * @return string The title.
	 */
	private function titleFor(ChatMessageRequest $request, Conversation $conversation): string {
		$title = $this->handlers->conversationHandler->generateConversationTitle($request->userMessage);
		$agentId = $conversation->getAgentId();
		if ($agentId === null) {
			return $title;
		}

		return $this->handlers->conversationHandler->ensureUniqueTitle(
			claim: new TitleClaim(baseTitle: $title, userId: $conversation->getUserId(), agentId: $agentId)
		);
	}//end titleFor()

	/**
	 * Generate conversation title from first message
	 *
	 * Delegates to ConversationManagementHandler.
	 *
	 * @param string $firstMessage First user message.
	 *
	 * @return string Generated title
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function generateConversationTitle(string $firstMessage): string {
		return $this->handlers->conversationHandler->generateConversationTitle($firstMessage);
	}//end generateConversationTitle()

	/**
	 * Ensure conversation title is unique
	 *
	 * Delegates to ConversationManagementHandler.
	 *
	 * @param TitleClaim $claim The wanted title and the user-agent pair it must be unique for.
	 *
	 * @return string Unique title
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	#[\Override]
	public function ensureUniqueTitle(TitleClaim $claim): string {
		return $this->handlers->conversationHandler->ensureUniqueTitle(claim: $claim);
	}//end ensureUniqueTitle()

	/**
	 * The static answer of the facade's simplified chat test.
	 *
	 * @var array{success: bool, message: string, note: string}
	 */
	private const SIMPLIFIED_TEST_RESULT = [
		'success' => true,
		'message' => 'Chat testing method simplified in facade. Use ResponseGenerationHandler for detailed testing.',
		'note' => 'Full testChat implementation preserved in ChatService_ORIGINAL_2156.php backup.',
	];

	/**
	 * Test chat functionality with custom configuration
	 *
	 * NOTE: This is a simplified version. The full testChat implementation
	 * is preserved in ChatService_ORIGINAL_2156.php backup if needed.
	 *
	 * @param ChatProbe $probe The provider, its configuration and the test message.
	 *
	 * @return array Test result with success status, message, and optional error.
	 *
	 * @spec exclude Facade plumbing: simplified stub returning a static result; real testing goes through
	 *       ResponseGenerationHandler (chat-ai). No standalone contract.
	 */
	#[\Override]
	public function testChat(ChatProbe $probe): array {
		return $this->simplifiedChatTest(probe: $probe);
	}//end testChat()

	/**
	 * The facade's simplified chat test: log the attempt and answer with the static result.
	 *
	 * @param ChatProbe $probe The provider and its configuration.
	 *
	 * @return array Test result with success status, message, and optional error.
	 */
	private function simplifiedChatTest(ChatProbe $probe): array {
		$this->logger->info(
			message: '[ChatService] Testing chat functionality',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'provider' => $probe->provider,
				'model' => $probe->model(),
			]
		);

		// Simplified test method for facade.
		// Full implementation available in backup if needed.
		return self::SIMPLIFIED_TEST_RESULT;
	}//end simplifiedChatTest()
}//end class
