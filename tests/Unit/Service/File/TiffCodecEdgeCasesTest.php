<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\TiffCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The refusals and encodings of TiffCodec::decode() that the ImageMagick
 * fixtures do not reach: a TIFF with only reduced-resolution images, tags and
 * strips that point past the file, planar and mixed-depth layouts, an
 * unsupported predictor, white-is-zero 8-bit grey, raw Deflate, and broken
 * PackBits and LZW strips. Each TIFF is built by hand, little-endian, with its
 * strip data straight after the header and the directory after that.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
#[CoversClass(TiffCodec::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffEncoder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffColourModel::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffLayoutCheck::class)]
#[UsesClass(ImageRegionNotBurnableException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\TiffLzwDecoder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffBytes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffPageRows::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\File\TiffPageShape::class)]
final class TiffCodecEdgeCasesTest extends TestCase {

	/**
	 * Build a one-directory little-endian TIFF around one strip.
	 *
	 * Tags are `tag => list<int>` (LONG) or `tag => [type, list<int>]`. StripOffsets
	 * and StripByteCounts default to the one strip; pass them to override.
	 *
	 * @param array<int, mixed> $tags  The directory entries.
	 * @param string            $strip The strip bytes, stored at offset 8.
	 * @param int               $next  The next directory offset.
	 *
	 * @return string The TIFF.
	 */
	private static function tiff(array $tags, string $strip, int $next = 0): string {
		$tags += [273 => [8], 279 => [strlen($strip)]];
		ksort($tags);
		$ifdAt = (8 + strlen($strip));
		$extraAt = ($ifdAt + 2 + (12 * count($tags)) + 4);
		$head = pack('v', count($tags));
		$extra = '';
		foreach ($tags as $tag => $entry) {
			[$type, $values] = [4, $entry];
			if (isset($entry[1]) === true && is_array($entry[1]) === true) {
				[$type, $values] = $entry;
			}

			$data = '';
			foreach ($values as $value) {
				$format = 'V';
				if ($type === 3) {
					$format = 'v';
				}

				$data .= pack($format, $value);
			}

			$head .= pack('vvV', $tag, $type, count($values));
			if (strlen($data) <= 4) {
				$head .= str_pad($data, 4, "\x00");
				continue;
			}

			$head .= pack('V', ($extraAt + strlen($extra)));
			$extra .= $data;
		}

		return "II*\x00" . pack('V', $ifdAt) . $strip . $head . pack('V', $next) . $extra;
	}//end tiff()

	/**
	 * An 8-bit one-channel page of the given size.
	 *
	 * @param int   $width  Width.
	 * @param int   $height Height.
	 * @param array $more   Extra or overriding tags.
	 *
	 * @return array<int, mixed> The tags.
	 */
	private static function grey(int $width, int $height, array $more = []): array {
		return $more + [256 => [$width], 257 => [$height], 258 => [8], 259 => [1], 262 => [1], 277 => [1]];
	}//end grey()

	/**
	 * Codes packed MSB-first at 9 bits, as an LZW strip starts.
	 *
	 * @param list<int> $codes The codes.
	 *
	 * @return string The bytes.
	 */
	private static function lzw9(array $codes): string {
		$bits = '';
		foreach ($codes as $code) {
			$bits .= str_pad(decbin($code), 9, '0', STR_PAD_LEFT);
		}

		$bits = str_pad($bits, (int)(ceil(strlen($bits) / 8) * 8), '0');
		$out = '';
		foreach (str_split($bits, 8) as $byte) {
			$out .= chr(bindec($byte));
		}

		return $out;
	}//end lzw9()

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refused(): array {
		return [
			'only a reduced-resolution image' => [self::tiff(self::grey(2, 1, [254 => [1]]), "\x10\x20"), 'no full-resolution page'],
			'only an old-style thumbnail' => [self::tiff(self::grey(2, 1, [255 => [3, [2]]]), "\x10\x20"), 'no full-resolution page'],
			'a tag whose values lie past the file' => [
				"II*\x00" . pack('V', 8) . pack('v', 1) . pack('vvVV', 273, 4, 4, 4000) . pack('V', 0),
				'TIFF tag 273 points past the end',
			],
			'no strip offsets' => [
				"II*\x00" . pack('V', 8) . pack('v', 4) . pack('vvVV', 256, 4, 1, 2) . pack('vvVV', 257, 4, 1, 1)
					. pack('vvVV', 258, 3, 1, 8) . pack('vvVV', 262, 3, 1, 1) . pack('V', 0),
				'strips are missing',
			],
			'fewer strips than the rows need' => [self::tiff(self::grey(2, 3, [278 => [1]]), "\x10\x20"), 'do not cover the page'],
			'strip offsets and counts that differ in number' => [
				self::tiff(self::grey(2, 2, [278 => [1], 273 => [8, 9], 279 => [2]]), "\x10\x20\x30\x40"),
				'do not cover the page',
			],
			'separate planes' => [self::tiff(self::grey(2, 1, [284 => [3, [2]]]), "\x10\x20"), 'planar or bit-reversed'],
			'reversed fill order' => [self::tiff(self::grey(2, 1, [266 => [3, [2]]]), "\x10\x20"), 'planar or bit-reversed'],
			'samples of mixed depth' => [
				self::tiff([256 => [1], 257 => [1], 258 => [3, [8, 8, 16]], 262 => [2], 277 => [3]], "\x01\x02\x03\x04"),
				'mixed bit depth',
			],
			'floating-point predictor' => [self::tiff(self::grey(2, 1, [317 => [3, [3]]]), "\x10\x20"), 'predictor 3'],
			'horizontal predictor on 1-bit samples' => [self::tiff(self::grey(8, 1, [258 => [1], 317 => [3, [2]]]), "\xF0"), 'predictor 2'],
			'a strip that runs past the file' => [self::tiff(self::grey(2, 1, [279 => [4000]]), "\x10\x20"), 'runs past the end'],
			'a Deflate strip that is neither zlib nor raw deflate' => [self::tiff(self::grey(2, 1, [259 => [8]]), 'garbage!'), 'strip is corrupt'],
			'a PackBits literal run cut short' => [self::tiff(self::grey(4, 1, [259 => [32773]]), "\x05ab"), 'strip is corrupt'],
			'a PackBits repeat without its byte' => [self::tiff(self::grey(4, 1, [259 => [32773]]), "\xFD"), 'strip is corrupt'],
			'an LZW strip that ends before the page does' => [self::tiff(self::grey(4, 1, [259 => [5]]), self::lzw9([256, 65, 257])), 'strip is corrupt'],
		];
	}//end refused()

