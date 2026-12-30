<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Chat;

use OCA\OpenRegister\Db\Conversation;
use OCA\OpenRegister\Db\Feedback;
use OCA\OpenRegister\Db\FeedbackMapperInterface;
use OCA\OpenRegister\Db\Message;
use OCA\OpenRegister\Service\Chat\ChatFeedbackWriter;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One feedback per message and user: created first, updated after.
 */
class ChatFeedbackWriterTest extends TestCase {

	/**
	 * A conversation with id 7 and agent 4.
	 *
	 * @return Conversation The conversation.
	 */
	private function conversation(): Conversation {
		$conversation = new Conversation();
		$conversation->setId(7);
		$conversation->setAgentId(4);
		return $conversation;
	}//end conversation()

	/**
	 * A new feedback is inserted with the conversation, agent, user and organisation.
	 *
	 * @return void
	 */
	public function testCreatesFeedbackWhenNoneExists(): void {
		$feedbackMapper = $this->createMock(originalClassName: FeedbackMapperInterface::class);
		$feedbackMapper->method('findByMessage')->willReturn(null);
		$feedbackMapper->expects($this->once())->method('insert')->willReturnCallback(fn (Feedback $f) => $f);
		$feedbackMapper->expects($this->never())->method('update');

		$writer = new ChatFeedbackWriter(feedbackMapper: $feedbackMapper, messageConversation: static fn (int $id): int => 0, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$saved  = $writer->save(
			conversation: $this->conversation(),
			userId: 'alice',
			input: ['messageId' => 42, 'type' => 'positive', 'comment' => 'good', 'organisation' => 'org-1']
		);

		$this->assertSame(expected: 42, actual: $saved->getMessageId());
		$this->assertSame(expected: 7, actual: $saved->getConversationId());
		$this->assertSame(expected: 4, actual: $saved->getAgentId());
		$this->assertSame(expected: 'alice', actual: $saved->getUserId());
		$this->assertSame(expected: 'org-1', actual: $saved->getOrganisation());
		$this->assertSame(expected: 'positive', actual: $saved->getType());
	}//end testCreatesFeedbackWhenNoneExists()

	/**
	 * Feedback that exists is updated in place, never inserted twice.
	 *
	 * @return void
	 */
	public function testUpdatesExistingFeedback(): void {
		$existing = new Feedback();
		$existing->setType('positive');
		$feedbackMapper = $this->createMock(originalClassName: FeedbackMapperInterface::class);
		$feedbackMapper->method('findByMessage')->willReturn($existing);
		$feedbackMapper->expects($this->once())->method('update')->willReturnCallback(fn (Feedback $f) => $f);
		$feedbackMapper->expects($this->never())->method('insert');

		$writer = new ChatFeedbackWriter(feedbackMapper: $feedbackMapper, messageConversation: static fn (int $id): int => 0, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$saved  = $writer->save(
			conversation: $this->conversation(),
			userId: 'alice',
			input: ['messageId' => 42, 'type' => 'negative', 'comment' => 'bad', 'organisation' => null]
		);

		$this->assertSame(expected: 'negative', actual: $saved->getType());
		$this->assertSame(expected: 'bad', actual: $saved->getComment());
	}//end testUpdatesExistingFeedback()

	/**
	 * A message belongs only to its own conversation, and an unknown message belongs to none.
	 *
	 * @return void
	 */
	public function testMessageInConversation(): void {
		$message = new Message();
		$message->setConversationId(7);
		$messageConversation = static function (int $id) use ($message): int {
			if ($id === 1) {
				return $message->getConversationId();
			}

			throw new DoesNotExistException('none');
		};

		$writer = new ChatFeedbackWriter(feedbackMapper: $this->createMock(originalClassName: FeedbackMapperInterface::class), messageConversation: $messageConversation, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertTrue(condition: $writer->messageInConversation(conversation: $this->conversation(), messageId: 1));
		$this->assertFalse(condition: $writer->messageInConversation(conversation: $this->conversation(), messageId: 2));
	}//end testMessageInConversation()

	/**
	 * A message without a conversation is not in the conversation, and does not throw.
	 *
	 * @return void
	 */
	public function testMessageWithoutConversationIsNotInTheConversation(): void {
		$writer = new ChatFeedbackWriter(feedbackMapper: $this->createMock(originalClassName: FeedbackMapperInterface::class), messageConversation: static fn (int $id): ?int => null, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertFalse(condition: $writer->messageInConversation(conversation: $this->conversation(), messageId: 1));
	}//end testMessageWithoutConversationIsNotInTheConversation()
}//end class
