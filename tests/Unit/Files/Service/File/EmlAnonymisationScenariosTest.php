<?php

/**
 * EML anonymisation scenarios: a quoted-printable body, a non-inline image, a log without PII.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/eml-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use DateTimeImmutable;
use OCA\OpenRegister\Files\Service\File\EmlRedactor;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentFile;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlBody;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The redactor over real parser output and over attachments the map cannot reach.
 */
class EmlAnonymisationScenariosTest extends TestCase {

	/**
	 * The shared replacement map.
	 *
	 * @var array<string, string>
	 */
	private const MAP = ['Jan de Vries' => '[PERSON: 1]'];

	/**
	 * Every log line the redactor wrote, message and context.
	 *
	 * @var list<array{string, array<string, mixed>}>
	 */
	private array $logged = [];

	/**
	 * A redactor whose document redactor fails with a message carrying the PII.
	 *
	 * @return EmlRedactor
	 */
	private function redactor(): EmlRedactor {
		$logger = $this->createMock(LoggerInterface::class);
		$record = function (string $message, array $context = []): void {
			$this->logged[] = [$message, $context];
		};
		$logger->method('info')->willReturnCallback($record);
		$logger->method('warning')->willReturnCallback($record);
		$logger->method('debug')->willReturnCallback($record);

		return new EmlRedactor(
			self::MAP,
			static function (EmlAttachment $attachment, int $index): ?string {
				throw new RuntimeException('Confidential: Jan de Vries in ' . $attachment->filename . ' #' . $index);
			},
			$logger
		);
	}//end redactor()

	/**
	 * A message with the given subject and attachments.
	 *
	 * @param string              $subject     The subject.
	 * @param list<EmlAttachment> $attachments The attachments.
	 *
	 * @return EmlStructure
	 */
	private function message(string $subject, array $attachments): EmlStructure {
		return new EmlStructure(
			['from' => 'Piet <piet@example.org>', 'to' => [], 'cc' => [], 'replyTo' => null, 'subject' => $subject, 'date' => new DateTimeImmutable('2026-12-01T10:00:00+00:00')],
			new EmlBody('Zie bijlage.', null),
			$attachments
		);
	}//end message()

	/**
	 * A quoted-printable body is decoded before redaction, so the value does not survive.
	 *
	 * The name is split by a soft line break and its space is written `=20`:
	 * redacting the raw transfer encoding would miss it.
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#scenario-quoted-printable-body-part-is-redacted
	 *
	 * @return void
	 */
	public function testAQuotedPrintableBodyPartIsRedacted(): void {
		$eml = "From: Piet <piet@example.org>\r\n"
			. "To: Klant <klant@example.org>\r\n"
			. "Subject: Melding\r\n"
			. "MIME-Version: 1.0\r\n"
			. "Content-Type: text/plain; charset=utf-8\r\n"
			. "Content-Transfer-Encoding: quoted-printable\r\n"
			. "\r\n"
			. "Bel Jan=20de V=\r\nries terug over de m=C3=A9lding.\r\n";
		$this->assertStringNotContainsString('Jan de Vries', $eml);

		$parsed = (new EmlParser($this->createMock(LoggerInterface::class)))->parseBytes($eml);
		$this->assertStringContainsString('Jan de Vries', (string)$parsed->body->plainText);

		$result = $this->redactor()->redact($parsed);

		$this->assertStringNotContainsString('Jan de Vries', (string)$result->body->plain);
		$this->assertStringContainsString('Bel [PERSON: 1] terug over de mélding.', (string)$result->body->plain);
	}//end testAQuotedPrintableBodyPartIsRedacted()

	/**
	 * A non-inline PNG attachment is flagged unsupported and carries no content.
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#scenario-image-attachment-is-flagged-content-dropped
	 *
	 * @return void
	 */
	public function testANonInlineImageAttachmentIsFlaggedAndItsContentDropped(): void {
		$png    = "\x89PNG\r\n\x1a\n" . 'Jan de Vries';
		$result = $this->redactor()->redact(
			$this->message('Foto', [new EmlAttachment(new EmlAttachmentFile('foto.png', 'image/png', $png), false, null, null)])
		);

		$this->assertCount(1, $result->attachments);
		$this->assertTrue($result->attachments[0]->unsupported);
		$this->assertNull($result->attachments[0]->redactedContent);
		$json = json_decode((string)json_encode($result), true);
		$this->assertTrue($json['attachments'][0]['unsupported']);
		$this->assertNull($json['attachments'][0]['redactedContent']);
		$this->assertStringNotContainsString(base64_encode($png), (string)json_encode($result));
	}//end testANonInlineImageAttachmentIsFlaggedAndItsContentDropped()

	/**
	 * The attachment-redaction log names neither the subject, the person nor the filename.
	 *
	 * Context keys stay within index, MIME type and depth plus a fixed reason or
	 * the failing exception's class name — never the exception's message.
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#scenario-attachment-redaction-log-contains-no-pii
	 *
	 * @return void
	 */
	public function testTheAttachmentRedactionLogContainsNoPii(): void {
		$this->redactor()->redact(
			$this->message(
				'Confidential: Jan de Vries',
				[new EmlAttachment(new EmlAttachmentFile('paspoort-de_vries.pdf', 'application/pdf', '%PDF Jan de Vries'), false, null, null)]
			)
		);

		$this->assertNotSame([], $this->logged);
		foreach ($this->logged as [$message, $context]) {
			$line = $message . ' ' . json_encode($context);
			$this->assertStringNotContainsString('Jan de Vries', $line);
			$this->assertStringNotContainsString('Confidential', $line);
			$this->assertStringNotContainsString('paspoort-de_vries.pdf', $line);
			$this->assertSame([], array_diff(array_keys($context), ['fileId', 'index', 'mimeType', 'depth', 'reason', 'error', 'redactor']));
			$this->assertSame(0, $context['index']);
			$this->assertSame('application/pdf', $context['mimeType']);
			$this->assertSame(0, $context['depth']);
		}
	}//end testTheAttachmentRedactionLogContainsNoPii()
}//end class
