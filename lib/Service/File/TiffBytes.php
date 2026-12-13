<?php

/**
 * One TIFF file being read: its bytes, its byte order and its name for refusals.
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
 * The bytes of a TIFF that passed {@see TiffCodec::looksLikeTiff()}, read in the byte order its
 * header names ("II" little-endian, "MM" big-endian). Every read past the end refuses the file.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class TiffBytes {

	/**
	 * Whether the file is little-endian.
	 *
	 * @var boolean
	 */
	public readonly bool $little;

	/**
	 * Constructor.
	 *
	 * @param string $bytes    The TIFF, starting with its byte-order mark.
	 * @param string $fileName The file, for messages.
	 */
	public function __construct(
		public readonly string $bytes,
		public readonly string $fileName,
	) {
		$this->little = ($bytes[0] === 'I');
	}//end __construct()

	/**
	 * The refusal of this file for the given reason.
	 *
	 * @param string $reason Why the file cannot be burned.
	 *
	 * @return ImageRegionNotBurnableException
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function refusal(string $reason): ImageRegionNotBurnableException {
		return new ImageRegionNotBurnableException(fileName: $this->fileName, reason: $reason);
	}//end refusal()

	/**
	 * The file's length in bytes.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function length(): int {
		return strlen($this->bytes);
	}//end length()

	/**
	 * Read an unsigned integer.
	 *
	 * @param int $position The offset.
	 * @param int $size     1, 2 or 4 bytes.
	 *
	 * @return int The value.
	 *
	 * @throws ImageRegionNotBurnableException When the offset is past the end.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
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
