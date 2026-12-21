<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\TiffCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only a classic TIFF header (little- or big-endian, magic 42) is read;
 * BigTIFF, a swapped byte order and anything shorter are refused up front.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(TiffCodec::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffEncoder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffColourModel::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffLayoutCheck::class)]
final class TiffCodecSniffTest extends TestCase {

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function tiffs(): array {
		return [
			'little-endian header only' => ["II*\x00"],
			'big-endian header only' => ["MM\x00*"],
			'little-endian with an offset' => ["II*\x00\x08\x00\x00\x00rest"],
			'big-endian with an offset' => ["MM\x00*\x00\x00\x00\x08rest"],
		];
	}//end tiffs()

	#[DataProvider('tiffs')]
	public function testAClassicTiffHeaderIsRecognised(string $bytes): void {
		$this->assertTrue(TiffCodec::looksLikeTiff(bytes: $bytes));
	}//end testAClassicTiffHeaderIsRecognised()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function notTiffs(): array {
		return [
			'empty' => [''],
			'three bytes of a header' => ["II*"],
			'little-endian BigTIFF' => ["II+\x00\x08\x00\x00\x00"],
			'big-endian BigTIFF' => ["MM\x00+\x00\x08\x00\x00"],
			'little-endian marker, big-endian magic' => ["II\x00*"],
			'big-endian marker, little-endian magic' => ["MM*\x00"],
			'mixed byte-order markers' => ["IM*\x00"],
			'lower-case marker' => ["ii*\x00"],
			'a PNG' => ["\x89PNG\r\n\x1a\n"],
			'a JPEG' => ["\xFF\xD8\xFF\xE0"],
			'a PDF' => ['%PDF-1.7'],
			'a header after a leading byte' => ["\x00II*\x00"],
		];
	}//end notTiffs()

	#[DataProvider('notTiffs')]
	public function testAnythingElseIsNot(string $bytes): void {
		$this->assertFalse(TiffCodec::looksLikeTiff(bytes: $bytes));
	}//end testAnythingElseIsNot()
}//end class
