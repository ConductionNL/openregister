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
 * PDF's ASCII85Decode filter decodes the bytes an embedded JPEG was encoded from.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
 */
#[CoversClass(Ascii85Decoder::class)]
final class Ascii85DecoderTest extends TestCase {

	public function testFullGroupsDecodeToTheirBytes(): void {
		$this->assertSame('Man ', (new Ascii85Decoder())->decode(data: '9jqo^'));
		$this->assertSame('Man sure', (new Ascii85Decoder())->decode(data: '<~9jqo^F*2M7~>'));
	}

	public function testWhitespaceIsIgnoredAndZStandsForFourZeroBytes(): void {
		$this->assertSame("\0\0\0\0Man ", (new Ascii85Decoder())->decode(data: " z\n9jqo ^ "));
	}

	public function testAFinalPartialGroupOfNCharactersGivesNMinusOneBytes(): void {
		$this->assertSame('Man', (new Ascii85Decoder())->decode(data: '9jqo'));
	}

	public function testDataThatIsNotAscii85IsRefused(): void {
		$this->assertNull((new Ascii85Decoder())->decode(data: '9jqo{'));
	}
}
