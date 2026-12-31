<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Unit tests for SmsSender.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\SmsMessage;
use OCA\OpenRegister\Notifications\Service\Notification\SmsRequest;
use OCA\OpenRegister\Notifications\Service\Notification\SmsSender;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageDispatcherInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A notification SMS goes out through the dispatch leaf; a missing number is a logged skip.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\SmsSender::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\SmsMessage::class)]
#[UsesClass(SmsRequest::class)]
final class SmsSenderTest extends TestCase {

	/** @var MessageDispatcherInterface&MockObject */
	private MessageDispatcherInterface $dispatcher;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private SmsSender $sender;

	protected function setUp(): void {
		parent::setUp();
		$this->dispatcher = $this->createMock(type: MessageDispatcherInterface::class);
		$this->logger     = $this->createMock(type: LoggerInterface::class);
		$this->sender     = new SmsSender(dispatcher: $this->dispatcher, logger: $this->logger);
	}//end setUp()

	/**
	 * One SMS goes through the named source to the number, built from its configuration.
	 *
	 * @return void
	 */
	public function testASmsGoesOutThroughTheNamedSource(): void {
		$this->dispatcher->method('configurationOf')->with('messagebird-sms')
			->willReturn([SmsMessage::PATH_KEY => '/messages', SmsMessage::SENDER_KEY => 'Gemeente']);
		$this->dispatcher->expects($this->once())->method('dispatch')
			->with(
				'messagebird-sms',
				$this->callback(callback: static fn (OutboundMessage $m): bool => $m->path === '/messages'
					&& $m->body === ['originator' => 'Gemeente', 'recipients' => ['+31612345678'], 'body' => 'Calamity'])
			)
			->willReturn(['status' => 'sent', 'source' => 'messagebird-sms', 'response' => []]);

		$this->assertSame(expected: SmsSender::OUTCOME_DISPATCHED, actual: $this->sender->send(sms: new SmsRequest(source: 'messagebird-sms', phone: '+31612345678', text: 'Calamity')));
	}//end testASmsGoesOutThroughTheNamedSource()

	/**
	 * An object without a number is skipped and logged, and nothing is read or sent.
	 *
	 * @return void
	 */
	public function testAnEmptyNumberIsSkippedNotFailed(): void {
		$this->dispatcher->expects($this->never())->method('configurationOf');
		$this->dispatcher->expects($this->never())->method('dispatch');
		$this->logger->expects($this->once())->method('info');

		$this->assertSame(expected: SmsSender::OUTCOME_SKIPPED, actual: $this->sender->send(sms: new SmsRequest(source: 'cmcom-sms', phone: ' ', text: 'Calamity')));
	}//end testAnEmptyNumberIsSkippedNotFailed()

	/**
	 * A source without a send path or sender is a logged skip.
	 *
	 * @return void
	 */
	public function testAnIncompleteSourceIsSkipped(): void {
		$this->dispatcher->method('configurationOf')->willReturn([]);
		$this->dispatcher->expects($this->never())->method('dispatch');
		$this->logger->expects($this->once())->method('warning');

		$this->assertSame(expected: SmsSender::OUTCOME_SKIPPED, actual: $this->sender->send(sms: new SmsRequest(source: 'twilio-sms', phone: '+31612345678', text: 'Calamity')));
	}//end testAnIncompleteSourceIsSkipped()

	/**
	 * A source that answers unavailable is a failed send.
	 *
	 * @return void
	 */
	public function testAnUnavailableSourceFails(): void {
		$this->dispatcher->method('configurationOf')->willReturn([SmsMessage::PATH_KEY => '/send', SmsMessage::SENDER_KEY => 'Gemeente']);
		$this->dispatcher->method('dispatch')->willReturn(['unavailable' => true, 'cause' => 'upstream-service-down']);
		$this->logger->expects($this->once())->method('warning');

		$this->assertSame(expected: SmsSender::OUTCOME_FAILED, actual: $this->sender->send(sms: new SmsRequest(source: 'cmcom-sms', phone: '+31612345678', text: 'Calamity')));
	}//end testAnUnavailableSourceFails()
}//end class
