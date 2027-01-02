<?php

/**
 * WoffUnwrapper: the sfnt font a WOFF 1.0 file carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Split from OdtFont, which keeps the checks on the font itself. Each WOFF
 * table is either stored or zlib-compressed; the result and every table are
 * bounded by {@see OdtFont::MAX_BYTES}.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export\Odt
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export\Odt;

/**
 * Unwraps a WOFF 1.0 file to the TrueType or OpenType font it carries.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */
final class WoffUnwrapper {

	/**
	 * The sfnt font a WOFF 1.0 file carries, or null when the file is malformed.
	 *
	 * Rebuilds the offset table and table directory, and copies each table,
	 * inflating the compressed ones, padded to four bytes.
	 *
	 * @param string $bytes The WOFF bytes.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function sfnt(string $bytes): ?string {
		$header = self::woffHeader(bytes: $bytes);
		if ($header === null) {
			return null;
		}

		$entries = self::woffEntries(bytes: $bytes, count: $header['numTables']);
		if ($entries === null) {
			return null;
		}

		return self::assembleSfnt(flavor: $header['flavor'], entries: $entries);
	}//end sfnt()

	/**
	 * A WOFF file's header, or null when it is too short or does not describe the file.
	 *
	 * @param string $bytes The WOFF bytes.
	 *
	 * @return array<string, int>|null The header: flavor, length, numTables, reserved and totalSfntSize.
	 */
	private static function woffHeader(string $bytes): ?array {
		if (strlen($bytes) < 44) {
			return null;
		}

		$header = unpack('Nflavor/Nlength/nnumTables/nreserved/NtotalSfntSize', $bytes, 4);
		if ($header === false || self::woffHeaderFits(header: $header, size: strlen($bytes)) === false) {
			return null;
		}

		return $header;
	}//end woffHeader()

	/**
	 * Whether a WOFF header matches its file: its length, at least one table, a font within bounds, room for the directory.
	 *
	 * @param array<string, int> $header The unpacked header.
	 * @param int                $size   The file's size in bytes.
	 *
	 * @return bool
	 */
	private static function woffHeaderFits(array $header, int $size): bool {
		$count = $header['numTables'];

		return ($header['length'] === $size && $count >= 1 && $header['totalSfntSize'] <= OdtFont::MAX_BYTES
			&& $size >= (44 + (20 * $count)));
	}//end woffHeaderFits()

	/**
	 * The sfnt font built from its flavour and tables: offset table, table directory and padded tables.
	 *
	 * @param int                                                       $flavor  The sfnt flavour.
	 * @param array<int, array{tag: string, checksum: int, data: string}> $entries The tables.
	 *
	 * @return string|null The font, or null when it is larger than MAX_BYTES.
	 */
	private static function assembleSfnt(int $flavor, array $entries): ?string {
		$count = count($entries);
		[$power, $selector] = self::searchRange(count: $count);
		[$tables, $body]    = self::tablesAndBody(entries: $entries, offset: (12 + (16 * $count)));
		$header = pack('Nnnnn', $flavor, $count, ($power * 16), $selector, (($count * 16) - ($power * 16)));
		$font   = $header . $tables . $body;
		if (strlen($font) > OdtFont::MAX_BYTES) {
			return null;
		}

		return $font;
	}//end assembleSfnt()

	/**
	 * The table directory entries and the padded table data, the first table starting at $offset.
	 *
	 * @param array<int, array{tag: string, checksum: int, data: string}> $entries The tables.
	 * @param int                                                       $offset  The byte offset of the first table.
	 *
	 * @return array{0: string, 1: string} The directory entries and the body.
	 *
	 * @spec exclude Extracted from assembleSfnt() to keep the unit small; no behaviour of its own.
	 */
	private static function tablesAndBody(array $entries, int $offset): array {
		$directory = '';
		$body      = '';
		foreach ($entries as $entry) {
			$length     = strlen($entry['data']);
			$directory .= $entry['tag'] . pack('NNN', $entry['checksum'], $offset, $length);
			$padded     = $entry['data'] . str_repeat("\x00", ((4 - ($length % 4)) % 4));
			$body      .= $padded;
			$offset    += strlen($padded);
		}

		return [$directory, $body];
	}//end tablesAndBody()

	/**
	 * The tables of a WOFF file, each with its tag, checksum and inflated data, or null when one is malformed.
	 *
	 * @param string $bytes The WOFF bytes.
	 * @param int    $count The number of tables.
	 *
	 * @return array<int, array{tag: string, checksum: int, data: string}>|null
	 */
	private static function woffEntries(string $bytes, int $count): ?array {
		$entries = [];
		for ($index = 0; $index < $count; $index++) {
			$entry = unpack('a4tag/Noffset/NcompLength/NorigLength/NorigChecksum', $bytes, (44 + (20 * $index)));
			$data = self::woffTable(bytes: $bytes, entry: $entry);
			if ($data === null) {
				return null;
			}

			$entries[] = ['tag' => $entry['tag'], 'checksum' => $entry['origChecksum'], 'data' => $data];
		}

		return $entries;
	}//end woffEntries()

	/**
	 * The sfnt offset table's search values: the largest power of two not above the table count, and its log2.
	 *
	 * @param int $count The number of tables.
	 *
	 * @return array{0: int, 1: int}
	 */
	private static function searchRange(int $count): array {
		$power = 1;
		$selector = 0;
		while (($power * 2) <= $count) {
			$power *= 2;
			$selector++;
		}

		return [$power, $selector];
	}//end searchRange()

	/**
	 * One WOFF table's original bytes, or null when it is out of bounds or does not inflate to its stated length.
	 *
	 * @param string              $bytes The WOFF bytes.
	 * @param array<string, mixed> $entry The table directory entry.
	 *
	 * @return string|null
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 */
	private static function woffTable(string $bytes, array $entry): ?string {
		if (self::woffTableInBounds(bytes: $bytes, entry: $entry) === false) {
			return null;
		}

		$data = self::inflateWoffTable(data: substr($bytes, $entry['offset'], $entry['compLength']), entry: $entry);
		if ($data === null || strlen($data) !== $entry['origLength']) {
			return null;
		}

		return $data;
	}//end woffTable()

	/**
	 * Whether a WOFF table lies inside the file and does not shrink or grow past MAX_BYTES when inflated.
	 *
	 * @param string               $bytes The WOFF bytes.
	 * @param array<string, mixed> $entry The table directory entry.
	 *
	 * @return bool
	 */
	private static function woffTableInBounds(string $bytes, array $entry): bool {
		return ($entry['compLength'] <= $entry['origLength'] && $entry['origLength'] <= OdtFont::MAX_BYTES
			&& ($entry['offset'] + $entry['compLength']) <= strlen($bytes));
	}//end woffTableInBounds()

	/**
	 * A WOFF table's data, inflated when it is stored compressed.
	 *
	 * @param string               $data  The stored table bytes.
	 * @param array<string, mixed> $entry The table directory entry.
	 *
	 * @return string|null The table bytes, or null when they do not inflate.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 */
	private static function inflateWoffTable(string $data, array $entry): ?string {
		if ($entry['compLength'] >= $entry['origLength']) {
			return $data;
		}

		$inflated = @zlib_decode($data, $entry['origLength']);
		if ($inflated === false) {
			return null;
		}

		return $inflated;
	}//end inflateWoffTable()
}//end class
