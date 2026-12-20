<?php

/**
 * OdtWoffTables — the header and tables of a WOFF 1.0 font file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Read for OdtFont, which rebuilds the sfnt font a WOFF file carries.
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
 * Reads a WOFF 1.0 file's header and its tables, each inflated and checked against its stated length.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */
final class OdtWoffTables {

	/**
	 * A WOFF file's header, or null when it is too short or does not describe the file.
	 *
	 * @param string $bytes The WOFF bytes.
	 *
	 * @return array<string, int>|null The header: flavor, length, numTables, reserved and totalSfntSize.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function header(string $bytes): ?array {
		if (strlen($bytes) < 44) {
			return null;
		}

		$header = unpack('Nflavor/Nlength/nnumTables/nreserved/NtotalSfntSize', $bytes, 4);
		if ($header === false || $this->headerFits(header: $header, size: strlen($bytes)) === false) {
			return null;
		}

		return $header;
	}//end header()

	/**
	 * Whether a WOFF header matches its file: its length, at least one table, a font within bounds, room for the directory.
	 *
	 * @param array<string, int> $header The unpacked header.
	 * @param int                $size   The file's size in bytes.
	 *
	 * @return bool
	 */
	private function headerFits(array $header, int $size): bool {
		$count = $header['numTables'];

		return ($header['length'] === $size && $count >= 1 && $header['totalSfntSize'] <= OdtFont::MAX_BYTES
			&& $size >= (44 + (20 * $count)));
	}//end headerFits()

	/**
	 * The tables of a WOFF file, each with its tag, checksum and inflated data, or null when one is malformed.
	 *
	 * @param string $bytes The WOFF bytes.
	 * @param int    $count The number of tables.
	 *
	 * @return array<int, array{tag: string, checksum: int, data: string}>|null
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function entries(string $bytes, int $count): ?array {
		$entries = [];
		for ($index = 0; $index < $count; $index++) {
			$entry = unpack('a4tag/Noffset/NcompLength/NorigLength/NorigChecksum', $bytes, (44 + (20 * $index)));
			$data = $this->table(bytes: $bytes, entry: $entry);
			if ($data === null) {
				return null;
			}

			$entries[] = ['tag' => $entry['tag'], 'checksum' => $entry['origChecksum'], 'data' => $data];
		}

		return $entries;
	}//end entries()

	/**
	 * One WOFF table's original bytes, or null when it is out of bounds or does not inflate to its stated length.
	 *
	 * @param string              $bytes The WOFF bytes.
	 * @param array<string, mixed> $entry The table directory entry.
	 *
	 * @return string|null
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 */
	private function table(string $bytes, array $entry): ?string {
		if ($this->tableInBounds(bytes: $bytes, entry: $entry) === false) {
			return null;
		}

		$data = $this->inflate(data: substr($bytes, $entry['offset'], $entry['compLength']), entry: $entry);
		if ($data === null || strlen($data) !== $entry['origLength']) {
			return null;
		}

		return $data;
	}//end table()

	/**
	 * Whether a WOFF table lies inside the file and does not shrink or grow past MAX_BYTES when inflated.
	 *
	 * @param string               $bytes The WOFF bytes.
	 * @param array<string, mixed> $entry The table directory entry.
	 *
	 * @return bool
	 */
	private function tableInBounds(string $bytes, array $entry): bool {
		return ($entry['compLength'] <= $entry['origLength'] && $entry['origLength'] <= OdtFont::MAX_BYTES
			&& ($entry['offset'] + $entry['compLength']) <= strlen($bytes));
	}//end tableInBounds()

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
	private function inflate(string $data, array $entry): ?string {
		if ($entry['compLength'] >= $entry['origLength']) {
			return $data;
		}

		$inflated = @zlib_decode($data, $entry['origLength']);
		if ($inflated === false) {
			return null;
		}

		return $inflated;
	}//end inflate()
}//end class
