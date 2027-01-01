<?php

/**
 * OpenRegister ChatFeedbackWriter
 *
 * Stores a user's feedback on one chat message: one feedback per message and
 * user, created the first time and updated after that.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Chat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Chat;

use Closure;
use OCA\OpenRegister\Db\Feedback;
use OCA\OpenRegister\Db\FeedbackMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ConversationInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use Psr\Log\LoggerInterface;

/**
 * Writes message feedback for the chat endpoints.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
class ChatFeedbackWriter {

	/**
	 * Constructor.
	 *
	 * The conversation lookup is a closure rather than the message mapper, so this Platform class does not
	 * depend on the Integrations message storage (ComponentDependencyRulesTest, story 21505).
	 *
	 * @param FeedbackMapperInterface $feedbackMapper      Feedback persistence.
	 * @param Closure(int): ?int      $messageConversation The conversation id of a message, null when it has none;
	 *                                                     throws DoesNotExistException for an unknown one.
	 * @param LoggerInterface         $logger              Logger.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function __construct(
		private readonly FeedbackMapperInterface $feedbackMapper,
		private readonly Closure $messageConversation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a message belongs to a conversation.
	 *
	 * @param Entity&ConversationInterface $conversation The conversation.
	 * @param int                          $messageId    The message id.
	 *
	 * @return bool True when the message exists and belongs to the conversation.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function messageInConversation(Entity&ConversationInterface $conversation, int $messageId): bool {
		try {
			return ($this->messageConversation)($messageId) === $conversation->getId();
		} catch (DoesNotExistException) {
			return false;
		}
	}//end messageInConversation()

	/**
	 * Create the user's feedback on a message, or update the one that exists.
	 *
	 * @param Entity&ConversationInterface $conversation The conversation of the message.
	 * @param string                       $userId       The user giving feedback.
	 * @param array                        $input        messageId, type, comment and organisation.
	 *
	 * @return Feedback The stored feedback.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function save(Entity&ConversationInterface $conversation, string $userId, array $input): Feedback {
		$existing = $this->feedbackMapper->findByMessage(messageId: $input['messageId'], userId: $userId);
		if ($existing !== null) {
			return $this->update(feedback: $existing, input: $input);
		}

		return $this->create(conversation: $conversation, userId: $userId, input: $input);
	}//end save()

	/**
	 * Update an existing feedback.
	 *
	 * @param Feedback $feedback The feedback.
	 * @param array    $input    The new type and comment.
	 *
	 * @return Feedback The updated feedback.
	 */
	private function update(Feedback $feedback, array $input): Feedback {
		$feedback->setType($input['type']);
		$feedback->setComment($input['comment']);

		$feedback = $this->feedbackMapper->update($feedback);
		$this->logSaved(feedback: $feedback, input: $input + ['action' => 'updated']);

		return $feedback;
	}//end update()

	/**
	 * Create a feedback.
	 *
	 * @param Entity&ConversationInterface $conversation The conversation of the message.
	 * @param string                       $userId       The user giving feedback.
	 * @param array                        $input        The feedback fields.
	 *
	 * @return Feedback The created feedback.
	 */
	private function create(Entity&ConversationInterface $conversation, string $userId, array $input): Feedback {
		$feedback = new Feedback();
		$feedback->setMessageId($input['messageId']);
		$feedback->setConversationId($conversation->getId());
		$feedback->setAgentId($conversation->getAgentId() ?? 0);
		$feedback->setUserId($userId);
		$feedback->setOrganisation($input['organisation']);
		$feedback->setType($input['type']);
		$feedback->setComment($input['comment']);

		$feedback = $this->feedbackMapper->insert($feedback);
		$this->logSaved(feedback: $feedback, input: $input + ['action' => 'created']);

		return $feedback;
	}//end create()

	/**
	 * Log that feedback was saved.
	 *
	 * @param Feedback $feedback The saved feedback.
	 * @param array    $input    The feedback fields and the action taken.
	 *
	 * @return void
	 */
	private function logSaved(Feedback $feedback, array $input): void {
		$this->logger->info(
			message: '[ChatController] Message feedback ' . $input['action'],
			context: ['file' => __FILE__, 'line' => __LINE__, 'feedbackId' => $feedback->getId(), 'messageId' => $input['messageId'],
				'type' => $input['type'], 'hasComment' => empty($input['comment']) === false]
		);
	}//end logSaved()
}//end class
