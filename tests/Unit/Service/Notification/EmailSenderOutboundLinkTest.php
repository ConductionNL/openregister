<?php

/**
 * EmailSender: a mail sent from an object carries a minted Message-ID and is linked to the object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSenderOptions;
use OCA\OpenRegister\Notifications\Service\Notification\MailAddressee;
use OCA\OpenRegister\Notifications\Service\Notification\MailContent;
use OCA\OpenRegister\Kernel\Contracts\MailObjectBinding;
use OCA\OpenRegister\Notifications\Service\OutboundMailLinkWriter;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCA\OpenRegister\Tests\Unit\Service\Notification\Fixture\RecordingMessage;
use OCA\OpenRegister\Tests\Unit\Service\Notification\Fixture\RecordingSymfonyMessage;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\EmailSender::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\OutboundMailLinkWriter::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\MailAddressee::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\MailContent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\MailObjectBinding::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink\EmailLinkFieldTypes::class)]
#[UsesClass(\OCA\OpenRegister\Db\RfcMessageIdColumn::class)]
class EmailSenderOutboundLinkTest extends TestCase {

	/** @var EmailLink[] The links stored. */
	private array $stored = [];

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	private function sender(RecordingMessage $message, bool $sendFails = false, bool $insertFails = false, ?LoggerInterface $logger = null): EmailSender {
		$mailer = $this->createMock(IMailer::class);
		$mailer->method('createMessage')->willReturn($message);
		if ($sendFails === true) {
			$mailer->method('send')->willThrowException(new RuntimeException('smtp down'));
		}

		$links = $this->createMock(EmailLinkMapperInterface::class);
		$links->method('insert')->willReturnCallback(
			function (EmailLink $link) use ($insertFails): EmailLink {
				if ($insertFails === true) {
					throw new RuntimeException('table gone');
				}

				$this->stored[] = $link;
				return $link;
			}
		);

		return new EmailSender(
			userManager: $this->createMock(IUserManager::class),
			mailer: $mailer,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
			options: new EmailSenderOptions(outboundLinks: new OutboundMailLinkWriter(links: $links))
		);
	}

	private function bound(): MailContent {
		return new MailContent(
			subject: 'Uw aanvraag',
			body: 'Body',
			object: new MailObjectBinding(objectUuid: 'case-1', registerId: 4, schemaId: 9, linkedBy: 'alice')
		);
	}

	public function testAMailSentFromAnObjectIsLinkedOutboundWithItsMintedMessageId(): void {
		$message = new RecordingSymfonyMessage();

		$outcome = $this->sender($message)->sendMailTo(new MailAddressee(address: 'piet@example.nl', displayName: 'Piet'), $this->bound());

		$this->assertSame(EmailSender::OUTCOME_DISPATCHED, $outcome);
		$this->assertMatchesRegularExpression('/^<[0-9a-f]{32}@[a-z0-9.-]+>$/', $message->headers['Message-ID']);
		$this->assertCount(1, $this->stored);
		$link = $this->stored[0];
		$this->assertSame($message->headers['Message-ID'], $link->getRfcMessageId());
		$this->assertSame($message->headers['Message-ID'], $link->getMailMessageUid());
		$this->assertSame(EmailLink::DIRECTION_OUTBOUND, $link->getDirection());
		$this->assertSame(['case-1', 4, 9, 0, 0], [$link->getObjectUuid(), $link->getRegisterId(), $link->getSchemaId(), $link->getMailAccountId(), $link->getMailMessageId()]);
		$this->assertSame(['Uw aanvraag', 'alice'], [$link->getSubject(), $link->getLinkedBy()]);
		$this->assertSame('outbound', $link->details()['direction']);
		$this->assertSame('Piet', $link->details()['recipientName']);
	}

	public function testTheMintedMessageIdCarriesTheHostNameInLowerCase(): void {
		FunctionShadow::override('gethostname', static fn (array $args, callable $real): string => 'NC-01.Gemeente.NL');
		$message = new RecordingSymfonyMessage();

		$this->sender($message)->sendMailTo(new MailAddressee(address: 'piet@example.nl'), $this->bound());

		$this->assertMatchesRegularExpression('/^<[0-9a-f]{32}@nc-01\.gemeente\.nl>$/', $message->headers['Message-ID']);
	}

	public function testAHostNameThatIsNoDomainMintsTheMessageIdOnTheLocalFallback(): void {
		FunctionShadow::override('gethostname', static fn (array $args, callable $real): string => 'nc host_01');
		$message = new RecordingSymfonyMessage();

		$this->sender($message)->sendMailTo(new MailAddressee(address: 'piet@example.nl'), $this->bound());

		$this->assertMatchesRegularExpression('/^<[0-9a-f]{32}@openregister\.localhost>$/', $message->headers['Message-ID']);
		$this->assertSame($message->headers['Message-ID'], $this->stored[0]->getRfcMessageId());
	}

	public function testAMailWithoutAnObjectGetsNoMessageIdAndNoLink(): void {
		$message = new RecordingSymfonyMessage();

		$this->sender($message)->sendMailTo(new MailAddressee(address: 'piet@example.nl'), new MailContent(subject: 'S', body: 'B'));

		$this->assertArrayNotHasKey('Message-ID', $message->headers);
		$this->assertSame([], $this->stored);
	}

	public function testAFailedSendIsNotLinked(): void {
		$outcome = $this->sender(new RecordingSymfonyMessage(), sendFails: true)->sendMailTo(new MailAddressee(address: 'piet@example.nl'), $this->bound());

		$this->assertSame(EmailSender::OUTCOME_FAILED, $outcome);
		$this->assertSame([], $this->stored);
	}

	public function testAMessageIdTheMailerAlreadySetIsReplacedByTheMintedOne(): void {
		$message = new RecordingSymfonyMessage();
		$message->headers['Message-ID'] = '<mailer-default@localhost>';

		$this->sender($message)->sendMailTo(new MailAddressee(address: 'piet@example.nl'), $this->bound());

		$this->assertMatchesRegularExpression('/^<[0-9a-f]{32}@[a-z0-9.-]+>$/', $message->headers['Message-ID']);
		$this->assertSame($message->headers['Message-ID'], $this->stored[0]->getRfcMessageId());
	}

	public function testAHeaderBagThatRefusesTheMessageIdIsLoggedAndTheMailSentUnlinked(): void {
		$message = new class extends RecordingMessage {
			public function getSymfonyEmail(): object {
				throw new RuntimeException('headers sealed');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('[EmailSender] could not set the Message-ID (headers sealed)');

		$outcome = $this->sender($message, logger: $logger)->sendMailTo(new MailAddressee(address: 'piet@example.nl'), $this->bound());

		$this->assertSame(EmailSender::OUTCOME_DISPATCHED, $outcome);
		$this->assertSame([], $this->stored);
	}

	public function testAMailerWithoutHeadersSendsUnlinked(): void {
		$outcome = $this->sender(new RecordingMessage())->sendMailTo(new MailAddressee(address: 'piet@example.nl'), $this->bound());

		$this->assertSame(EmailSender::OUTCOME_DISPATCHED, $outcome);
		$this->assertSame([], $this->stored);
	}

	public function testAFailedLinkWriteLeavesTheMailDispatched(): void {
		$message = new RecordingSymfonyMessage();

		$outcome = $this->sender($message, insertFails: true)->sendMailTo(new MailAddressee(address: 'piet@example.nl'), $this->bound());

		$this->assertSame(EmailSender::OUTCOME_DISPATCHED, $outcome);
		$this->assertArrayHasKey('Message-ID', $message->headers);
	}
}
