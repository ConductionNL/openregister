<?php

/**
 * Decodes the stored rows of one TIFF page into 8-bit pixels.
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
 * For one page whose shape {@see TiffCodec} accepted: reads its strips from the file, decompresses each (none, PackBits, LZW or
 * Deflate), undoes the horizontal predictor, and converts the stored samples to 8-bit grey
 * (0 = black) or RGB with any alpha sample kept.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class TiffPageRows {

	/**
	 * Constructor.
	 *
	 * @param TiffBytes     $file  The TIFF the page is in.
	 * @param TiffPageShape $shape The page.
	 */
	public function __construct(
		private readonly TiffBytes $file,
		private readonly TiffPageShape $shape,
	) {
	}//end __construct()

	/**
	 * The page's stored rows, strip by strip, decompressed and with the predictor undone.
	 *
	 * @param list<array{0: int, 1: int}> $strips The strips' offsets and byte counts, enough to cover the page.
	 *
	 * @return string The rows.
	 *
	 * @throws ImageRegionNotBurnableException When a strip runs past the file or is corrupt.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function read(array $strips): string {
		$raw = '';
		foreach ($strips as $index => $strip) {
			$stripRows = $this->shape->rowsInStrip(index: $index);
			if ($stripRows <= 0) {
				break;
			}

			$raw .= $this->storedStrip(strip: $strip, expected: ($stripRows * $this->shape->rowBytes()));
		}

		return $raw;
	}//end read()

	/**
	 * One strip cut from the file, checked to lie inside it, then decoded.
	 *
	 * @param array{0: int, 1: int} $strip    The strip's offset and byte count.
	 * @param int                   $expected Its length once decoded.
	 *
	 * @return string The decoded strip.
	 *
	 * @throws ImageRegionNotBurnableException When the strip runs past the file or is corrupt.
	 */
	private function storedStrip(array $strip, int $expected): string {
		$data = substr($this->file->bytes, $strip[0], $strip[1]);
		if (strlen($data) !== $strip[1]) {
			throw $this->file->refusal(reason: 'a TIFF strip runs past the end of the file.');
		}

		$decoded = $this->decodeStrip(data: $data, expected: $expected);
		if ($decoded === null) {
			throw $this->file->refusal(reason: 'a TIFF strip is corrupt.');
		}

		return $decoded;
	}//end storedStrip()

	/**
	 * One strip decompressed, cut to its expected length and with the predictor undone.
	 *
	 * @param string $data     The stored strip.
	 * @param int    $expected The strip's byte length once decompressed.
	 *
	 * @return string|null The strip, or null when it is corrupt or short.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function decodeStrip(string $data, int $expected): ?string {
		$strip = $this->decompress(data: $data, expected: $expected);
		if ($strip === null || strlen($strip) < $expected) {
			return null;
		}

		$strip = substr($strip, 0, $expected);
		if ($this->shape->predictor === 2) {
			$strip = $this->undoPredictor(data: $strip);
		}

		return $strip;
	}//end decodeStrip()

	/**
	 * Convert stored samples to 8-bit grey (0 = black) or RGB, alpha kept.
	 *
	 * @param string                                                                          $raw    The decompressed rows.
	 * @param array{kind: string, samples: int, bits: int, channels: int, palette?: list<int>} $colour The model.
	 *
	 * @return string The normalised pixels.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function normalise(string $raw, array $colour): string {
		if ($colour['bits'] === 1) {
			return $this->bilevelGrey(raw: $raw, colour: $colour);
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
	 * Expand bilevel rows to grey, inverted when white is zero.
	 *
	 * @param string $raw    The bilevel rows.
	 * @param array{kind: string, samples: int, bits: int, channels: int, palette?: list<int>} $colour The model.
	 *
	 * @return string The grey rows.
	 */
	private function bilevelGrey(string $raw, array $colour): string {
		$grey = $this->bilevel(raw: $raw);
		if ($colour['kind'] === 'white-is-zero') {
			return self::inverted(raw: $grey, withAlpha: false);
		}

		return $grey;
	}//end bilevelGrey()

	/**
	 * One-bit rows as 8-bit grey, one byte per pixel, a 1 bit white.
	 *
	 * @param string $raw The decompressed rows.
	 *
	 * @return string The pixels.
	 */
	private function bilevel(string $raw): string {
		$out = '';
		$shades = [0 => "\x00", 1 => "\xFF"];
		$rowBytes = $this->shape->rowBytes();
		for ($y = 0; $y < $this->shape->height; $y++) {
			for ($x = 0; $x < $this->shape->width; $x++) {
				$bit = ((ord($raw[($y * $rowBytes) + intdiv($x, 8)]) >> (7 - ($x % 8))) & 1);
				$out .= $shades[$bit];
			}
		}

		return $out;
	}//end bilevel()

	/**
	 * Grey samples inverted (white-is-zero to black-is-zero); an alpha sample kept as stored.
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
	 * @param string $data The rows.
	 *
	 * @return string The rows.
	 */
	private function undoPredictor(string $data): string {
		$rowBytes = $this->shape->rowBytes();
		$samples = $this->shape->samples;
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
	 * @param string $data     The stored strip.
	 * @param int    $expected Bytes the strip decodes to.
	 *
	 * @return string|null The decoded bytes, or null when corrupt.
	 */
	private function decompress(string $data, int $expected): ?string {
		return match ($this->shape->compression) {
			TiffCodec::COMPRESSION_NONE => $data,
			TiffCodec::COMPRESSION_PACKBITS => self::unpackBits(data: $data, expected: $expected),
			TiffCodec::COMPRESSION_LZW => (new TiffLzwDecoder())->decode(data: $data, expected: $expected),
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
	private static function unpackBits(string $data, int $expected): ?string {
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
