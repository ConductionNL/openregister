<?php

/**
 * EmlRedactor tests: decoded body, headers and every attachment share one
 * map; documents go to the document redactor; nested messages recurse;
 * anything without a redactor, or whose redactor fails, is dropped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use DateTimeImmutable;
use OCA\OpenRegister\Files\Service\File\EmlRedactor;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentFile;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlBody;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for EmlRedactor.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\EmlRedactor::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\AnonymisedEmlStructure::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\AnonymisedEmlBody::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\AnonymisedEmlAttachment::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentFile::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
class EmlRedactorTest extends TestCase {

	/**
	 * The map every test applies.
	 *
	 * @var array<string, string>
	 */
	private const MAP = ['Jan de Vries' => '[PERSON: 1]', '06-12345678' => '[PHONE: 1]'];

	/**
	 * Every attachment the document redactor was asked for, by index.
	 *
	 * @var list<int>
	 */
	private array $documentCalls = [];

	/**
	 * An attachment.
	 *
	 * @param string            $name    The filename.
	 * @param string            $mime    The MIME type.
	 * @param string            $content The decoded bytes.
	 * @param bool              $inline  Whether it is inline.
	 * @param string|null       $cid     Its content id.
	 * @param EmlStructure|null $nested  A nested message.
	 *
	 * @return EmlAttachment
	 */
	private function attachment(string $name, string $mime, string $content, bool $inline = false, ?string $cid = null, ?EmlStructure $nested = null): EmlAttachment {
		return new EmlAttachment(new EmlAttachmentFile($name, $mime, $content), $inline, $cid, $nested);
	}//end attachment()

	/**
	 * A message.
	 *
	 * @param list<EmlAttachment> $attachments Its attachments.
	 *
	 * @return EmlStructure
	 */
	private function message(array $attachments = []): EmlStructure {
		return new EmlStructure(
			[
				'from' => 'Jan de Vries <jan@example.org>',
				'to' => ['Piet <piet@example.org>', 'jan de vries <jan@example.org>'],
				'cc' => [],
				'replyTo' => 'Jan de Vries <jan@example.org>',
				'subject' => 'Zaak van Jan de Vries',
				'date' => new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
			],
			new EmlBody('Bel Jan de Vries op 06-12345678.', '<p>Bel <b>Jan de Vries</b> op 06-12345678.</p>'),
			$attachments
		);
	}//end message()

	/**
	 * The redactor; its document redactor answers per index.
	 *
	 * @param array<int, string|RuntimeException|null> $documents The document redactor's answer per attachment index.
	 *
	 * @return EmlRedactor
	 */
	private function redactor(array $documents = []): EmlRedactor {
		return new EmlRedactor(
			self::MAP,
			function (EmlAttachment $attachment, int $index) use ($documents): ?string {
				$this->documentCalls[] = $index;
				$answer = ($documents[$index] ?? null);
				if ($answer instanceof RuntimeException) {
					throw $answer;
				}

				return $answer;
			},
			$this->createMock(LoggerInterface::class)
		);
	}//end redactor()

	/**
	 * Both decoded bodies and every display header lose the values; markup survives.
	 *
	 * @return void
	 */
	public function testBodiesAndHeadersAreRedactedOnDecodedText(): void {
		$result = $this->redactor()->redact($this->message());

		$this->assertSame('Bel [PERSON: 1] op [PHONE: 1].', $result->body->plain);
		$this->assertSame('<p>Bel <b>[PERSON: 1]</b> op [PHONE: 1].</p>', $result->body->html);
		$this->assertSame('[PERSON: 1] <jan@example.org>', $result->headers['from']);
		$this->assertSame('[PERSON: 1] <jan@example.org>', $result->headers['to'][1]);
		$this->assertSame('[PERSON: 1] <jan@example.org>', $result->headers['replyTo']);
		$this->assertSame('Zaak van [PERSON: 1]', $result->headers['subject']);
		$this->assertSame('2026-12-01T10:00:00+00:00', $result->headers['date']);
	}//end testBodiesAndHeadersAreRedactedOnDecodedText()

	/**
	 * Text attachments are redacted here; documents go to the document redactor; the rest is dropped.
	 *
	 * @return void
	 */
	public function testAttachmentsAreRoutedByFormat(): void {
		$result = $this->redactor([1 => '%PDF redacted', 2 => 'docx redacted'])->redact(
			$this->message(
				[
					$this->attachment('notitie.txt', 'text/plain', 'Jan de Vries belde'),
					$this->attachment('brief.pdf', 'application/pdf', '%PDF Jan de Vries'),
					$this->attachment('brief.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'PK...'),
					$this->attachment('lijst.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'PK Jan de Vries'),
					$this->attachment('foto.png', 'image/png', 'PNG', true, 'img1'),
				]
			)
		);

		$this->assertSame('[PERSON: 1] belde', $result->attachments[0]->redactedContent);
		$this->assertSame('%PDF redacted', $result->attachments[1]->redactedContent);
		$this->assertSame('docx redacted', $result->attachments[2]->redactedContent);
		$this->assertTrue($result->attachments[3]->unsupported);
		$this->assertNull($result->attachments[3]->redactedContent);
		$this->assertTrue($result->attachments[4]->unsupported);
		$this->assertSame([], $result->inlineImages);
		$this->assertSame([1, 2], $this->documentCalls);
	}//end testAttachmentsAreRoutedByFormat()

	/**
	 * A document whose redactor fails or gives nothing is dropped, never handed back raw.
	 *
	 * @return void
	 */
	public function testAFailingDocumentRedactorDropsTheContent(): void {
		$result = $this->redactor([0 => new RuntimeException('Jan de Vries'), 1 => null])->redact(
			$this->message([$this->attachment('a.pdf', 'application/pdf', 'raw Jan de Vries'), $this->attachment('b.pdf', 'application/pdf', 'raw')])
		);

		foreach ($result->attachments as $attachment) {
			$this->assertTrue($attachment->unsupported);
			$this->assertNull($attachment->redactedContent);
		}

		$this->assertStringNotContainsString('Jan de Vries', (string)json_encode($result));
	}//end testAFailingDocumentRedactorDropsTheContent()

	/**
	 * A nested message recurses with the same map; one beyond the parser's cap is dropped.
	 *
	 * @return void
	 */
	public function testANestedMessageRecursesAndOneBeyondTheCapIsDropped(): void {
		$result = $this->redactor()->redact(
			$this->message(
				[
					$this->attachment('fwd.eml', 'message/rfc822', 'raw', false, null, $this->message()),
					$this->attachment('deep.eml', 'message/rfc822', 'raw Jan de Vries'),
				]
			)
		);

		$this->assertSame('Bel [PERSON: 1] op [PHONE: 1].', $result->attachments[0]->nestedEml->body->plain);
		$this->assertFalse($result->attachments[0]->unsupported);
		$this->assertTrue($result->attachments[1]->unsupported);
		$this->assertNull($result->attachments[1]->redactedContent);
	}//end testANestedMessageRecursesAndOneBeyondTheCapIsDropped()

	/**
	 * A redacted inline part enters the cid map; serialisation base64-encodes the bytes.
	 *
	 * @return void
	 */
	public function testARedactedInlinePartEntersTheMapAndBytesAreBase64(): void {
		$result = $this->redactor()->redact($this->message([$this->attachment('kaart.html', 'text/html', '<p>Jan de Vries</p>', true, 'part1')]));

		$this->assertSame(['part1' => '<p>[PERSON: 1]</p>'], $result->inlineImages);
		$json = json_decode((string)json_encode($result), true);
		$this->assertSame(base64_encode('<p>[PERSON: 1]</p>'), $json['attachments'][0]['redactedContent']);
	}//end testARedactedInlinePartEntersTheMapAndBytesAreBase64()

	/**
	 * An unsupported attachment is logged with its position, its message's depth and the reason.
	 *
	 * @return void
	 */
	public function testAnUnsupportedAttachmentIsLoggedWithItsPositionDepthAndReason(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = $context;
			}
		);
		$redactor = new EmlRedactor(self::MAP, static fn (EmlAttachment $attachment, int $index): ?string => null, $logger);

		$redactor->redact(
			$this->message([$this->attachment('a.txt', 'text/plain', 'x'), $this->attachment('lijst.xlsx', 'application/zip', 'PK')]),
			2
		);

		$this->assertSame(
			[['index' => 1, 'mimeType' => 'application/zip', 'depth' => 2, 'reason' => 'no redactor for this format']],
			$logged
		);
	}//end testAnUnsupportedAttachmentIsLoggedWithItsPositionDepthAndReason()
}//end class
