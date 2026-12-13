<?php

/**
 * Reads and writes baseline TIFF without a native codec.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Generator;

/**
 * GD has no TIFF codec, and scans arrive as TIFF. This codec decodes the
 * baseline subset scanners write (strips, uncompressed, PackBits, LZW or
 * Deflate, 1 or 8 bits per sample, bilevel, grey, palette or RGB, with or
 * without an alpha sample) into 8-bit pixels, and encodes them back as
 * Deflate-compressed strips.
 *
 * The encoder writes only the tags it needs to describe the pixels plus the
 * resolution, so EXIF, GPS, XMP, IPTC, Photoshop resources, sub-IFDs and
 * every other private tag are gone from the output. Reduced-resolution
 * images (thumbnails, NewSubfileType bit 0) are dropped, not carried.
 *
 * Anything outside that subset (tiles, CCITT or JPEG compression, 16-bit or
 * planar samples, CMYK, BigTIFF) is refused rather than guessed at.
 *
 * A page is `{width, height, channels, pixels, resolution}`: `channels` is 1
 * (grey, 0 = black), 2 (grey + alpha), 3 (RGB) or 4 (RGB + alpha), and
 * `pixels` holds 8-bit samples, interleaved, row by row.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
class TiffCodec {

	/**
	 * The largest page decoded, in pixels, so a crafted header cannot exhaust memory.
	 */
	public const MAX_PIXELS = 100000000;

	/**
	 * The most pages read from one file.
	 */
	private const MAX_PAGES = 1000;

	/**
	 * Tag numbers.
	 */
	private const TAG_NEW_SUBFILE_TYPE = 254;
	private const TAG_SUBFILE_TYPE = 255;
	public const TAG_WIDTH = 256;
	public const TAG_HEIGHT = 257;
	public const TAG_BITS = 258;
	public const TAG_COMPRESSION = 259;
	public const TAG_PHOTOMETRIC = 262;
	private const TAG_FILL_ORDER = 266;
	private const TAG_STRIP_OFFSETS = 273;
	public const TAG_SAMPLES = 277;
	private const TAG_ROWS_PER_STRIP = 278;
	private const TAG_STRIP_BYTES = 279;
	private const TAG_X_RESOLUTION = 282;
	private const TAG_Y_RESOLUTION = 283;
	private const TAG_PLANAR = 284;
	private const TAG_RESOLUTION_UNIT = 296;
	public const TAG_PREDICTOR = 317;
	private const TAG_COLOR_MAP = 320;
	private const TAG_TILE_WIDTH = 322;
	private const TAG_EXTRA_SAMPLES = 338;

	/**
	 * Compression schemes.
	 */
	public const COMPRESSION_NONE = 1;
	private const COMPRESSION_LZW = 5;
	private const COMPRESSION_DEFLATE = 8;
	private const COMPRESSION_PACKBITS = 32773;
	private const COMPRESSION_DEFLATE_OLD = 32946;

	/**
	 * The photometric interpretation written for each channel count (grey or RGB).
	 */
	private const PHOTOMETRIC_BY_CHANNELS = [1 => 1, 2 => 1, 3 => 2, 4 => 2];

	/**
	 * The grey model's kind for each grey photometric interpretation.
	 */
	private const GREY_KINDS = [0 => 'white-is-zero', 1 => 'grey'];

	/**
	 * The grey layouts read as "photometric/samples/bits": 1- or 8-bit, either polarity, one sample.
	 */
	private const GREY_LAYOUTS = ['0/1/1', '0/1/8', '1/1/1', '1/1/8'];

	/**
	 * The grey layouts that also carry an 8-bit sample, read only when it is alpha.
	 */
	private const GREY_ALPHA_LAYOUTS = ['0/2/8', '1/2/8'];

	/**
	 * The compression schemes this codec decodes.
	 */
	private const DECODABLE = [
		self::COMPRESSION_NONE,
		self::COMPRESSION_LZW,
		self::COMPRESSION_DEFLATE,
		self::COMPRESSION_DEFLATE_OLD,
		self::COMPRESSION_PACKBITS,
	];

	/**
	 * Whether the bytes start like a (classic) TIFF.
	 *
	 * @param string $bytes The file.
	 *
	 * @return bool True for a little- or big-endian TIFF header.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public static function looksLikeTiff(string $bytes): bool {
		$head = substr($bytes, 0, 4);
		return $head === "II*\x00" || $head === "MM\x00*";
	}//end looksLikeTiff()

	/**
	 * Decode every full-resolution page.
	 *
	 * @param string $bytes    The TIFF.
	 * @param string $fileName The file, for messages.
	 *
	 * @return list<array{width: int, height: int, channels: int, pixels: string, resolution: array<int, int|array{0: int, 1: int}>}> The pages.
	 *
	 * @throws ImageRegionNotBurnableException When the file is corrupt or outside the baseline subset.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function decode(string $bytes, string $fileName): array {
		if (self::looksLikeTiff(bytes: $bytes) === false) {
			throw new ImageRegionNotBurnableException(
				fileName: $fileName,
				reason: 'the image is not a TIFF this instance can read (BigTIFF and corrupt headers are refused).'
			);
		}

		$file  = new TiffReader(bytes: $bytes, fileName: $fileName);
		$pages = [];
		foreach ($this->directories(file: $file) as $tags) {
			if (self::isReducedImage(tags: $tags) === false) {
				$pages[] = $this->decodePage(file: $file, page: new TiffPageLayout(tags: $tags));
			}
		}

		if ($pages === []) {
			throw $file->refusal(reason: 'the TIFF holds no full-resolution page.');
		}

		return $pages;
	}//end decode()

	/**
	 * Walk the directory chain, yielding each directory's tags in file order.
	 *
	 * @param TiffReader $file The TIFF.
	 *
	 * @return Generator<int, array<int, list<int|array{0: int, 1: int}>>> The tags of each directory.
	 *
	 * @throws ImageRegionNotBurnableException When the chain loops, is too long or a directory is corrupt.
	 */
	private function directories(TiffReader $file): Generator {
		$offset = $file->unsigned(position: 4, size: 4);
		$seen = [];
		while ($offset !== 0) {
			if (isset($seen[$offset]) === true || count($seen) >= self::MAX_PAGES) {
				throw $file->refusal(reason: 'the TIFF directory chain loops or is too long.');
			}

			$seen[$offset] = true;
			$ifd = $file->directory(offset: $offset);
			yield $ifd['tags'];
			$offset = $ifd['next'];
		}
	}//end directories()

	/**
	 * Whether a directory holds a reduced-resolution image (a thumbnail or preview), not a page.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The directory.
	 *
	 * @return bool
	 */
	private static function isReducedImage(array $tags): bool {
		return ((int)($tags[self::TAG_NEW_SUBFILE_TYPE][0] ?? 0) & 1) === 1
			|| (int)($tags[self::TAG_SUBFILE_TYPE][0] ?? 1) === 2;
	}//end isReducedImage()

	/**
	 * Encode the pages as a little-endian TIFF with Deflate strips.
	 *
	 * @param list<array{width: int, height: int, channels: int, pixels: string, resolution?: array<int, int|array{0: int, 1: int}>}> $pages The pages.
	 *
	 * @return string The TIFF.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function encode(array $pages): string {
		$out = "II*\x00" . pack('V', 0);
		$pointer = 4;
		foreach ($pages as $page) {
			$strip = (string)gzcompress($page['pixels'], 6);
			$stripOffset = strlen($out);
			$out .= $strip;
			if ((strlen($out) % 2) === 1) {
				$out .= "\x00";
			}

			$entries = self::pageEntries(page: $page, strip: ['offset' => $stripOffset, 'bytes' => strlen($strip)]);
			ksort($entries);
			$directoryOffset = strlen($out);
			$out = substr_replace($out, pack('V', $directoryOffset), $pointer, 4);
			$out .= $this->directory(entries: $entries, position: $directoryOffset);
			$pointer = ($directoryOffset + 2 + (12 * count($entries)));
		}//end foreach

		return $out;
	}//end encode()

	/**
	 * The directory entries of one encoded page: its layout, its one Deflate strip, its resolution and alpha.
	 *
	 * @param array{width: int, height: int, channels: int, pixels: string, resolution?: array<int, int|array{0: int, 1: int}>} $page  The page.
	 * @param array{offset: int, bytes: int}                                                                                     $strip Its strip.
	 *
	 * @return array<int, array{0: int, 1: list<int|array{0: int, 1: int}>}> Type and values per tag.
	 */
	private static function pageEntries(array $page, array $strip): array {
		$channels = $page['channels'];
		$entries = [
			self::TAG_WIDTH => [4, [$page['width']]],
			self::TAG_HEIGHT => [4, [$page['height']]],
			self::TAG_BITS => [3, array_fill(0, $channels, 8)],
			self::TAG_COMPRESSION => [3, [self::COMPRESSION_DEFLATE]],
			self::TAG_PHOTOMETRIC => [3, [self::PHOTOMETRIC_BY_CHANNELS[$channels]]],
			self::TAG_STRIP_OFFSETS => [4, [$strip['offset']]],
			self::TAG_SAMPLES => [3, [$channels]],
			self::TAG_ROWS_PER_STRIP => [4, [$page['height']]],
			self::TAG_STRIP_BYTES => [4, [$strip['bytes']]],
			self::TAG_PLANAR => [3, [1]],
		];
		$entries = array_replace($entries, self::resolutionEntries(resolution: ($page['resolution'] ?? [])));
		if (in_array($channels, [2, 4], true) === true) {
			$entries[self::TAG_EXTRA_SAMPLES] = [3, [2]];
		}

		return $entries;
	}//end pageEntries()

	/**
	 * The resolution entries of a page: the unit as a SHORT, X and Y as RATIONALs.
	 *
	 * @param array<int, int|array{0: int, 1: int}> $resolution The page's resolution tags.
	 *
	 * @return array<int, array{0: int, 1: list<int|array{0: int, 1: int}>}> Type and values per tag.
	 */
	private static function resolutionEntries(array $resolution): array {
		$entries = [];
		foreach ($resolution as $tag => $value) {
			if ($tag === self::TAG_RESOLUTION_UNIT) {
				$entries[$tag] = [3, [(int)$value]];
			} else if (is_array($value) === true) {
				$entries[$tag] = [5, [$value]];
			}
		}

		return $entries;
	}//end resolutionEntries()

	/**
	 * Serialise one directory, its out-of-line values after the next-IFD pointer.
	 *
	 * @param array<int, array{0: int, 1: list<int|array{0: int, 1: int}>}> $entries  The tags, sorted.
	 * @param int                                                          $position Where the directory starts.
	 *
	 * @return string The directory, ending with a zero next-IFD pointer, then its values.
	 */
	private function directory(array $entries, int $position): string {
		$head = pack('v', count($entries));
		$extra = '';
		$extraAt = ($position + 2 + (12 * count($entries)) + 4);
		foreach ($entries as $tag => [$type, $values]) {
			$data = '';
			foreach ($values as $value) {
				$data .= match ($type) {
					3 => pack('v', (int)$value),
					4 => pack('V', (int)$value),
					default => pack('VV', $value[0], $value[1]),
				};
			}

			$head .= pack('vvV', $tag, $type, count($values));
			if (strlen($data) <= 4) {
				$head .= str_pad($data, 4, "\x00");
				continue;
			}

			$head .= pack('V', ($extraAt + strlen($extra)));
			$extra .= $data;
		}

		return $head . pack('V', 0) . $extra;
	}//end directory()

	/**
	 * Decode one page into 8-bit interleaved samples.
	 *
	 * @param TiffReader     $file The TIFF.
	 * @param TiffPageLayout $page The page's directory, read.
	 *
	 * @return array{width: int, height: int, channels: int, pixels: string, resolution: array<int, int|array{0: int, 1: int}>} The page.
	 */
	private function decodePage(TiffReader $file, TiffPageLayout $page): array {
		self::refuseLayout(page: $page, file: $file);

		$colour = $this->colourModel(page: $page);
		if ($colour === null) {
			throw $file->refusal(reason: sprintf('TIFF photometric %d with %d samples of %d bits cannot be burned on this instance.', $page->photometric, $page->samples, $page->bits));
		}

		self::refuseEncoding(page: $page, file: $file);

		$raw = $this->stripRows(file: $file, page: $page);

		return [
			'width' => $page->width,
			'height' => $page->height,
			'channels' => $colour['channels'],
			'pixels' => $this->normalise(raw: $raw, page: $page, colour: $colour),
			'resolution' => self::resolutionOf(tags: $page->tags),
		];
	}//end decodePage()

	/**
	 * Refuse a page whose size, tiling, plane layout, fill order or sample depths cannot be burned.
	 *
	 * @param TiffPageLayout $page The page.
	 * @param TiffReader     $file The file, for the refusal.
	 *
	 * @return void
	 *
	 * @throws ImageRegionNotBurnableException When the layout is refused.
	 */
	private static function refuseLayout(TiffPageLayout $page, TiffReader $file): void {
		if (self::isBurnableSize(width: $page->width, height: $page->height) === false) {
			throw $file->refusal(reason: sprintf('the TIFF page is %dx%d pixels, outside what can be burned.', $page->width, $page->height));
		}

		if (isset($page->tags[self::TAG_TILE_WIDTH]) === true) {
			throw $file->refusal(reason: 'tiled TIFF images cannot be burned on this instance.');
		}

		if (self::isChunkyMsbFirst(tags: $page->tags) === false) {
			throw $file->refusal(reason: 'planar or bit-reversed TIFF images cannot be burned on this instance.');
		}

		if (self::hasMixedBits(tags: $page->tags, bits: $page->bits) === true) {
			throw $file->refusal(reason: 'TIFF samples of mixed bit depth cannot be burned on this instance.');
		}
	}//end refuseLayout()

	/**
	 * Whether a page of this size can be burned: at least one pixel, at most MAX_PIXELS.
	 *
	 * @param int $width  Page width.
	 * @param int $height Page height.
	 *
	 * @return bool
	 */
	private static function isBurnableSize(int $width, int $height): bool {
		return $width >= 1 && $height >= 1 && ($width * $height) <= self::MAX_PIXELS;
	}//end isBurnableSize()

	/**
	 * Whether the samples are stored chunky (interleaved) with the most significant bit first.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The directory.
	 *
	 * @return bool
	 */
	private static function isChunkyMsbFirst(array $tags): bool {
		return (int)($tags[self::TAG_PLANAR][0] ?? 1) === 1 && (int)($tags[self::TAG_FILL_ORDER][0] ?? 1) === 1;
	}//end isChunkyMsbFirst()

	/**
	 * Whether any sample's bit depth differs from the page's.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The directory.
	 * @param int                                         $bits Bits per sample.
	 *
	 * @return bool
	 */
	private static function hasMixedBits(array $tags, int $bits): bool {
		foreach (($tags[self::TAG_BITS] ?? [1]) as $sampleBits) {
			if ($sampleBits !== $bits) {
				return true;
			}
		}

		return false;
	}//end hasMixedBits()

	/**
	 * Refuse a compression this codec does not decode, or a predictor other than none or 8-bit horizontal.
	 *
	 * @param TiffPageLayout $page The page.
	 * @param TiffReader     $file The file, for the refusal.
	 *
	 * @return void
	 *
	 * @throws ImageRegionNotBurnableException When the encoding is refused.
	 */
	private static function refuseEncoding(TiffPageLayout $page, TiffReader $file): void {
		if (in_array($page->compression, self::DECODABLE, true) === false) {
			throw $file->refusal(reason: sprintf('TIFF compression %d cannot be burned on this instance.', $page->compression));
		}

		if ($page->predictor !== 1 && ($page->predictor !== 2 || $page->bits !== 8)) {
			throw $file->refusal(reason: sprintf('TIFF predictor %d cannot be burned on this instance.', $page->predictor));
		}
	}//end refuseEncoding()

	/**
	 * The page's strip offsets, byte counts and rows per strip, refused when they do not cover the page.
	 *
	 * @param TiffReader     $file The file, for the refusal.
	 * @param TiffPageLayout $page The page, whose size was accepted.
	 *
	 * @return array{0: list<int>, 1: list<int>, 2: int} The offsets, the byte counts and the rows per strip.
	 *
	 * @throws ImageRegionNotBurnableException When the strips are missing or do not cover the page.
	 */
	private static function stripTable(TiffReader $file, TiffPageLayout $page): array {
		$rowsPerStrip = min($page->height, max(1, (int)($page->tags[self::TAG_ROWS_PER_STRIP][0] ?? $page->height)));
		$offsets = ($page->tags[self::TAG_STRIP_OFFSETS] ?? []);
		$counts = ($page->tags[self::TAG_STRIP_BYTES] ?? []);
		if ($offsets === [] || count($offsets) !== count($counts) || count($offsets) < (int)ceil($page->height / $rowsPerStrip)) {
			throw $file->refusal(reason: 'the TIFF strips are missing or do not cover the page.');
		}

		return [$offsets, $counts, $rowsPerStrip];
	}//end stripTable()

	/**
	 * The page's stored rows, strip by strip, decompressed and with the predictor undone.
	 *
	 * @param TiffReader     $file The file.
	 * @param TiffPageLayout $page The page, whose layout and encoding were accepted.
	 *
	 * @return string The rows.
	 *
	 * @throws ImageRegionNotBurnableException When the strips are missing, run past the file or are corrupt.
	 */
	private function stripRows(TiffReader $file, TiffPageLayout $page): string {
		[$offsets, $counts, $rowsPerStrip] = self::stripTable(file: $file, page: $page);

		$raw = '';
		foreach ($offsets as $index => $stripOffset) {
			$stripRows = min($rowsPerStrip, ($page->height - ($index * $rowsPerStrip)));
			if ($stripRows <= 0) {
				break;
			}

			$data = substr($file->bytes, (int)$stripOffset, (int)$counts[$index]);
			if (strlen($data) !== (int)$counts[$index]) {
				throw $file->refusal(reason: 'a TIFF strip runs past the end of the file.');
			}

			$strip = $this->decodeStrip(data: $data, rows: $stripRows, page: $page);
			if ($strip === null) {
				throw $file->refusal(reason: 'a TIFF strip is corrupt.');
			}

			$raw .= $strip;
		}//end foreach

		return $raw;
	}//end stripRows()

	/**
	 * One strip decompressed, cut to its expected length and with the predictor undone.
	 *
	 * @param string         $data The stored strip.
	 * @param int            $rows The rows the strip holds.
	 * @param TiffPageLayout $page The page, for the row length, samples, compression and predictor.
	 *
	 * @return string|null The strip, or null when it is corrupt or short.
	 */
	private function decodeStrip(string $data, int $rows, TiffPageLayout $page): ?string {
		$expected = ($rows * $page->rowBytes());
		$strip = $this->decompress(data: $data, compression: $page->compression, expected: $expected);
		if ($strip === null || strlen($strip) < $expected) {
			return null;
		}

		$strip = substr($strip, 0, $expected);
		if ($page->predictor === 2) {
			$strip = $this->undoPredictor(data: $strip, page: $page);
		}

		return $strip;
	}//end decodeStrip()

	/**
	 * The page's resolution tags: X and Y as non-zero rationals, and the unit when given.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The directory.
	 *
	 * @return array<int, int|array{0: int, 1: int}>
	 */
	private static function resolutionOf(array $tags): array {
		$resolution = [];
		foreach ([self::TAG_X_RESOLUTION, self::TAG_Y_RESOLUTION] as $tag) {
			$value = ($tags[$tag][0] ?? null);
			if (is_array($value) === true && $value[1] !== 0) {
				$resolution[$tag] = $value;
			}
		}

		if (isset($tags[self::TAG_RESOLUTION_UNIT][0]) === true) {
			$resolution[self::TAG_RESOLUTION_UNIT] = (int)$tags[self::TAG_RESOLUTION_UNIT][0];
		}

		return $resolution;
	}//end resolutionOf()

	/**
	 * How the stored samples map to the decoded channels, or null when unsupported.
	 *
	 * @param TiffPageLayout $page The page, with its colour map and extra samples.
	 *
	 * @return array{kind: string, samples: int, bits: int, channels: int, palette?: list<int>}|null The model.
	 */
	private function colourModel(TiffPageLayout $page): ?array {
		$alpha = self::hasAlphaSample(tags: $page->tags);
		if (self::isGreyModel(layout: $page->key(), alpha: $alpha) === true) {
			return ['kind' => self::GREY_KINDS[$page->photometric], 'samples' => $page->samples, 'bits' => $page->bits, 'channels' => $page->samples];
		}

		if (self::isRgbModel(page: $page, alpha: $alpha) === true) {
			return ['kind' => 'rgb', 'samples' => $page->samples, 'bits' => 8, 'channels' => $page->samples];
		}

		return self::paletteModel(layout: $page->key(), tags: $page->tags);
	}//end colourModel()

	/**
	 * The palette model: photometric 3 with one 8-bit sample and a full 256-entry colour map, or null.
	 *
	 * @param string                                      $layout The photometric, samples and bits as "p/s/b".
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags   The directory, for the colour map.
	 *
	 * @return array{kind: string, samples: int, bits: int, channels: int, palette: list<int>}|null The model.
	 */
	private static function paletteModel(string $layout, array $tags): ?array {
		$map = ($tags[self::TAG_COLOR_MAP] ?? []);
		if ($layout !== '3/1/8' || count($map) !== 768) {
			return null;
		}

		return ['kind' => 'palette', 'samples' => 1, 'bits' => 8, 'channels' => 3, 'palette' => array_map('intval', $map)];
	}//end paletteModel()

	/**
	 * Whether the directory declares its extra sample as alpha (associated or unassociated).
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The directory.
	 *
	 * @return bool
	 */
	private static function hasAlphaSample(array $tags): bool {
		return isset($tags[self::TAG_EXTRA_SAMPLES]) === true && in_array((int)$tags[self::TAG_EXTRA_SAMPLES][0], [1, 2], true);
	}//end hasAlphaSample()

	/**
	 * Whether the samples are 1- or 8-bit grey (either polarity), optionally with an 8-bit alpha sample.
	 *
	 * @param string $layout The photometric, samples and bits as "p/s/b".
	 * @param bool   $alpha  Whether an extra sample is alpha.
	 *
	 * @return bool Grey.
	 */
	private static function isGreyModel(string $layout, bool $alpha): bool {
		if (in_array($layout, self::GREY_LAYOUTS, true) === true) {
			return true;
		}

		return $alpha === true && in_array($layout, self::GREY_ALPHA_LAYOUTS, true);
	}//end isGreyModel()

	/**
	 * Whether the samples are 8-bit RGB, optionally with an alpha sample.
	 *
	 * @param TiffPageLayout $page  The page.
	 * @param bool           $alpha Whether an extra sample is alpha.
	 *
	 * @return bool RGB.
	 */
	private static function isRgbModel(TiffPageLayout $page, bool $alpha): bool {
		if ($page->photometric !== 2 || $page->bits !== 8) {
			return false;
		}

		return $page->samples === 3 || ($page->samples === 4 && $alpha === true);
	}//end isRgbModel()

	/**
	 * Convert stored samples to 8-bit grey (0 = black) or RGB, alpha kept.
	 *
	 * @param string                                                                          $raw    The decompressed rows.
	 * @param TiffPageLayout                                                                  $page   The page, for its size and row length.
	 * @param array{kind: string, samples: int, bits: int, channels: int, palette?: list<int>} $colour The model.
	 *
	 * @return string The samples.
	 */
	private function normalise(string $raw, TiffPageLayout $page, array $colour): string {
		if ($colour['bits'] === 1) {
			return self::bilevel(raw: $raw, page: $page, whiteIsZero: $colour['kind'] === 'white-is-zero');
		}

		if ($colour['kind'] === 'white-is-zero') {
			return self::inverted(raw: $raw, withAlpha: $colour['samples'] === 2);
		}

		if ($colour['kind'] === 'palette') {
			return self::paletted(raw: $raw, palette: ($colour['palette'] ?? []));
		}

		return $raw;
	}//end normalise()

	/**
	 * One-bit rows as 8-bit grey, one byte per pixel.
	 *
	 * @param string         $raw         The decompressed rows.
	 * @param TiffPageLayout $page        The page, for its size and row length.
	 * @param bool           $whiteIsZero Whether a 0 bit is white.
	 *
	 * @return string The samples.
	 */
	private static function bilevel(string $raw, TiffPageLayout $page, bool $whiteIsZero): string {
		$out = '';
		$white = 1;
		if ($whiteIsZero === true) {
			$white = 0;
		}

		$rowBytes = $page->rowBytes();
		$shades = [0 => "\x00", 1 => "\x00"];
		$shades[$white] = "\xFF";
		for ($y = 0; $y < $page->height; $y++) {
			for ($x = 0; $x < $page->width; $x++) {
				$bit = ((ord($raw[($y * $rowBytes) + intdiv($x, 8)]) >> (7 - ($x % 8))) & 1);
				$out .= $shades[$bit];
			}
		}

		return $out;
	}//end bilevel()

	/**
	 * White-is-zero grey samples inverted to black-is-zero; an alpha sample kept as stored.
	 *
	 * @param string $raw       The decompressed rows.
	 * @param bool   $withAlpha Whether every second sample is alpha.
	 *
	 * @return string The pixels.
	 */
	private static function inverted(string $raw, bool $withAlpha): string {
		$out = '';
		$length = strlen($raw);
		for ($index = 0; $index < $length; $index++) {
			if ($withAlpha === true && ($index % 2) === 1) {
				$out .= $raw[$index];
				continue;
			}

			$out .= chr(255 - ord($raw[$index]));
		}

		return $out;
	}//end inverted()

	/**
	 * Palette indexes as RGB, from the 16-bit colour map.
	 *
	 * @param string    $raw     The decompressed rows.
	 * @param list<int> $palette The colour map: 256 reds, 256 greens, 256 blues.
	 *
	 * @return string The pixels.
	 */
	private static function paletted(string $raw, array $palette): string {
		$lookup = [];
		for ($index = 0; $index < 256; $index++) {
			$lookup[$index] = chr($palette[$index] >> 8) . chr($palette[(256 + $index)] >> 8) . chr($palette[(512 + $index)] >> 8);
		}

		return strtr($raw, array_combine(array_map('chr', range(0, 255)), $lookup));
	}//end paletted()

	/**
	 * Undo horizontal differencing on 8-bit rows.
	 *
	 * @param string         $data The rows.
	 * @param TiffPageLayout $page The page, for the row length and samples per pixel.
	 *
	 * @return string The rows.
	 */
	private function undoPredictor(string $data, TiffPageLayout $page): string {
		$rowBytes = $page->rowBytes();
		$samples = $page->samples;
		$length = strlen($data);
		for ($row = 0; $row < $length; $row += $rowBytes) {
			for ($index = $samples; $index < $rowBytes; $index++) {
				$data[($row + $index)] = chr((ord($data[($row + $index)]) + ord($data[($row + $index - $samples)])) & 0xFF);
			}
		}

		return $data;
	}//end undoPredictor()

	/**
	 * Decompress one strip.
	 *
	 * @param string $data        The stored strip.
	 * @param int    $compression The scheme.
	 * @param int    $expected    Bytes the strip decodes to.
	 *
	 * @return string|null The decoded bytes, or null when corrupt.
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 */
	private function decompress(string $data, int $compression, int $expected): ?string {
		return match ($compression) {
			self::COMPRESSION_NONE => $data,
			self::COMPRESSION_PACKBITS => $this->unpackBits(data: $data, expected: $expected),
			self::COMPRESSION_LZW => (new TiffLzwDecoder())->decode(data: $data, expected: $expected),
			default => self::inflate(data: $data),
		};
	}//end decompress()

	/**
	 * Inflate a Deflate strip, with or without its zlib header.
	 *
	 * @param string $data The stored strip.
	 *
	 * @return string|null The decoded bytes, or null when corrupt.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 */
	private static function inflate(string $data): ?string {
		$out = @gzuncompress($data);
		if ($out === false) {
			$out = @gzinflate($data);
		}

		if ($out === false) {
			return null;
		}

		return $out;
	}//end inflate()

	/**
	 * Decode PackBits.
	 *
	 * @param string $data     The stored strip.
	 * @param int    $expected Bytes the strip decodes to.
	 *
	 * @return string|null The decoded bytes, or null when corrupt.
	 */
	private function unpackBits(string $data, int $expected): ?string {
		$out = '';
		$length = strlen($data);
		$index = 0;
		while ($index < $length && strlen($out) < $expected) {
			$run = self::packBitsRun(data: $data, index: $index);
			if ($run === null) {
				return null;
			}

			[$bytes, $index] = $run;
			$out .= $bytes;
		}

		return $out;
	}//end unpackBits()

	/**
	 * One PackBits run starting at `index`: a literal run for a header below 128, else a repeated byte or the no-op.
	 *
	 * @param string $data  The stored strip.
	 * @param int    $index Where the run's header byte is.
	 *
	 * @return array{0: string, 1: int}|null The run's bytes and the index after it, or null when it runs past the strip.
	 */
	private static function packBitsRun(string $data, int $index): ?array {
		if (ord($data[$index]) < 128) {
			return self::literalRun(data: $data, index: $index);
		}

		return self::repeatRun(data: $data, index: $index);
	}//end packBitsRun()

	/**
	 * A PackBits literal run: the header plus one bytes, copied.
	 *
	 * @param string $data  The stored strip.
	 * @param int    $index Where the run's header byte is.
	 *
	 * @return array{0: string, 1: int}|null The run's bytes and the index after it, or null when it runs past the strip.
	 */
	private static function literalRun(string $data, int $index): ?array {
		$count = (ord($data[$index]) + 1);
		$start = ($index + 1);
		if (($start + $count) > strlen($data)) {
			return null;
		}

		return [substr($data, $start, $count), ($start + $count)];
	}//end literalRun()

	/**
	 * A PackBits repeat run (257 minus the header copies of the next byte), or nothing for the no-op header 128.
	 *
	 * @param string $data  The stored strip.
	 * @param int    $index Where the run's header byte is.
	 *
	 * @return array{0: string, 1: int}|null The run's bytes and the index after it, or null when it runs past the strip.
	 */
	private static function repeatRun(string $data, int $index): ?array {
		$header = ord($data[$index]);
		$start = ($index + 1);
		if ($header === 128) {
			return ['', $start];
		}

		if ($start >= strlen($data)) {
			return null;
		}

		return [str_repeat($data[$start], (257 - $header)), ($start + 1)];
	}//end repeatRun()

}//end class
