<?php

/**
 * Decodes one TIFF LZW strip.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * TIFF LZW (MSB-first codes, early change): the string table, the code width and the output of one strip.
 *
 * One instance decodes one strip; `decode` starts from a fresh table each call.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class TiffLzwDecoder {

	/**
	 * The code that clears the table.
	 */
	private const CLEAR = 256;

	/**
	 * The code that ends the strip.
	 */
	private const END = 257;

	/**
	 * A code was applied and decoding goes on.
	 */
	private const GO = 0;

	/**
	 * The end code was read: the output so far is the strip.
	 */
	private const DONE = 1;

	/**
	 * A code is neither in the table nor the next one: the strip is corrupt.
	 */
	private const CORRUPT = 2;

	/**
	 * The string table.
	 *
	 * @var array<int, string>
	 */
	private array $table = [];

	/**
	 * The previous code's string, null right after a clear.
	 *
	 * @var string|null
	 */
	private ?string $previous = null;

	/**
	 * The current code width in bits.
	 *
	 * @var integer
	 */
	private int $width = 9;

	/**
	 * The last bytes read, most recent in the low bits (24 bits kept).
	 *
	 * @var integer
	 */
	private int $buffer = 0;

	/**
	 * How many bits of the buffer are not yet consumed by a code.
	 *
	 * @var integer
	 */
	private int $held = 0;

	/**
	 * The decoded bytes so far.
	 *
	 * @var string
	 */
	private string $out = '';

	/**
	 * Decode one strip.
	 *
	 * @param string $data     The stored strip.
	 * @param int    $expected Bytes the strip decodes to.
	 *
	 * @return string|null The decoded bytes, or null when corrupt.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function decode(string $data, int $expected): ?string {
		$this->clear();
		$this->out = '';
		$this->buffer = 0;
		$this->held = 0;
		$length = strlen($data);
		for ($index = 0; $index < $length && strlen($this->out) < $expected; $index++) {
			$status = $this->feed(byte: ord($data[$index]));
			if ($status !== self::GO) {
				return $this->finish(status: $status);
			}
		}

		return $this->out;
	}//end decode()

	/**
	 * Take in one byte and apply every whole code it completes.
	 *
	 * @param int $byte The byte.
	 *
	 * @return int GO, or DONE or CORRUPT as soon as a code says so.
	 */
	private function feed(int $byte): int {
		$this->buffer = ((($this->buffer << 8) | $byte) & 0xFFFFFF);
		$this->held += 8;
		while ($this->held >= $this->width) {
			$this->held -= $this->width;
			$status = $this->apply(code: (($this->buffer >> $this->held) & ((1 << $this->width) - 1)));
			if ($status !== self::GO) {
				return $status;
			}
		}

		return self::GO;
	}//end feed()

	/**
	 * Apply one code: clear, end, or append its string and grow the table.
	 *
	 * @param int $code The code.
	 *
	 * @return int GO, DONE or CORRUPT.
	 */
	private function apply(int $code): int {
		if ($code === self::END) {
			return self::DONE;
		}

		if ($code === self::CLEAR) {
			$this->clear();
			return self::GO;
		}

		return $this->emit(code: $code);
	}//end apply()

	/**
	 * Append the string of a data code to the output and grow the table.
	 *
	 * @param int $code The code.
	 *
	 * @return int GO, or CORRUPT when the code is neither in the table nor the next one.
	 */
	private function emit(int $code): int {
		$entry = $this->entryFor(code: $code);
		if ($entry === null) {
			return self::CORRUPT;
		}

		$this->out .= $entry;
		$this->grow(entry: $entry);
		return self::GO;
	}//end emit()

	/**
	 * The string of a code: from the table, or the previous string plus its own first byte for the next code.
	 *
	 * @param int $code The code.
	 *
	 * @return string|null Null when the code is neither.
	 */
	private function entryFor(int $code): ?string {
		if (isset($this->table[$code]) === true) {
			return $this->table[$code];
		}

		if ($this->previous !== null && $code === count($this->table)) {
			return $this->previous . $this->previous[0];
		}

		return null;
	}//end entryFor()

	/**
	 * Add the previous string plus this entry's first byte, and widen the codes as the table fills.
	 *
	 * @param string $entry The string just decoded.
	 *
	 * @return void
	 */
	private function grow(string $entry): void {
		if ($this->previous !== null && count($this->table) < 4096) {
			$this->table[] = $this->previous . $entry[0];
		}

		$this->previous = $entry;
		$this->width = self::widthFor(next: (count($this->table) + 1), current: $this->width);
	}//end grow()

	/**
	 * The code width once the table's next code is `next` (early change).
	 *
	 * @param int $next    The table size plus one.
	 * @param int $current The width so far.
	 *
	 * @return int
	 */
	private static function widthFor(int $next, int $current): int {
		foreach ([2048 => 12, 1024 => 11, 512 => 10] as $threshold => $width) {
			if ($next >= $threshold) {
				return $width;
			}
		}

		return $current;
	}//end widthFor()

	/**
	 * Reset the table to the 256 single bytes plus the clear and end codes, and the width to 9 bits.
	 *
	 * @return void
	 */
	private function clear(): void {
		$this->table = array_map('chr', range(0, 255));
		$this->table[256] = '';
		$this->table[257] = '';
		$this->width = 9;
		$this->previous = null;
	}//end clear()

	/**
	 * The result once decoding stops early: the output at the end code, null when corrupt.
	 *
	 * @param int $status DONE or CORRUPT.
	 *
	 * @return string|null
	 */
	private function finish(int $status): ?string {
		if ($status === self::DONE) {
			return $this->out;
		}

		return null;
	}//end finish()
}//end class
