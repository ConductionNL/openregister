<?php

/**
 * EmlParser failure paths: a parser that throws on the outer or a nested
 * message, a Content-ID of only angle brackets, and a part that does not
 * expose its Content-Type parameters.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentPart;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentReader;
use OCA\OpenRegister\Exception\EmlParseException;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use ZBateson\MailMimeParser\MailMimeParser;
use ZBateson\MailMimeParser\Message\IMessagePart;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentFile::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentPart::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderReader::class)]
class EmlParserCoverageTest extends TestCase {

	private const NESTED = "Subject: outer\r\n"
		. "MIME-Version: 1.0\r\n"
		. "Content-Type: multipart/mixed; boundary=\"b1\"\r\n\r\n"
		. "--b1\r\nContent-Type: text/plain\r\n\r\nSee attached.\r\n"
		. "--b1\r\nContent-Type: message/rfc822; name=\"inner.eml\"\r\n"
		. "Content-Disposition: attachment; filename=\"inner.eml\"\r\n\r\n"
		. "Subject: inner\r\nContent-Type: text/plain\r\n\r\nInner body\r\n"
		. "--b1--\r\n";

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	private function withParser(EmlParser $subject, MailMimeParser $mime): void {
		$property = new ReflectionProperty(EmlParser::class, 'parser');
		$property->setValue($subject, $mime);
	}//end withParser()

	public function testParseBytesWrapsAParserFailureNamingOnlyTheClass(): void {
		$mime = $this->createMock(MailMimeParser::class);
		$mime->method('parse')->willThrowException(new RuntimeException('secret@example.org'));
		$subject = new EmlParser(logger: new NullLogger());
		$this->withParser($subject, $mime);

		try {
			$subject->parseBytes(bytes: "Subject: x\r\n\r\nbody");
			$this->fail('Expected EmlParseException');
		} catch (EmlParseException $error) {
			$this->assertSame('EML parse failure (RuntimeException)', $error->getMessage());
			$this->assertStringNotContainsString('secret', $error->getMessage());
		}
	}//end testParseBytesWrapsAParserFailureNamingOnlyTheClass()

	public function testNestedParseFailureIsLoggedAndTheOuterMessageSurvives(): void {
		$real  = new MailMimeParser();
		$calls = 0;
		$mime  = $this->createMock(MailMimeParser::class);
		$mime->method('parse')->willReturnCallback(
			static function ($resource, bool $attached) use ($real, &$calls) {
				$calls++;
				if ($calls > 1) {
					throw new RuntimeException('nested broken');
				}

				return $real->parse($resource, $attached);
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('debug')
			->with(
				'[EmlParser] Nested EML parse failure (RuntimeException)',
				$this->callback(static fn (array $context): bool => $context['depth'] === 1)
			);

		$subject = new EmlParser(logger: $logger);
		$this->withParser($subject, $mime);

		$structure = $subject->parseBytes(bytes: self::NESTED);

		$this->assertSame('outer', $structure->headers['subject']);
		$this->assertCount(1, $structure->attachments);
		$this->assertSame('message/rfc822', $structure->attachments[0]->mimeType);
		$this->assertNull($structure->attachments[0]->nestedEml);
		$this->assertSame(2, $calls);
	}//end testNestedParseFailureIsLoggedAndTheOuterMessageSurvives()

	public function testNestedMessageParsesWithTheRealParser(): void {
		$structure = (new EmlParser(logger: new NullLogger()))->parseBytes(bytes: self::NESTED);

		$this->assertNotNull($structure->attachments[0]->nestedEml);
		$this->assertSame('inner', $structure->attachments[0]->nestedEml->headers['subject']);
	}//end testNestedMessageParsesWithTheRealParser()

	public function testContentIdOfOnlyNestedAngleBracketsIsNull(): void {
		$eml = "Subject: inline\r\n"
			. "MIME-Version: 1.0\r\n"
			. "Content-Type: multipart/related; boundary=\"b2\"\r\n\r\n"
			. "--b2\r\nContent-Type: text/html\r\n\r\n<p>x</p>\r\n"
			. "--b2\r\nContent-Type: image/png\r\n"
			. "Content-Disposition: inline; filename=\"img.png\"\r\n"
			. "Content-ID: <<>>\r\n"
			. "Content-Transfer-Encoding: base64\r\n\r\n"
			. base64_encode('png-bytes') . "\r\n"
			. "--b2--\r\n";

		$structure = (new EmlParser(logger: new NullLogger()))->parseBytes(bytes: $eml);

		$this->assertCount(1, $structure->attachments);
		$this->assertSame('img.png', $structure->attachments[0]->filename);
		$this->assertNull($structure->attachments[0]->contentId);
	}//end testContentIdOfOnlyNestedAngleBracketsIsNull()

	public function testPartWithoutHeaderParameterAccessHasNoContentTypeName(): void {
		$part   = $this->createMock(IMessagePart::class);
		$method = new ReflectionMethod(EmlAttachmentReader::class, 'contentTypeName');

		$this->assertNull(
			$method->invoke(new EmlAttachmentReader(nestedParse: static fn (): null => null), new EmlAttachmentPart(part: $part, position: 1, depth: 0))
		);
	}//end testPartWithoutHeaderParameterAccessHasNoContentTypeName()

	private function ensureUtf8(EmlParser $subject, string $value): string {
		$method = new ReflectionMethod(EmlParser::class, 'ensureUtf8');

		return $method->invoke($subject, $value);
	}//end ensureUtf8()

	public function testUndetectableEncodingIsLoggedByLengthAndReturnedRaw(): void {
		FunctionShadow::override('mb_detect_encoding', static fn (array $args, callable $real): bool => false);
		$raw    = "caf\xE9 secret@example.org";
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with(
				'[EmlParser] Non-UTF-8 input — encoding detection failed; returning raw bytes',
				$this->callback(
					fn (array $context): bool => $context['value_bytes'] === strlen($raw)
						&& $context['candidates'] === ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ISO-8859-15']
						&& in_array($raw, $context, true) === false
				)
			);

		$this->assertSame($raw, $this->ensureUtf8(new EmlParser(logger: $logger), $raw));
	}//end testUndetectableEncodingIsLoggedByLengthAndReturnedRaw()

	public function testFailedTranscodingIsLoggedWithTheDetectedEncodingAndReturnedRaw(): void {
		FunctionShadow::override('mb_convert_encoding', static fn (array $args, callable $real): bool => false);
		$raw    = "caf\xE9";
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with(
				'[EmlParser] Non-UTF-8 input — transcoding to UTF-8 failed; returning raw bytes',
				$this->callback(
					static fn (array $context): bool => $context['value_bytes'] === 4
						&& $context['detected_from'] === 'ISO-8859-1'
						&& $context['target_encoding'] === 'UTF-8'
				)
			);

		$this->assertSame($raw, $this->ensureUtf8(new EmlParser(logger: $logger), $raw));
	}//end testFailedTranscodingIsLoggedWithTheDetectedEncodingAndReturnedRaw()
}//end class
