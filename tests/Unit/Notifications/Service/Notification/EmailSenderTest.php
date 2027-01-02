<?php

/**
 * The email channel sender: an address send with and without unsubscribe material.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-external-mail-carries-the-unsubscribe-link-req-ero-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSenderOptions;
use OCA\OpenRegister\Notifications\Service\Notification\MailAddressee;
use OCA\OpenRegister\Notifications\Service\Notification\MailContent;
use OCA\OpenRegister\Tests\Unit\Service\Notification\Fixture\RecordingMessage;
use OCA\OpenRegister\Tests\Unit\Service\Notification\Fixture\RecordingSymfonyMessage;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\EmailSender::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\UnsubscribeHeaders::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\MailAddressee::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\MailContent::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy::class)]
class EmailSenderTest extends TestCase {

	/**
	 * Every message handed to the mailer.
	 *
	 * @var array<int, RecordingMessage>
	 */
	private array $sent = [];

	private function sender(RecordingMessage $message, ?\OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy $policy = null, ?IUserManager $users = null): EmailSender {
		$mailer = $this->createMock(IMailer::class);
		$mailer->method('createMessage')->willReturn($message);
		$mailer->method('send')->willReturnCallback(
			function (RecordingMessage $msg): array {
				$this->sent[] = $msg;
				return [];
			}
		);

		return new EmailSender(
			userManager: ($users ?? $this->createMock(IUserManager::class)),
			mailer: $mailer,
			logger: $this->createMock(LoggerInterface::class),
			options: new EmailSenderOptions(channelPolicy: $policy)
		);
	}

	public function testUnsubscribeMaterialSetsTheHeaders(): void {
		$message = new RecordingSymfonyMessage();

		$outcome = $this->sender($message)->sendMailTo(
			new MailAddressee(address: 'piet@example.nl'),
			new MailContent(subject: 'Your case', body: 'Body', unsubscribe: ['url' => 'https://nc.example/u/abc', 'oneClickUrl' => 'https://nc.example/u/abc'])
		);

		$this->assertSame(EmailSender::OUTCOME_DISPATCHED, $outcome);
		$this->assertCount(1, $this->sent);
		$this->assertSame('<https://nc.example/u/abc>', $message->headers['List-Unsubscribe']);
		$this->assertSame('List-Unsubscribe=One-Click', $message->headers['List-Unsubscribe-Post']);
		$this->assertSame('Body', $message->body);
	}

	public function testNoMaterialSetsNoHeaders(): void {
		$message = new RecordingSymfonyMessage();

		$this->sender($message)->sendMailTo(new MailAddressee(address: 'piet@example.nl'), new MailContent(subject: 'S', body: 'B'));

		$this->assertSame([], $message->headers);
		$this->assertCount(1, $this->sent);
	}

	/**
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#scenario-a-mailer-without-headers-still-sends
	 *
	 * @return void
	 */
	public function testAMailerWithoutHeadersStillSends(): void {
		$message = new RecordingMessage();

		$outcome = $this->sender($message)->sendMailTo(
			new MailAddressee(address: 'piet@example.nl'),
			new MailContent(subject: 'S', body: 'B', unsubscribe: ['oneClickUrl' => 'https://nc.example/u/abc'])
		);

		$this->assertSame(EmailSender::OUTCOME_DISPATCHED, $outcome);
		$this->assertCount(1, $this->sent);
	}

	public function testSendMailToAddressesTheTrimmedAddressByItsName(): void {
		$message = new RecordingMessage();

		$outcome = $this->sender($message)->sendMailTo(
			addressee: new MailAddressee(address: ' piet@example.nl ', displayName: 'Piet'),
			content: new MailContent(subject: 'S', body: 'B')
		);

		$this->assertSame(EmailSender::OUTCOME_DISPATCHED, $outcome);
		$this->assertSame(['piet@example.nl' => 'Piet'], $message->to);
		$this->assertSame('S', $message->subject);
	}

	public function testSendMailToABlankAddressHasNoAddress(): void {
		$outcome = $this->sender(new RecordingMessage())->sendMailTo(
			addressee: new MailAddressee(address: '  '),
			content: new MailContent(subject: 'S', body: 'B')
		);

		$this->assertSame(EmailSender::OUTCOME_NO_ADDRESS, $outcome);
		$this->assertCount(0, $this->sent);
	}

	public function testSendMailToAnUnknownUserHasNoAddress(): void {
		$outcome = $this->sender(new RecordingMessage())->sendMail(uid: 'ghost', content: new MailContent(subject: 'S', body: 'B'));

		$this->assertSame(EmailSender::OUTCOME_NO_ADDRESS, $outcome);
		$this->assertCount(0, $this->sent);
	}

	/**
	 * The email channel's kill switch, read from app config.
	 *
	 * @param string|null $value The stored value; null for a config read that fails.
	 *
	 * @return \OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy
	 */
	private function policy(?string $value): \OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy {
		$config = $this->createMock(\OCP\IAppConfig::class);
		if ($value === null) {
			$config->method('getValueString')->willThrowException(new \RuntimeException('config table locked'));
		} else {
			$config->method('getValueString')->with('openregister', 'notification_channel_email_enabled', 'true')->willReturn($value);
		}

		return new \OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy(appConfig: $config, logger: $this->createMock(LoggerInterface::class));
	}

	public function testTheKillSwitchStopsMailToUsersAndToAddresses(): void {
		foreach (['false', '0'] as $value) {
			$sender = $this->sender(new RecordingMessage(), $this->policy($value));

			$this->assertSame(EmailSender::OUTCOME_KILL_SWITCH, $sender->sendMail(uid: 'piet', content: new MailContent(subject: 'S', body: 'B')));
			$this->assertSame(EmailSender::OUTCOME_KILL_SWITCH, $sender->sendMailTo(new MailAddressee(address: 'piet@example.nl'), new MailContent(subject: 'S', body: 'B')));
		}

		$this->assertCount(0, $this->sent);
	}

	public function testAnUnreadableKillSwitchFailsOpen(): void {
		$outcome = $this->sender(new RecordingMessage(), $this->policy(null))->sendMailTo(new MailAddressee(address: 'piet@example.nl'), new MailContent(subject: 'S', body: 'B'));

		$this->assertSame(EmailSender::OUTCOME_DISPATCHED, $outcome);
		$this->assertCount(1, $this->sent);
	}

	public function testAUserWithoutAnEmailAddressHasNoAddress(): void {
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getEMailAddress')->willReturn('');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('piet')->willReturn($user);

		$outcome = $this->sender(new RecordingMessage(), $this->policy('true'), $users)->sendMail(uid: 'piet', content: new MailContent(subject: 'S', body: 'B'));

		$this->assertSame(EmailSender::OUTCOME_NO_ADDRESS, $outcome);
		$this->assertCount(0, $this->sent);
	}
}
