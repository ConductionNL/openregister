<?php

/**
 * Unit tests for EmlHeaderReader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use DateTimeImmutable;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderParser;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZBateson\MailMimeParser\Header\IHeader;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;

/**
 * EmlHeaderReader reads the header fields of a parsed mail into one array.
 *
 * @spec openspec/specs/text-extraction-eml/spec.md
 */
#[CoversClass(EmlHeaderReader::class)]
#[UsesClass(EmlHeaderParser::class)]
final class EmlHeaderReaderTest extends TestCase
{

    /**
     * Parse a raw message.
     *
     * @param string $raw The message, headers and body.
     *
     * @return IMessage
     */
    private static function message(string $raw): IMessage
    {
        return (new MailMimeParser())->parse($raw, false);
    }//end message()

    /**
     * A full set of headers is read into every field.
     *
     * @return void
     */
    public function testEveryHeaderIsRead(): void
    {
        $raw = "From: Anna de Vries <anna@example.nl>\r\n"
            ."To: bob@example.nl, Carol <carol@example.nl>\r\n"
            ."Cc: dave@example.nl\r\n"
            ."Reply-To: replies@example.nl\r\n"
            ."Subject: Vergunning 12\r\n"
            ."Date: Tue, 29 Dec 2026 10:15:00 +0100\r\n"
            ."Message-ID: <m3@example.nl>\r\n"
            ."In-Reply-To: <m2@example.nl>\r\n"
            ."References: <m1@example.nl> <m2@example.nl>\r\n"
            ."\r\n"
            ."Body\r\n";

        $headers = (new EmlHeaderReader())->read(message: self::message(raw: $raw));

        $this->assertSame('anna@example.nl', $headers['from']);
        $this->assertSame('Anna de Vries', $headers['fromName']);
        $this->assertSame(['bob@example.nl', 'carol@example.nl'], $headers['to']);
        $this->assertSame(['dave@example.nl'], $headers['cc']);
        $this->assertSame('replies@example.nl', $headers['replyTo']);
        $this->assertSame('Vergunning 12', $headers['subject']);
        $this->assertInstanceOf(DateTimeImmutable::class, $headers['date']);
        $this->assertSame('2026-12-29T10:15:00+01:00', $headers['date']->format(DATE_ATOM));
        $this->assertSame('m3@example.nl', $headers['messageId']);
        $this->assertSame('m2@example.nl', $headers['inReplyTo']);
        $this->assertSame(['m1@example.nl', 'm2@example.nl'], $headers['references']);
    }//end testEveryHeaderIsRead()

    /**
     * A message with only a From header has empty lists, no date and no thread ids.
     *
     * @return void
     */
    public function testMissingHeadersReadAsEmpty(): void
    {
        $headers = (new EmlHeaderReader())->read(message: self::message(raw: "From: anna@example.nl\r\n\r\nBody\r\n"));

        $this->assertSame([], $headers['to']);
        $this->assertSame([], $headers['cc']);
        $this->assertNull($headers['date']);
        $this->assertSame('', $headers['inReplyTo']);
        $this->assertSame([], $headers['references']);
    }//end testMissingHeadersReadAsEmpty()

    /**
     * A References header without bracketed ids reads as no references.
     *
     * @return void
     */
    public function testReferencesWithoutBracketedIdsAreEmpty(): void
    {
        $raw = "From: anna@example.nl\r\nReferences: no-brackets-here\r\n\r\nBody\r\n";

        $this->assertSame([], (new EmlHeaderReader())->read(message: self::message(raw: $raw))['references']);
    }//end testReferencesWithoutBracketedIdsAreEmpty()

    /**
     * An address header that is not parsed as an address list is split from its raw value.
     *
     * @return void
     */
    public function testANonAddressHeaderIsSplitFromItsValue(): void
    {
        $plain   = $this->createMock(IHeader::class);
        $message = $this->createMock(IMessage::class);
        $message->method('getHeader')->willReturnCallback(static fn (string $name): ?IHeader => ($name === 'To' ? $plain : null));
        $message->method('getHeaderValue')->willReturnCallback(
            static fn (string $name): ?string => ($name === 'To' ? 'bob@example.nl, carol@example.nl' : null)
        );

        $headers = (new EmlHeaderReader())->read(message: $message);

        $this->assertSame(['bob@example.nl', 'carol@example.nl'], $headers['to']);
        $this->assertSame([], $headers['cc']);
    }//end testANonAddressHeaderIsSplitFromItsValue()
}//end class
