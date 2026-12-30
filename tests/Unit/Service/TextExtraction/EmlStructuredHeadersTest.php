<?php

/**
 * An EML message parses into populated headers and a flat text that holds its body.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/text-extraction-eml/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TextExtraction;

use DateTimeImmutable;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderParser::class)]
final class EmlStructuredHeadersTest extends TestCase {

	/**
	 * A message with the standard headers, an RFC 2047 encoded name and subject, and a plain-text body.
	 *
	 * @var string
	 */
	private const MESSAGE = "From: =?UTF-8?Q?Jos=C3=A9_Garc=C3=ADa?= <jose@example.com>\r\n"
		. "To: Bob <bob@example.com>, carol@example.com\r\n"
		. "Cc: dave@example.com\r\n"
		. "Subject: =?UTF-8?B?w4RuZGVyaW5n?=\r\n"
		. "Date: Tue, 29 Dec 2026 10:15:00 +0100\r\n"
		. "Message-ID: <m1@example.nl>\r\n"
		. "Content-Type: text/plain; charset=UTF-8\r\n"
		. "\r\nHallo wereld, dit is de inhoud.\r\n";

	/**
	 * The parser under test.
	 *
	 * @var EmlParser
	 */
	private EmlParser $parser;

	/**
	 * Build the parser.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->parser = new EmlParser(logger: new NullLogger());
	}//end setUp()

	/**
	 * The sender is parsed with its decoded name, the recipients are a list and the date is a point in time.
	 *
	 * @return void
	 */
	public function testTheStructuredParseReturnsPopulatedHeaders(): void {
		$headers = $this->parser->parseBytes(bytes: self::MESSAGE)->headers;

		$this->assertSame(expected: 'jose@example.com', actual: $headers['from']);
		$this->assertSame(expected: 'José García', actual: $headers['fromName']);
		$this->assertSame(expected: ['bob@example.com', 'carol@example.com'], actual: $headers['to']);
		$this->assertSame(expected: ['dave@example.com'], actual: $headers['cc']);
		$this->assertSame(expected: 'Ändering', actual: $headers['subject']);
		$this->assertInstanceOf(expected: DateTimeImmutable::class, actual: $headers['date']);
		$this->assertSame(expected: '2026-12-29T10:15:00+01:00', actual: $headers['date']->format(format: 'c'));
	}//end testTheStructuredParseReturnsPopulatedHeaders()

	/**
	 * The flat text an extraction stores is not empty and holds the body after the header block.
	 *
	 * @return void
	 */
	public function testTheFlatTextHoldsTheHeadersAndTheBody(): void {
		$text = $this->parser->flatten(structure: $this->parser->parseBytes(bytes: self::MESSAGE));

		$this->assertNotSame(expected: '', actual: trim($text));
		$this->assertStringContainsString(needle: 'Subject: Ändering', haystack: $text);
		$this->assertStringContainsString(needle: 'Hallo wereld, dit is de inhoud.', haystack: $text);
		$this->assertLessThan(
			expected: strpos(haystack: $text, needle: 'Hallo wereld'),
			actual: strpos(haystack: $text, needle: 'Subject:')
		);
	}//end testTheFlatTextHoldsTheHeadersAndTheBody()

	/**
	 * A message without a body still flattens its header block, so the stored text is never empty for a real message.
	 *
	 * @return void
	 */
	public function testAMessageWithoutABodyStillFlattensItsHeaders(): void {
		$structure = $this->parser->parseBytes(bytes: "From: a@example.com\r\nSubject: leeg\r\n\r\n");

		$this->assertStringContainsString(needle: 'Subject: leeg', haystack: $this->parser->flatten(structure: $structure));
	}//end testAMessageWithoutABodyStillFlattensItsHeaders()
}//end class
