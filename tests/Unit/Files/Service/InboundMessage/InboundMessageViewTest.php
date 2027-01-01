<?php

/**
 * InboundMessageView: a collected mail opens with its remote references held, per message.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage;

use OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView;
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteContentConsent;
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlBody;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure;
use OCA\OpenRegister\Kernel\Contracts\OperatorActionAuditInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteContentConsent::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AddressListSplitter::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderReader::class)]
class InboundMessageViewTest extends TestCase {

	/**
	 * A newsletter with a tracking pixel.
	 */
	private const EML = "From: Nieuwsbrief <nieuws@voorbeeld.nl>\r\n"
		. "To: pieter@zuiddrecht.nl\r\n"
		. "Subject: Nieuws van december\r\n"
		. "Date: Mon, 07 Dec 2026 09:00:00 +0100\r\n"
		. "Message-ID: <n1@voorbeeld.nl>\r\n"
		. "MIME-Version: 1.0\r\n"
		. "Content-Type: multipart/alternative; boundary=\"b1\"\r\n\r\n"
		. "--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nNieuws\r\n"
		. "--b1\r\nContent-Type: text/html; charset=utf-8\r\n\r\n"
		. "<html><body><p>Nieuws</p><img src=\"https://tracker.voorbeeld.nl/open.gif\"></body></html>\r\n"
		. "--b1--\r\n";

	/**
	 * The stored allowances.
	 *
	 * @var string
	 */
	private string $stored = '[]';

	/**
	 * Recorded audit actions.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $recorded = [];

	/**
	 * The view over one message file with the given name.
	 *
	 * @param string $name The file name.
	 *
	 * @return InboundMessageView
	 */
	private function view(string $name='nieuws.eml'): InboundMessageView {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('fopen')->willReturnCallback(static function () {
			$stream = fopen('php://memory', 'r+');
			fwrite($stream, self::EML);
			rewind($stream);
			return $stream;
		});
		$root = $this->createMock(IRootFolder::class);
		$folder = $this->createMock(Folder::class);
		$root->method('getById')->willReturnCallback(static fn (int $id): array => match ($id) {
			11 => [$file],
			12 => [$folder],
			default => [],
		});

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(fn (): string => $this->stored);
		$config->method('setUserValue')->willReturnCallback(function (string $uid, string $app, string $key, string $value): void {
			$this->stored = $value;
		});
		$audit = $this->createMock(OperatorActionAuditInterface::class);
		$audit->method('record')->willReturnCallback(function (string $action, array $changed): void {
			$this->recorded[] = [$action, $changed];
		});

		return new InboundMessageView(
			$root,
			new EmlParser($this->createMock(LoggerInterface::class)),
			new RemoteReferenceHold(),
			new RemoteContentConsent($config, $audit, $this->createMock(LoggerInterface::class))
		);
	}//end view()

	/**
	 * A tracking pixel does not fire: the handler opens the message, the image is held.
	 *
	 * @return void
	 */
	public function testATrackingPixelDoesNotFireOnOpening(): void {
		$message = $this->view()->show(fileId: 11, uid: 'pieter');

		$this->assertNotNull($message);
		$this->assertSame('Nieuws van december', $message['subject']);
		// The Date header reads back as ISO 8601, not as an empty string.
		$this->assertSame('2026-12-07T09:00:00+01:00', $message['date']);
		$this->assertSame(1, $message['remoteHeld']);
		$this->assertFalse($message['remoteAllowed']);
		$this->assertStringNotContainsString('tracker.voorbeeld.nl', (string) $message['html']);
		$this->assertSame([], $this->recorded);
	}//end testATrackingPixelDoesNotFireOnOpening()

	/**
	 * The handler allows it: the image is shown, the choice is recorded and kept for this message.
	 *
	 * @return void
	 */
	public function testAllowingRecordsTheChoiceForThisMessage(): void {
		$view    = $this->view();
		$allowed = $view->allowRemote(fileId: 11, uid: 'pieter');

		$this->assertNotNull($allowed);
		$this->assertTrue($allowed['remoteAllowed']);
		$this->assertStringContainsString('tracker.voorbeeld.nl', (string) $allowed['html']);
		$this->assertSame([[RemoteContentConsent::AUDIT_ACTION, ['fileId' => 11, 'heldReferences' => 1]]], $this->recorded);

		$again = $view->show(fileId: 11, uid: 'pieter');
		$this->assertTrue($again['remoteAllowed']);
	}//end testAllowingRecordsTheChoiceForThisMessage()

	/**
	 * A file that is no message answers null.
	 *
	 * @return void
	 */
	public function testAFileThatIsNoMessageAnswersNull(): void {
		$this->assertNull($this->view(name: 'nota.pdf')->show(fileId: 11, uid: 'pieter'));
		$this->assertNull($this->view()->show(fileId: 12, uid: 'pieter'));
		$this->assertNull($this->view()->allowRemote(fileId: 99, uid: 'pieter'));
		$this->assertSame([], $this->recorded);
	}//end testAFileThatIsNoMessageAnswersNull()

	/**
	 * A header value that is neither scalar nor a date reads as nothing; the rest of the list stays.
	 *
	 * @return void
	 */
	public function testANonScalarHeaderPartReadsAsNothing(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('lijst.eml');
		$root = $this->createMock(IRootFolder::class);
		$root->method('getById')->willReturn([$file]);
		$parser = $this->createMock(EmlParser::class);
		$parser->method('parse')->willReturn(
			new EmlStructure(
				headers: ['subject' => ['Eerste', ['genest'], 3], 'from' => new \stdClass()],
				body: new EmlBody(plainText: 'Tekst', html: null),
				attachments: []
			)
		);
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('[]');

		$message = (new InboundMessageView(
			$root,
			$parser,
			new RemoteReferenceHold(),
			new RemoteContentConsent($config, $this->createMock(OperatorActionAuditInterface::class), $this->createMock(LoggerInterface::class))
		))->show(fileId: 11, uid: 'pieter');

		$this->assertSame('Eerste, , 3', $message['subject']);
		$this->assertSame('', $message['from']);
		$this->assertSame('', $message['to']);
		$this->assertNull($message['html']);
		$this->assertSame(0, $message['remoteHeld']);
	}//end testANonScalarHeaderPartReadsAsNothing()
}//end class
