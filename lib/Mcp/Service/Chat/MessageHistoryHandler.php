<?php

/**
 * OpenRegister Chat Message History Handler
 *
 * Handler for message storage and history management.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Chat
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
 */

namespace OCA\OpenRegister\Mcp\Service\Chat;

use DateTime;
use LLPhant\Chat\Enums\ChatRole;
use LLPhant\Chat\Message as LLPhantMessage;
use OCA\OpenRegister\Notifications\Db\Message;
use OCA\OpenRegister\Notifications\Db\MessageMapperInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Kernel\Contracts\Value\ChatMessageRequest;

/**
 * MessageHistoryHandler
 *
 * Handles message storage and conversation history building.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Chat
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */
class MessageHistoryHandler {
	/**
	 * Number of recent messages to keep in context
	 *
	 * @var int
	 */
	private const RECENT_MESSAGES_COUNT = 10;

	/**
	 * Constructor
	 *
	 * @param MessageMapperInterface $messageMapper Message mapper.
	 * @param LoggerInterface        $logger        Logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function __construct(
		private readonly MessageMapperInterface $messageMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build message history array for LLM
	 *
	 * Converts recent Message entities to LLPhantMessage format for LLM context.
	 *
	 * @param int $conversationId Conversation ID.
	 *
	 * @return array Array of LLPhantMessage objects
	 *
	 * @psalm-return list<LLPhantMessage>
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function buildMessageHistory(int $conversationId): array {
		// Get recent messages.
		$messages = $this->messageMapper->findRecentByConversation(
			$conversationId,
			self::RECENT_MESSAGES_COUNT
		);

		$this->logBuildingHistory(conversationId: $conversationId, messages: $messages);

		$history = $this->llmMessages(messages: $messages);
		$this->logHistoryBuilt(history: $history);

		return $history;
	}//end buildMessageHistory()

	/**
	 * Log that a conversation's history is built.
	 *
	 * @param LLPhantMessage[] $history The history.
	 *
	 * @return void
	 */
	private function logHistoryBuilt(array $history): void {
		$this->logger->info(
			message: '[MessageHistoryHandler] Message history built',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'historyCount' => count($history),
			]
		);
	}//end logHistoryBuilt()

	/**
	 * Log the start of building a conversation's history.
	 *
	 * @param int   $conversationId The conversation.
	 * @param array $messages       The recent messages found.
	 *
	 * @return void
	 */
	private function logBuildingHistory(int $conversationId, array $messages): void {
		$this->logger->debug(
			message: '[MessageHistoryHandler] Building message history',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'conversationId' => $conversationId,
				'messageCount' => count($messages),
			]
		);
	}//end logBuildingHistory()

	/**
	 * The stored messages as LLPhant messages, without the skipped ones.
	 *
	 * @param array $messages The stored messages.
	 *
	 * @return list<LLPhantMessage>
	 */
	private function llmMessages(array $messages): array {
		$history = [];
		foreach ($messages as $message) {
			$llmMessage = $this->toLlmMessage(message: $message);
			if ($llmMessage !== null) {
				$history[] = $llmMessage;
			}
		}

		return $history;
	}//end llmMessages()

	/**
	 * Convert one stored message to an LLPhant message, logging skipped ones.
	 *
	 * @param Message $message Stored message.
	 *
	 * @return LLPhantMessage|null Null when the message is skipped
	 */
	private function toLlmMessage(Message $message): ?LLPhantMessage {
		$content = $message->getContent();
		$role    = $message->getRole();
		$this->logAdding(role: $role, content: $content);

		// Only add messages that have both role and content.
		if (empty($role) === true || empty($content) === true) {
			$this->logSkipped(role: $role, content: $content);
			return null;
		}

		return $this->llmMessageFor(role: $role, content: $content);
	}//end toLlmMessage()

	/**
	 * Log a stored message on its way into the history.
	 *
	 * @param string|null $role    The message role.
	 * @param string|null $content The message content.
	 *
	 * @return void
	 */
	private function logAdding(?string $role, ?string $content): void {
		$this->logger->debug(
			message: '[MessageHistoryHandler] Adding message to history',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'role' => $role,
				'contentLength' => strlen($content ?? ''),
				'hasContent' => empty($content) === false,
				'hasRole' => empty($role) === false,
			]
		);
	}//end logAdding()

	/**
	 * Log a stored message left out of the history for lack of a role or content.
	 *
	 * @param string|null $role    The message role.
	 * @param string|null $content The message content.
	 *
	 * @return void
	 */
	private function logSkipped(?string $role, ?string $content): void {
		$this->logger->warning(
			message: '[MessageHistoryHandler] Skipping message with missing role or content',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'hasRole' => empty($role) === false,
				'hasContent' => empty($content) === false,
			]
		);
	}//end logSkipped()

	/**
	 * The LLPhant message for a role, or null (logged) for an unsupported role.
	 *
	 * @param string $role    Message role.
	 * @param string $content Message content.
	 *
	 * @return LLPhantMessage|null
	 */
	private function llmMessageFor(string $role, string $content): ?LLPhantMessage {
		if (in_array($role, ['user', 'assistant', 'system'], true) === false) {
			$this->logUnknownRole(role: $role);
			return null;
		}

		// The same message LLPhant's own named constructors build.
		$message          = new LLPhantMessage();
		$message->role    = match ($role) {
			'user' => ChatRole::User,
			'assistant' => ChatRole::Assistant,
			default => ChatRole::System,
		};
		$message->content = $content;

		return $message;
	}//end llmMessageFor()

	/**
	 * Log a message role the LLM history does not support.
	 *
	 * @param string $role Message role.
	 *
	 * @return void
	 */
	private function logUnknownRole(string $role): void {
		$this->logger->warning(
			message: '[MessageHistoryHandler] Unknown message role',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'role' => $role,
			]
		);
	}//end logUnknownRole()

	/**
	 * Store the user's message of a turn
	 *
	 * Persists the message with the CnAiContext snapshot the user sent with it
	 * (orchestrator §8), so future replays and the LLM can ground answers in the
	 * user's scope at send-time. An empty snapshot leaves the column at its
	 * DEFAULT '{}' to avoid noise in the audit trail.
	 *
	 * @param ChatMessageRequest $request The turn: conversation, message text and CnAiContext.
	 *
	 * @return Message Stored message entity
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function storeUserMessage(ChatMessageRequest $request): Message {
		$message = $this->draftMessage(role: Message::ROLE_USER, content: $request->userMessage);
		$message->setConversationId($request->conversationId);
		if ($this->hasEntries(value: $request->cnAiContext) === true) {
			$message->setContext($request->cnAiContext);
		}

		return $this->persistMessage(message: $message, sources: null);
	}//end storeUserMessage()

	/**
	 * Store the assistant's reply of a turn
	 *
	 * Persists the reply with its optional RAG sources metadata.
	 *
	 * @param int       $conversationId Conversation ID.
	 * @param ChatReply $reply          Reply content and its optional RAG sources.
	 *
	 * @return Message Stored message entity
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function storeAssistantMessage(int $conversationId, ChatReply $reply): Message {
		$message = $this->draftMessage(role: Message::ROLE_ASSISTANT, content: $reply->content);
		$message->setConversationId($conversationId);

		return $this->persistMessage(message: $message, sources: $reply->sources);
	}//end storeAssistantMessage()

	/**
	 * A new message with its uuid, role, content and creation time.
	 *
	 * @param string $role    Message role (user or assistant).
	 * @param string $content Message content.
	 *
	 * @return Message The unsaved message.
	 */
	private function draftMessage(string $role, string $content): Message {
		$message = new Message();
		$message->setUuid(Uuid::v4()->toRfc4122());
		$message->setRole($role);
		$message->setContent($content);
		$message->setCreated(new DateTime());

		return $message;
	}//end draftMessage()

	/**
	 * Attach the RAG sources when there are any, insert the message and log it.
	 *
	 * @param Message    $message The unsaved message.
	 * @param array|null $sources Optional RAG sources.
	 *
	 * @return Message Stored message entity
	 */
	private function persistMessage(Message $message, ?array $sources): Message {
		if ($this->hasEntries(value: $sources) === true) {
			$message->setSources($sources);
		}

		$this->messageMapper->insert($message);
		$this->logStored(message: $message, sources: $sources);

		return $message;
	}//end persistMessage()

	/**
	 * Log a stored message.
	 *
	 * @param Message    $message The stored message.
	 * @param array|null $sources Its RAG sources, if any.
	 *
	 * @return void
	 */
	private function logStored(Message $message, ?array $sources): void {
		$this->logger->debug(
			message: '[MessageHistoryHandler] Message stored',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'messageId' => $message->getId(),
				'conversationId' => $message->getConversationId(),
				'role' => $message->getRole(),
				'hasSources' => $this->hasEntries(value: $sources),
			]
		);
	}//end logStored()

	/**
	 * Whether an optional array is set and non-empty.
	 *
	 * @param array|null $value Optional array.
	 *
	 * @return bool
	 */
	private function hasEntries(?array $value): bool {
		return $value !== null && empty($value) === false;
	}//end hasEntries()
}//end class
