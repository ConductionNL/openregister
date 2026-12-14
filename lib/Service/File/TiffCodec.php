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
	public const TAG_ROWS_PER_STRIP = 278;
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
	public const COMPRESSION_LZW = 5;
	private const COMPRESSION_DEFLATE = 8;
	public const COMPRESSION_PACKBITS = 32773;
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
	 * Byte sizes of the field types (BYTE, ASCII, SHORT, LONG, RATIONAL, ...).
	 */
	private const TYPE_SIZES = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 6 => 1, 7 => 1, 8 => 2, 9 => 4, 10 => 8, 11 => 4, 12 => 8];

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

		$pages = $this->fullPages(file: new TiffBytes(bytes: $bytes, fileName: $fileName));
		if ($pages === []) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: 'the TIFF holds no full-resolution page.');
		}

		return $pages;
	}//end decode()

	/**
	 * Decode every full-resolution page of the file, skipping reduced images (thumbnails).
	 *
	 * @param TiffBytes $file The file.
	 *
	 * @return list<array{width: int, height: int, channels: int, pixels: string, resolution: array<int, mixed>}>
	 */
	private function fullPages(TiffBytes $file): array {
		$pages = [];
		foreach ($this->directories(file: $file) as $tags) {
			if (self::isReducedImage(tags: $tags) === false) {
				$pages[] = $this->decodePage(file: $file, tags: $tags);
			}
		}

		return $pages;
	}//end fullPages()

	/**
	 * Walk the directory chain, yielding each directory's tags in file order.
	 *
	 * @param TiffBytes $file The TIFF.
	 *
	 * @return Generator<int, array<int, list<int|array{0: int, 1: int}>>> The tags of each directory.
	 *
	 * @throws ImageRegionNotBurnableException When the chain loops, is too long or a directory is corrupt.
	 */
	private function directories(TiffBytes $file): Generator {
		$offset = $file->unsigned(position: 4, size: 4);
		$seen = [];
		while ($offset !== 0) {
			if (isset($seen[$offset]) === true || count($seen) >= self::MAX_PAGES) {
				throw $file->refusal(reason: 'the TIFF directory chain loops or is too long.');
			}

			$seen[$offset] = true;
			$ifd = $this->readDirectory(file: $file, offset: $offset);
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
			$out = self::wordAligned(bytes: $out . $strip);
			$entries = self::pageEntries(page: $page, strip: ['offset' => $stripOffset, 'bytes' => strlen($strip)]);
			$directoryOffset = strlen($out);
			$out = substr_replace($out, pack('V', $directoryOffset), $pointer, 4);
			$out .= $this->directory(entries: $entries, position: $directoryOffset);
			$pointer = ($directoryOffset + 2 + (12 * count($entries)));
		}//end foreach

		return $out;
	}//end encode()

	/**
	 * The bytes padded to an even length: a TIFF directory starts on a word boundary.
	 *
	 * @param string $bytes The file so far.
	 *
	 * @return string The bytes, with one NUL added when their length is odd.
	 */
	private static function wordAligned(string $bytes): string {
		if ((strlen($bytes) % 2) === 1) {
			return $bytes . "\x00";
		}

		return $bytes;
	}//end wordAligned()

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
			self::TAG_SAMPLES => [3, [$channels]],
			self::TAG_PLANAR => [3, [1]],
		];
		$entries = array_replace($entries, self::stripEntries(page: $page, strip: $strip), self::optionalEntries(page: $page));
		// A TIFF directory lists its entries in ascending tag order.
		ksort($entries);

		return $entries;
	}//end pageEntries()

	/**
	 * The strip tags of a page written as one deflated strip.
	 *
	 * @param array{height: int}                $page  The page.
	 * @param array{offset: int, bytes: int}    $strip Where its strip starts and how long it is.
	 *
	 * @return array<int, array{0: int, 1: list<int>}> The entries by tag.
	 */
	private static function stripEntries(array $page, array $strip): array {
		return [
			self::TAG_STRIP_OFFSETS => [4, [$strip['offset']]],
			self::TAG_ROWS_PER_STRIP => [4, [$page['height']]],
			self::TAG_STRIP_BYTES => [4, [$strip['bytes']]],
		];
	}//end stripEntries()

	/**
	 * The tags only some pages carry: their resolution, and extra samples for an alpha channel.
	 *
	 * @param array{channels: int, resolution?: array<int, mixed>} $page The page.
	 *
	 * @return array<int, array{0: int, 1: list<mixed>}> The entries by tag.
	 */
	private static function optionalEntries(array $page): array {
		return array_replace(
			self::resolutionEntries(resolution: ($page['resolution'] ?? [])),
			self::extraSamplesEntries(channels: $page['channels'])
		);
	}//end optionalEntries()

	/**
	 * The extra-samples tag for a page with an alpha channel (grey+alpha or RGBA).
	 *
	 * @param int $channels The page's channel count.
	 *
	 * @return array<int, array{0: int, 1: list<int>}> The entry, or none.
	 */
	private static function extraSamplesEntries(int $channels): array {
		if (in_array($channels, [2, 4], true) === true) {
			return [self::TAG_EXTRA_SAMPLES => [3, [2]]];
		}

		return [];
	}//end extraSamplesEntries()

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
			[$field, $spill] = self::valueField(data: self::fieldData(type: $type, values: $values), pointer: ($extraAt + strlen($extra)));
			$head  .= pack('vvV', $tag, $type, count($values)) . $field;
			$extra .= $spill;
		}

		return $head . pack('V', 0) . $extra;
	}//end directory()

	/**
	 * The packed values of one entry: shorts, longs or rationals.
	 *
	 * @param int        $type   The TIFF field type (3 short, 4 long, 5 rational).
	 * @param list<mixed> $values The values.
	 *
	 * @return string The packed bytes.
	 */
	private static function fieldData(int $type, array $values): string {
		$data = '';
		foreach ($values as $value) {
			$data .= match ($type) {
				3 => pack('v', (int)$value),
				4 => pack('V', (int)$value),
				default => pack('VV', $value[0], $value[1]),
			};
		}

		return $data;
	}//end fieldData()

	/**
	 * An entry's 4-byte value field: the data itself when it fits, else a pointer to where it spills.
	 *
	 * @param string $data    The packed values.
	 * @param int    $pointer Where spilled data would start.
	 *
	 * @return array{0: string, 1: string} The value field and the bytes that spill after the directory.
	 */
	private static function valueField(string $data, int $pointer): array {
		if (strlen($data) <= 4) {
			return [str_pad($data, 4, "\x00"), ''];
		}

		return [pack('V', $pointer), $data];
	}//end valueField()

	/**
	 * Read one directory's tags and the offset of the next.
	 *
	 * @param TiffBytes $file   The TIFF.
	 * @param int       $offset The directory offset.
	 *
	 * @return array{tags: array<int, list<int|array{0: int, 1: int}>>, next: int} The tags and the next offset.
	 */
	private function readDirectory(TiffBytes $file, int $offset): array {
		$count = $file->unsigned(position: $offset, size: 2);
		$tags = [];
		for ($index = 0; $index < $count; $index++) {
			$field = $this->readField(file: $file, entry: ($offset + 2 + (12 * $index)));
			if ($field !== null) {
				$tags[$field['tag']] = $this->fieldValues(file: $file, field: $field);
			}
		}

		$next = $file->unsigned(position: ($offset + 2 + (12 * $count)), size: 4);
		return ['tags' => $tags, 'next' => $next];
	}//end readDirectory()

	/**
	 * Read one 12-byte directory entry: its tag, type, value count and where the values are.
	 *
	 * @param TiffBytes $file  The TIFF.
	 * @param int       $entry The entry's offset.
	 *
	 * @return array{tag: int, type: int, number: int, size: int, position: int}|null The field, or null for a type not read.
	 */
	private function readField(TiffBytes $file, int $entry): ?array {
		$tag = $file->unsigned(position: $entry, size: 2);
		$type = $file->unsigned(position: ($entry + 2), size: 2);
		$number = $file->unsigned(position: ($entry + 4), size: 4);
		$size = (self::TYPE_SIZES[$type] ?? 0);
		if ($size === 0 || in_array($type, [3, 4, 5], true) === false) {
			return null;
		}

		$position = ($entry + 8);
		if (($size * $number) > 4) {
			$position = $file->unsigned(position: $position, size: 4);
		}

		return ['tag' => $tag, 'type' => $type, 'number' => $number, 'size' => $size, 'position' => $position];
	}//end readField()

	/**
	 * The values of one field: integers, or [numerator, denominator] pairs for a rational.
	 *
	 * @param TiffBytes                                                          $file  The TIFF.
	 * @param array{tag: int, type: int, number: int, size: int, position: int} $field The field.
	 *
	 * @return list<int|array{0: int, 1: int}> The values.
	 *
	 * @throws ImageRegionNotBurnableException When the values run past the end of the file.
	 */
	private function fieldValues(TiffBytes $file, array $field): array {
		self::refusePastEnd(file: $file, field: $field);

		$values = [];
		for ($n = 0; $n < $field['number']; $n++) {
			if ($field['type'] === 5) {
				$values[] = self::rationalAt(file: $file, at: ($field['position'] + (8 * $n)));
				continue;
			}

			$at = ($field['position'] + ($field['size'] * $n));
			$values[] = $file->unsigned(position: $at, size: $field['size']);
		}

		return $values;
	}//end fieldValues()

	/**
	 * Refuse a field whose values reach past the end of the file.
	 *
	 * @param TiffBytes                                                  $file  The file.
	 * @param array{tag: int, size: int, number: int, position: int} $field The field.
	 *
	 * @return void
	 */
	private static function refusePastEnd(TiffBytes $file, array $field): void {
		if (($field['position'] + ($field['size'] * $field['number'])) > $file->length()) {
			throw $file->refusal(reason: sprintf('TIFF tag %d points past the end of the file.', $field['tag']));
		}
	}//end refusePastEnd()

	/**
	 * One rational (numerator, denominator) at a position.
	 *
	 * @param TiffBytes $file The file.
	 * @param int       $at   The position.
	 *
	 * @return array{0: int, 1: int} The numerator and denominator.
	 */
	private static function rationalAt(TiffBytes $file, int $at): array {
		return [
			$file->unsigned(position: $at, size: 4),
			$file->unsigned(position: ($at + 4), size: 4),
		];
	}//end rationalAt()

	/**
	 * Decode one page into 8-bit interleaved samples.
	 *
	 * @param TiffBytes                                   $file The TIFF.
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags Its directory.
	 *
	 * @return array{width: int, height: int, channels: int, pixels: string, resolution: array<int, int|array{0: int, 1: int}>} The page.
	 *
	 * @throws ImageRegionNotBurnableException When the page cannot be burned or a strip is corrupt.
	 */
	private function decodePage(TiffBytes $file, array $tags): array {
		$shape = $this->checkedShape(file: $file, tags: $tags);

		/*
		 * @var array{kind: string, samples: int, bits: int, channels: int, palette?: list<int>} $colour
		 */
		$colour = $this->colourModel(shape: $shape, tags: $tags);
		$rows = new TiffPageRows(file: $file, shape: $shape);
		$raw = $rows->read(strips: self::strips(tags: $tags, shape: $shape));

		return [
			'width' => $shape->width,
			'height' => $shape->height,
			'channels' => $colour['channels'],
			'pixels' => $rows->normalise(raw: $raw, colour: $colour),
			'resolution' => self::resolutionOf(tags: $tags),
		];
	}//end decodePage()

	/**
	 * The page's shape, refused when this codec cannot decode its layout or colour model.
	 *
	 * @param TiffBytes            $file The file.
	 * @param array<int, list<mixed>> $tags The page's tags.
	 *
	 * @return TiffPageShape The shape.
	 */
	private function checkedShape(TiffBytes $file, array $tags): TiffPageShape {
		$shape = new TiffPageShape(tags: $tags);
		$problem = $this->pageProblem(tags: $tags, shape: $shape);
		if ($problem !== '') {
			throw $file->refusal(reason: $problem);
		}

		return $shape;
	}//end checkedShape()

	/**
	 * Why a page cannot be burned, or '' when it can: its layout, then its colour model, its encoding and its strips.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags  The directory.
	 * @param TiffPageShape                               $shape The page.
	 *
	 * @return string The first reason, or ''.
	 */
	private function pageProblem(array $tags, TiffPageShape $shape): string {
		$problem = self::layoutProblem(tags: $tags, shape: $shape);
		if ($problem === '') {
			$problem = $this->colourProblem(shape: $shape, tags: $tags);
		}

		if ($problem === '') {
			$problem = self::encodingProblem(shape: $shape);
		}

		if ($problem === '' && self::strips(tags: $tags, shape: $shape) === []) {
			$problem = 'the TIFF strips are missing or do not cover the page.';
		}

		return $problem;
	}//end pageProblem()

	/**
	 * Why a page's samples have no colour model this codec converts, or '' when they have one.
	 *
	 * @param TiffPageShape                               $shape The page.
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags  The directory.
	 *
	 * @return string The reason, or ''.
	 */
	private function colourProblem(TiffPageShape $shape, array $tags): string {
		if ($this->colourModel(shape: $shape, tags: $tags) !== null) {
			return '';
		}

		return sprintf(
			'TIFF photometric %d with %d samples of %d bits cannot be burned on this instance.',
			$shape->photometric,
			$shape->samples,
			$shape->bits
		);
	}//end colourProblem()

	/**
	 * Why a page's size, tiling, plane layout, fill order or sample depths cannot be burned, or '' when they can.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags  The directory.
	 * @param TiffPageShape                               $shape The page.
	 *
	 * @return string The reason, or ''.
	 */
	private static function layoutProblem(array $tags, TiffPageShape $shape): string {
		if (self::isBurnableSize(shape: $shape) === false) {
			return sprintf('the TIFF page is %dx%d pixels, outside what can be burned.', $shape->width, $shape->height);
		}

		if (isset($tags[self::TAG_TILE_WIDTH]) === true) {
			return 'tiled TIFF images cannot be burned on this instance.';
		}

		if (self::isChunkyMsbFirst(tags: $tags) === false) {
			return 'planar or bit-reversed TIFF images cannot be burned on this instance.';
		}

		if (self::hasMixedBits(tags: $tags, bits: $shape->bits) === true) {
			return 'TIFF samples of mixed bit depth cannot be burned on this instance.';
		}

		return '';
	}//end layoutProblem()

	/**
	 * Whether a page of this size can be burned: at least one pixel, at most MAX_PIXELS.
	 *
	 * @param TiffPageShape $shape The page.
	 *
	 * @return bool
	 */
	private static function isBurnableSize(TiffPageShape $shape): bool {
		return $shape->width >= 1 && $shape->height >= 1 && ($shape->width * $shape->height) <= self::MAX_PIXELS;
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
	 * Why a page's compression or predictor cannot be decoded, or '' when it can: a compression this
	 * codec decodes, and a predictor of none or 8-bit horizontal.
	 *
	 * @param TiffPageShape $shape The page.
	 *
	 * @return string The reason, or ''.
	 */
	private static function encodingProblem(TiffPageShape $shape): string {
		if (in_array($shape->compression, self::DECODABLE, true) === false) {
			return sprintf('TIFF compression %d cannot be burned on this instance.', $shape->compression);
		}

		if ($shape->predictor !== 1 && ($shape->predictor !== 2 || $shape->bits !== 8)) {
			return sprintf('TIFF predictor %d cannot be burned on this instance.', $shape->predictor);
		}

		return '';
	}//end encodingProblem()

	/**
	 * The page's strips as [offset, byte count] pairs, or none when they are missing, unpaired or too few to cover the page.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags  The directory.
	 * @param TiffPageShape                               $shape The page.
	 *
	 * @return list<array{0: int, 1: int}> The strips.
	 */
	private static function strips(array $tags, TiffPageShape $shape): array {
		$offsets = ($tags[self::TAG_STRIP_OFFSETS] ?? []);
		$counts = ($tags[self::TAG_STRIP_BYTES] ?? []);
		if ($offsets === [] || count($offsets) !== count($counts) || count($offsets) < (int)ceil($shape->height / $shape->rowsPerStrip)) {
			return [];
		}

		return array_map(static fn (mixed $offset, mixed $count): array => [(int)$offset, (int)$count], $offsets, $counts);
	}//end strips()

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
	 * @param TiffPageShape                               $shape The page.
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags  The directory, for the colour map and extra samples.
	 *
	 * @return array{kind: string, samples: int, bits: int, channels: int, palette?: list<int>}|null The model.
	 */
	private function colourModel(TiffPageShape $shape, array $tags): ?array {
		$alpha = self::hasAlphaSample(tags: $tags);
		if (self::isGreyModel(shape: $shape, alpha: $alpha) === true) {
			return ['kind' => self::GREY_KINDS[$shape->photometric], 'samples' => $shape->samples, 'bits' => $shape->bits, 'channels' => $shape->samples];
		}

		if (self::isRgbModel(shape: $shape, alpha: $alpha) === true) {
			return ['kind' => 'rgb', 'samples' => $shape->samples, 'bits' => 8, 'channels' => $shape->samples];
		}

		return self::paletteModel(layout: $shape->layout(), tags: $tags);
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
	 * @param TiffPageShape $shape The page.
	 * @param bool          $alpha Whether an extra sample is alpha.
	 *
	 * @return bool
	 */
	private static function isGreyModel(TiffPageShape $shape, bool $alpha): bool {
		$layout = $shape->layout();
		if (in_array($layout, self::GREY_LAYOUTS, true) === true) {
			return true;
		}

		return $alpha === true && in_array($layout, self::GREY_ALPHA_LAYOUTS, true);
	}//end isGreyModel()

	/**
	 * Whether the samples are 8-bit RGB, optionally with an alpha sample.
	 *
	 * @param TiffPageShape $shape The page.
	 * @param bool          $alpha Whether an extra sample is alpha.
	 *
	 * @return bool
	 */
	private static function isRgbModel(TiffPageShape $shape, bool $alpha): bool {
		if ($shape->photometric !== 2 || $shape->bits !== 8) {
			return false;
		}

		return $shape->samples === 3 || ($shape->samples === 4 && $alpha === true);
	}//end isRgbModel()
}//end class