	#[DataProvider('refused')]
	public function testItIsRefusedWithItsReason(string $bytes, string $why): void {
		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage($why);

		(new TiffCodec())->decode($bytes, 'scan.tif');
	}//end testItIsRefusedWithItsReason()

	public function testAReducedImageAfterTheFullPageIsSkipped(): void {
		$thumb = self::tiff(self::grey(1, 1, [254 => [1]]), "\x99");
		// The thumbnail directory sits at its own offset 9 + its strip; place it after the page as a second file part.
		$page = self::tiff(self::grey(2, 1), "\x10\x20");
		$thumbIfd = (strlen($page) + (unpack('V', substr($thumb, 4, 4))[1]));
		$thumbStripAt = (strlen($page) + 8);
		$thumb = str_replace(pack('vvVV', 273, 4, 1, 8), pack('vvVV', 273, 4, 1, $thumbStripAt), $thumb);
		$page = substr($page, 0, -4) . pack('V', $thumbIfd);

		$pages = (new TiffCodec())->decode($page . $thumb, 'two.tif');

		$this->assertCount(1, $pages);
		$this->assertSame("\x10\x20", $pages[0]['pixels']);
	}//end testAReducedImageAfterTheFullPageIsSkipped()

	public function testStripsBeyondThePageHeightAreIgnored(): void {
		$tiff = self::tiff(self::grey(2, 2, [278 => [1], 273 => [8, 10, 12], 279 => [2, 2, 4000]]), "\x01\x02\x03\x04");

		$page = (new TiffCodec())->decode($tiff, 'extra.tif')[0];

		$this->assertSame("\x01\x02\x03\x04", $page['pixels'], 'The third strip lies below the page and is not read.');
	}//end testStripsBeyondThePageHeightAreIgnored()

	public function testEightBitWhiteIsZeroGreyIsInverted(): void {
		$tiff = self::tiff(self::grey(3, 1, [262 => [3, [0]]]), "\x00\x40\xFF");

		$page = (new TiffCodec())->decode($tiff, 'wiz.tif')[0];

		$this->assertSame(1, $page['channels']);
		$this->assertSame("\xFF\xBF\x00", $page['pixels'], 'Zero is white, so 255 - value gives black-is-zero grey.');
	}//end testEightBitWhiteIsZeroGreyIsInverted()

	public function testWhiteIsZeroGreyKeepsItsAlphaUninverted(): void {
		$tiff = self::tiff(self::grey(2, 1, [262 => [3, [0]], 277 => [2], 338 => [3, [2]]]), "\x00\x80\xFF\x10");

		$page = (new TiffCodec())->decode($tiff, 'wiza.tif')[0];

		$this->assertSame(2, $page['channels']);
		$this->assertSame("\xFF\x80\x00\x10", $page['pixels'], 'Grey samples invert, alpha samples do not.');
	}//end testWhiteIsZeroGreyKeepsItsAlphaUninverted()

	public function testARawDeflateStripWithoutAZlibHeaderDecodes(): void {
		$tiff = self::tiff(self::grey(4, 1, [259 => [32946]]), gzdeflate("\x01\x02\x03\x04"));

		$this->assertSame("\x01\x02\x03\x04", (new TiffCodec())->decode($tiff, 'raw.tif')[0]['pixels']);
	}//end testARawDeflateStripWithoutAZlibHeaderDecodes()

	public function testAPackBitsNoOpByteIsSkipped(): void {
		// 128 is PackBits' no-op; 0x02 then copies the next three bytes literally.
		$tiff = self::tiff(self::grey(3, 1, [259 => [32773]]), "\x80\x02abc");

		$this->assertSame('abc', (new TiffCodec())->decode($tiff, 'noop.tif')[0]['pixels']);
	}//end testAPackBitsNoOpByteIsSkipped()

	public function testAnLzwStripMayEndWithItsEndCode(): void {
		$tiff = self::tiff(self::grey(2, 1, [259 => [5]]), self::lzw9([256, 65, 66, 257]));

		$this->assertSame('AB', (new TiffCodec())->decode($tiff, 'eoi.tif')[0]['pixels']);
	}//end testAnLzwStripMayEndWithItsEndCode()
}//end class
