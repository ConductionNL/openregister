<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\Ascii85Decoder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * ASCII85 streams decode as PDF's ASCII85Decode filter writes them.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
 */
#[CoversClass(Ascii85Decoder::class)]
class Ascii85DecoderTest extends TestCase {

	public function testTheReferenceFormsDecode(): void {
		$decoder = new Ascii85Decoder();
		$this->assertSame('Man ', $decoder->decode('9jqo^'));
		$this->assertSame('Man ', $decoder->decode("<~9jq\no^~>"));
		$this->assertSame("\0\0\0\0Man", $decoder->decode('z9jqo~>'));
		$this->assertSame('', $decoder->decode('<~~>'));
	}//end testTheReferenceFormsDecode()

	public function testAnyBytesRoundTrip(): void {
		$bytes = random_bytes(1001);
		$this->assertSame($bytes, (new Ascii85Decoder())->decode(PdfImageFixture::ascii85($bytes)));
	}//end testAnyBytesRoundTrip()

	public function testDataThatIsNotAscii85IsRefused(): void {
		$decoder = new Ascii85Decoder();
		$this->assertNull($decoder->decode('9jq{o'), 'A character outside the alphabet.');
		$this->assertNull($decoder->decode('9jqo^9'), 'A final group of one character.');
	}//end testDataThatIsNotAscii85IsRefused()
}//end class
