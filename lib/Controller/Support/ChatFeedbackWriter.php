<?php

/**
 * OpenRegister chat feedback writer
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

use OCA\OpenRegister\Db\Feedback;
use OCA\OpenRegister\Db\FeedbackMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ConversationInterface;
use OCP\AppFramework\Db\Entity;
use Psr\Log\LoggerInterface;

/**
 * Creates or updates the acting user's feedback on a chat message.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class ChatFeedbackWriter {
	/**
	 * Hold the collaborators.
	 *
	 * @param FeedbackMapperInterface $feedbackMapper The feedback mapper.
	 * @param LoggerInterface         $logger         The logger.
	 * @param string                  $userId         The acting user.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FeedbackMapperInterface $feedbackMapper,
		private readonly LoggerInterface $logger,
		private readonly string $userId
	) {
	}//end __construct()

	/**
	 * Create or update the acting user's feedback on a message of a conversation they own.
	 *
	 * @param Entity&ConversationInterface                                                     $conversation The conversation the message belongs to.
	 * @param array{messageId: int, type: string, comment: string, organisation: string|null} $input        The submitted feedback.
	 *
	 * @return Feedback The saved feedback.
	 */
	public function upsert(Entity&ConversationInterface $conversation, array $input): Feedback {
		$existing = $this->feedbackMapper->findByMessage(messageId: $input['messageId'], userId: $this->userId);
		if ($existing !== null) {
			return $this->update(feedback: $existing, input: $input);
		}

		return $this->create(conversation: $conversation, input: $input);
	}//end upsert()

	/**
	 * Update the acting user's existing feedback on a message.
	 *
	 * @param Feedback                                                                         $feedback The existing feedback.
	 * @param array{messageId: int, type: string, comment: string, organisation: string|null} $input    The submitted feedback.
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
	 * Create the acting user's feedback on a message.
	 *
	 * @param Entity&ConversationInterface                                                     $conversation The conversation the message belongs to.
	 * @param array{messageId: int, type: string, comment: string, organisation: string|null} $input        The submitted feedback.
	 *
	 * @return Feedback The created feedback.
	 */
	private function create(Entity&ConversationInterface $conversation, array $input): Feedback {
		$feedback = new Feedback();
		$feedback->setMessageId($input['messageId']);
		$feedback->setConversationId($conversation->getId());
		$feedback->setAgentId($conversation->getAgentId() ?? 0);
		$feedback->setUserId($this->userId);
		$feedback->setOrganisation($input['organisation']);
		$feedback->setType($input['type']);
		$feedback->setComment($input['comment']);

		$feedback = $this->feedbackMapper->insert($feedback);
		$this->logSaved(feedback: $feedback, input: $input + ['action' => 'created']);

		return $feedback;
	}//end create()

	/**
	 * Log that feedback was created or updated.
	 *
	 * @param Feedback                                                             $feedback The saved feedback.
	 * @param array{messageId: int, type: string, comment: string, action: string} $input    The submitted feedback and what was done with it.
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
