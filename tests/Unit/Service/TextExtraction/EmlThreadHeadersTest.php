<?php

/**
 * EmlParser reads the reply-threading headers into the structure.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-email/spec.md#requirement-collected-mail-files-carry-their-thread-headers-req-rth-010
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ZBateson\MailMimeParser\MailMimeParser;

/**
 * REQ-RTH-010: `In-Reply-To` and `References` are read into the structure
 * with their angle brackets stripped, matched case-insensitively by header
 * name, and absent when the message carries no such header.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderParser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderReader::class)]
final class EmlThreadHeadersTest extends TestCase {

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
		$this->parser = new EmlParser(logger: $this->createMock(LoggerInterface::class));
	}//end setUp()

	/**
	 * Parse an EML string into a structure.
	 *
	 * @param string $eml The message source.
	 *
	 * @return EmlStructure
	 */
	private function structureFrom(string $eml): EmlStructure {
		return $this->parser->parseMessage(message: (new MailMimeParser())->parse($eml, false));
	}//end structureFrom()

	/**
	 * The one answered id and the whole ancestry are read, brackets stripped, in order.
	 *
	 * @return void
	 */
	public function testInReplyToAndReferencesAreRead(): void {
		$eml = "From: Alice <alice@example.com>\r\n"
			. "Subject: Re: uw verzoek\r\n"
			. "Message-ID: <reply@gemeente.nl>\r\n"
			. "In-Reply-To: <a1@gemeente.nl>\r\n"
			. "References: <a0@gemeente.nl> <a1@gemeente.nl>\r\n"
			. "\r\nBody.\r\n";

		$structure = $this->structureFrom(eml: $eml);

		$this->assertSame('a1@gemeente.nl', $structure->headers['inReplyTo']);
		$this->assertSame(['a0@gemeente.nl', 'a1@gemeente.nl'], $structure->headers['references']);
	}//end testInReplyToAndReferencesAreRead()

	/**
	 * A client writing the header names in lower case still threads.
	 *
	 * @return void
	 */
	public function testHeaderNamesAreCaseInsensitive(): void {
		$eml = "From: Alice <alice@example.com>\r\n"
			. "subject: hi\r\n"
			. "in-reply-to: <a1@gemeente.nl>\r\n"
			. "REFERENCES: <a1@gemeente.nl>\r\n"
			. "\r\nBody.\r\n";

		$structure = $this->structureFrom(eml: $eml);

		$this->assertSame('a1@gemeente.nl', $structure->headers['inReplyTo']);
		$this->assertSame(['a1@gemeente.nl'], $structure->headers['references']);
	}//end testHeaderNamesAreCaseInsensitive()

	/**
	 * A message with no threading headers carries an empty reply and references.
	 *
	 * @return void
	 */
	public function testAFirstMessageHasNoThreadHeaders(): void {
		$eml = "From: Alice <alice@example.com>\r\n"
			. "Subject: start\r\n"
			. "Message-ID: <first@gemeente.nl>\r\n"
			. "\r\nBody.\r\n";

		$structure = $this->structureFrom(eml: $eml);

		$this->assertSame('', $structure->headers['inReplyTo']);
		$this->assertSame([], $structure->headers['references']);
	}//end testAFirstMessageHasNoThreadHeaders()
}//end class
