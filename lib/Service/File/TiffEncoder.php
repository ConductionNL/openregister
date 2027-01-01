<?php

/**
 * Writes pages as a baseline TIFF with Deflate strips.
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

/**
 * The encoding half of TiffCodec: one little-endian TIFF, one Deflate strip per page.
 *
 * Only the tags that describe the pixels and the resolution are written, so no
 * metadata of the source file survives (see TiffCodec). The tag numbers are
 * TiffCodec's.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class TiffEncoder {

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
			TiffCodec::TAG_WIDTH => [4, [$page['width']]],
			TiffCodec::TAG_HEIGHT => [4, [$page['height']]],
			TiffCodec::TAG_BITS => [3, array_fill(0, $channels, 8)],
			TiffCodec::TAG_COMPRESSION => [3, [TiffCodec::COMPRESSION_DEFLATE]],
			TiffCodec::TAG_PHOTOMETRIC => [3, [TiffCodec::PHOTOMETRIC_BY_CHANNELS[$channels]]],
			TiffCodec::TAG_SAMPLES => [3, [$channels]],
			TiffCodec::TAG_PLANAR => [3, [1]],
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
			TiffCodec::TAG_STRIP_OFFSETS => [4, [$strip['offset']]],
			TiffCodec::TAG_ROWS_PER_STRIP => [4, [$page['height']]],
			TiffCodec::TAG_STRIP_BYTES => [4, [$strip['bytes']]],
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
			return [TiffCodec::TAG_EXTRA_SAMPLES => [3, [2]]];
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
			if ($tag === TiffCodec::TAG_RESOLUTION_UNIT) {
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
}//end class
