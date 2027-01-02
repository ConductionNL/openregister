<?php

/**
 * MessageChannelsTest: the channels port hands every call to its sender, unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSenderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\InAppNotice;
use OCA\OpenRegister\Notifications\Service\Notification\MailAddressee;
use OCA\OpenRegister\Notifications\Service\Notification\MailContent;
use OCA\OpenRegister\Notifications\Service\Notification\MessageChannels;
use OCA\OpenRegister\Notifications\Service\Notification\MessageChannelSettings;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSenderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicyInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplatingInterface;
use OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues;
use OCA\OpenRegister\Notifications\Service\Notification\PushRideAlong;
use OCA\OpenRegister\Notifications\Service\Notification\TalkMessage;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSenderInterface;
use OCA\OpenRegister\Push\PushChannels;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each port method reaches exactly one sender with the same arguments and
 * returns its answer; the port's constants equal the senders' own.
 */
final class MessageChannelsTest extends TestCase {

	private EmailSenderInterface&MockObject $email;

	private NcNotificationSenderInterface&MockObject $inApp;

	private TalkSenderInterface&MockObject $talk;

	private NotificationChannelPolicyInterface&MockObject $policy;

	private NotificationTemplatingInterface&MockObject $templating;

	private MessageChannels $channels;

	protected function setUp(): void {
		$this->email = $this->createMock(EmailSenderInterface::class);
		$this->inApp = $this->createMock(NcNotificationSenderInterface::class);
		$this->talk = $this->createMock(TalkSenderInterface::class);
		$this->policy = $this->createMock(NotificationChannelPolicyInterface::class);
		$this->templating = $this->createMock(NotificationTemplatingInterface::class);
		$this->channels = new MessageChannels(
			emailSender: $this->email,
			inAppSender: $this->inApp,
			talkSender: $this->talk,
			settings: new MessageChannelSettings(channelPolicy: $this->policy, templating: $this->templating),
		);
	}//end setUp()

	/**
	 * An instance of a value without running its constructor: only its type matters here.
	 *
	 * @template T of object
	 * @param class-string<T> $class The value class.
	 *
	 * @return T
	 */
	private function value(string $class): object {
		return (new ReflectionClass($class))->newInstanceWithoutConstructor();
	}//end value()

	public function testItIsThePort(): void {
		self::assertInstanceOf(MessageChannelsInterface::class, $this->channels);
	}//end testItIsThePort()

	public function testIsChannelEnabledAsksThePolicy(): void {
		$this->policy->expects(self::once())->method('isChannelEnabled')->with('email')->willReturn(false);
		self::assertFalse($this->channels->isChannelEnabled(channel: 'email'));
	}//end testIsChannelEnabledAsksThePolicy()

	public function testSendMailsThroughTheEmailSender(): void {
		$this->email->expects(self::once())->method('send')->with('alice', 'Subject', 'Body')->willReturn('dispatched');
		self::assertSame('dispatched', $this->channels->send(uid: 'alice', subject: 'Subject', body: 'Body'));
	}//end testSendMailsThroughTheEmailSender()

	public function testSendMailToMailsThroughTheEmailSender(): void {
		$addressee = $this->value(MailAddressee::class);
		$content = $this->value(MailContent::class);
		$this->email->expects(self::once())->method('sendMailTo')->with(self::identicalTo($addressee), self::identicalTo($content))->willReturn('refused');
		self::assertSame('refused', $this->channels->sendMailTo(addressee: $addressee, content: $content));
	}//end testSendMailToMailsThroughTheEmailSender()

	public function testNotifyRaisesThroughTheInAppSender(): void {
		$notice = $this->value(InAppNotice::class);
		$this->inApp->expects(self::once())->method('notify')->with(self::identicalTo($notice))->willReturn('dispatched');
		self::assertSame('dispatched', $this->channels->notify(notice: $notice));
	}//end testNotifyRaisesThroughTheInAppSender()

	public function testEnqueuePushQueuesThroughTheInAppSender(): void {
		$push = $this->value(PushRideAlong::class);
		$this->inApp->expects(self::once())->method('enqueuePush')->with(self::identicalTo($push));
		$this->channels->enqueuePush(push: $push);
	}//end testEnqueuePushQueuesThroughTheInAppSender()

	public function testPostAsUserPostsThroughTalk(): void {
		$message = $this->value(TalkMessage::class);
		$this->talk->expects(self::once())->method('postAsUser')->with(self::identicalTo($message), 'bob')->willReturn('kill-switch');
		self::assertSame('kill-switch', $this->channels->postAsUser(talkMessage: $message, actorUid: 'bob'));
	}//end testPostAsUserPostsThroughTalk()

	public function testRenderFillsThroughTheTemplating(): void {
		$values = $this->value(PlaceholderValues::class);
		$this->templating->expects(self::once())->method('render')->with('Hi {name}', self::identicalTo($values))->willReturn('Hi Alice');
		self::assertSame('Hi Alice', $this->channels->render(template: 'Hi {name}', values: $values));
	}//end testRenderFillsThroughTheTemplating()

	public function testThePortConstantsAreTodaysLiterals(): void {
		self::assertSame('openregister', MessageChannelsInterface::APP_ID);
		self::assertSame('dispatched', MessageChannelsInterface::OUTCOME_DISPATCHED);
		self::assertSame('kill-switch', MessageChannelsInterface::OUTCOME_KILL_SWITCH);
		self::assertSame('or-object', MessageChannelsInterface::PUSH_OBJECT);
		self::assertSame('or-collection', MessageChannelsInterface::PUSH_COLLECTION);
	}//end testThePortConstantsAreTodaysLiterals()

	public function testTheSendersConstantsEqualThePorts(): void {
		self::assertSame(MessageChannelsInterface::APP_ID, NotificationChannelPolicyInterface::APP_ID);
		self::assertSame(MessageChannelsInterface::OUTCOME_DISPATCHED, EmailSenderInterface::OUTCOME_DISPATCHED);
		self::assertSame(MessageChannelsInterface::OUTCOME_KILL_SWITCH, TalkSenderInterface::OUTCOME_KILL_SWITCH);
		self::assertSame(MessageChannelsInterface::PUSH_OBJECT, PushChannels::OR_OBJECT);
		self::assertSame(MessageChannelsInterface::PUSH_COLLECTION, PushChannels::OR_COLLECTION);
	}//end testTheSendersConstantsEqualThePorts()
}//end class
