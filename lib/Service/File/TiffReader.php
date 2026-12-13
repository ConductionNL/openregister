<?php

/**
 * Reads the directory structure of one TIFF file.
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
 * One TIFF file as {@see TiffCodec} reads it: its bytes, its byte order and the
 * name its refusals carry. Every read is bounds-checked and refuses a truncated
 * file.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class TiffReader {

	/**
	 * Byte size per TIFF field type.
	 */
	private const TYPE_SIZES = [1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 6 => 1, 7 => 1, 8 => 2, 9 => 4, 10 => 8, 11 => 4, 12 => 8];

	/**
	 * Whether the file is little-endian (`II`).
	 *
	 * @var boolean
	 */
	public readonly bool $little;

	/**
	 * Read a file whose header {@see TiffCodec::looksLikeTiff()} accepted.
	 *
	 * @param string $bytes    The TIFF.
	 * @param string $fileName The file, for messages.
	 */
	public function __construct(
		public readonly string $bytes,
		public readonly string $fileName,
	) {
		$this->little = ($bytes[0] === 'I');
	}//end __construct()

	/**
	 * The refusal for this file.
	 *
	 * @param string $reason Why it cannot be burned.
	 *
	 * @return ImageRegionNotBurnableException The exception to throw.
	 */
	public function refusal(string $reason): ImageRegionNotBurnableException {
		return new ImageRegionNotBurnableException(fileName: $this->fileName, reason: $reason);
	}//end refusal()

	/**
	 * Read one directory's tags and the offset of the next.
	 *
	 * @param int $offset The directory offset.
	 *
	 * @return array{tags: array<int, list<int|array{0: int, 1: int}>>, next: int} The tags and the next offset.
	 */
	public function directory(int $offset): array {
		$count = $this->unsigned(position: $offset, size: 2);
		$tags = [];
		for ($index = 0; $index < $count; $index++) {
			$field = $this->field(entry: ($offset + 2 + (12 * $index)));
			if ($field !== null) {
				$tags[$field['tag']] = $this->fieldValues(field: $field);
			}
		}

		$next = $this->unsigned(position: ($offset + 2 + (12 * $count)), size: 4);
		return ['tags' => $tags, 'next' => $next];
	}//end directory()

	/**
	 * Read one 12-byte directory entry: its tag, type, value count and where the values are.
	 *
	 * @param int $entry The entry offset.
	 *
	 * @return array{tag: int, type: int, number: int, size: int, position: int}|null The field.
	 */
	private function field(int $entry): ?array {
		$tag = $this->unsigned(position: $entry, size: 2);
		$type = $this->unsigned(position: ($entry + 2), size: 2);
		$number = $this->unsigned(position: ($entry + 4), size: 4);
		$size = (self::TYPE_SIZES[$type] ?? 0);
		if ($size === 0 || in_array($type, [3, 4, 5], true) === false) {
			return null;
		}

		$position = ($entry + 8);
		if (($size * $number) > 4) {
			$position = $this->unsigned(position: $position, size: 4);
		}

		return ['tag' => $tag, 'type' => $type, 'number' => $number, 'size' => $size, 'position' => $position];
	}//end field()

	/**
	 * The values of one field: integers, or [numerator, denominator] pairs for a rational.
	 *
	 * @param array{tag: int, type: int, number: int, size: int, position: int} $field The field.
	 *
	 * @return list<int|array{0: int, 1: int}> The values; a rational is a numerator/denominator pair.
	 */
	private function fieldValues(array $field): array {
		if (($field['position'] + ($field['size'] * $field['number'])) > strlen($this->bytes)) {
			throw $this->refusal(reason: sprintf('TIFF tag %d points past the end of the file.', $field['tag']));
		}

		$values = [];
		for ($n = 0; $n < $field['number']; $n++) {
			if ($field['type'] === 5) {
				$at = ($field['position'] + (8 * $n));
				$values[] = [
					$this->unsigned(position: $at, size: 4),
					$this->unsigned(position: ($at + 4), size: 4),
				];
				continue;
			}

			$at = ($field['position'] + ($field['size'] * $n));
			$values[] = $this->unsigned(position: $at, size: $field['size']);
		}

		return $values;
	}//end fieldValues()

	/**
	 * Read an unsigned integer.
	 *
	 * @param int $position The offset.
	 * @param int $size     1, 2 or 4 bytes.
	 *
	 * @return int The value.
	 *
	 * @throws ImageRegionNotBurnableException When the file is too short.
	 */
	public function unsigned(int $position, int $size): int {
		if ($position < 0 || ($position + $size) > strlen($this->bytes)) {
			throw $this->refusal(reason: 'the TIFF is truncated.');
		}

		$chunk = substr($this->bytes, $position, $size);
		if ($size === 1) {
			return ord($chunk);
		}

		$formats = ['2' => ['v', 'n'], '4' => ['V', 'N']];
		$format = $formats[(string)$size][(int)($this->little === false)];
		return (int)unpack($format, $chunk)[1];
	}//end unsigned()
}//end class
