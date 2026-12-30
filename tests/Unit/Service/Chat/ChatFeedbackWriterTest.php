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
		$feedbackMapper = $this->createMock(FeedbackMapperInterface::class);
		$feedbackMapper->method('findByMessage')->willReturn(null);
		$feedbackMapper->expects($this->once())->method('insert')->willReturnCallback(fn (Feedback $f) => $f);
		$feedbackMapper->expects($this->never())->method('update');

		$writer = new ChatFeedbackWriter($feedbackMapper, static fn (int $id): int => 0, $this->createMock(LoggerInterface::class));
		$saved  = $writer->save(
			conversation: $this->conversation(),
			userId: 'alice',
			input: ['messageId' => 42, 'type' => 'positive', 'comment' => 'good', 'organisation' => 'org-1']
		);

		$this->assertSame(42, $saved->getMessageId());
		$this->assertSame(7, $saved->getConversationId());
		$this->assertSame(4, $saved->getAgentId());
		$this->assertSame('alice', $saved->getUserId());
		$this->assertSame('org-1', $saved->getOrganisation());
		$this->assertSame('positive', $saved->getType());
	}//end testCreatesFeedbackWhenNoneExists()

	/**
	 * Feedback that exists is updated in place, never inserted twice.
	 *
	 * @return void
	 */
	public function testUpdatesExistingFeedback(): void {
		$existing = new Feedback();
		$existing->setType('positive');
		$feedbackMapper = $this->createMock(FeedbackMapperInterface::class);
		$feedbackMapper->method('findByMessage')->willReturn($existing);
		$feedbackMapper->expects($this->once())->method('update')->willReturnCallback(fn (Feedback $f) => $f);
		$feedbackMapper->expects($this->never())->method('insert');

		$writer = new ChatFeedbackWriter($feedbackMapper, static fn (int $id): int => 0, $this->createMock(LoggerInterface::class));
		$saved  = $writer->save(
			conversation: $this->conversation(),
			userId: 'alice',
			input: ['messageId' => 42, 'type' => 'negative', 'comment' => 'bad', 'organisation' => null]
		);

		$this->assertSame('negative', $saved->getType());
		$this->assertSame('bad', $saved->getComment());
	}//end testUpdatesExistingFeedback()

	/**
	 * A message belongs only to its own conversation, and an unknown message belongs to none.
	 *
	 * @return void
	 */
	public function testMessageInConversation(): void {
		$message = new Message();
		$message->setConversationId(7);
		$conversationOfMessage = static function (int $id) use ($message): int {
			if ($id === 1) {
				return $message->getConversationId();
			}

			throw new DoesNotExistException('none');
		};

		$writer = new ChatFeedbackWriter($this->createMock(FeedbackMapperInterface::class), $conversationOfMessage, $this->createMock(LoggerInterface::class));

		$this->assertTrue($writer->messageInConversation(conversation: $this->conversation(), messageId: 1));
		$this->assertFalse($writer->messageInConversation(conversation: $this->conversation(), messageId: 2));
	}//end testMessageInConversation()

	/**
	 * A message without a conversation is not in the conversation, and does not throw.
	 *
	 * @return void
	 */
	public function testMessageWithoutConversationIsNotInTheConversation(): void {
		$writer = new ChatFeedbackWriter($this->createMock(FeedbackMapperInterface::class), static fn (int $id): ?int => null, $this->createMock(LoggerInterface::class));

		$this->assertFalse($writer->messageInConversation(conversation: $this->conversation(), messageId: 1));
	}//end testMessageWithoutConversationIsNotInTheConversation()
}//end class
