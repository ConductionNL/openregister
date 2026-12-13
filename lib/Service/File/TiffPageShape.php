<?php

/**
 * The layout and encoding of one TIFF page, as its directory declares them.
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
 * Size, samples, bit depth, photometric interpretation, compression, predictor and rows per
 * strip of one page, with the TIFF defaults for absent tags. Nothing here is validated: the
 * codec refuses a shape it cannot burn before it decodes a strip.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class TiffPageShape {

	/**
	 * Page width in pixels.
	 *
	 * @var integer
	 */
	public readonly int $width;

	/**
	 * Page height in pixels.
	 *
	 * @var integer
	 */
	public readonly int $height;

	/**
	 * Samples per pixel.
	 *
	 * @var integer
	 */
	public readonly int $samples;

	/**
	 * Bits per sample (of the first sample).
	 *
	 * @var integer
	 */
	public readonly int $bits;

	/**
	 * The photometric interpretation, -1 when absent.
	 *
	 * @var integer
	 */
	public readonly int $photometric;

	/**
	 * The compression scheme.
	 *
	 * @var integer
	 */
	public readonly int $compression;

	/**
	 * The predictor (1 none, 2 horizontal differencing).
	 *
	 * @var integer
	 */
	public readonly int $predictor;

	/**
	 * Rows per strip, at least 1 and at most the height.
	 *
	 * @var integer
	 */
	public readonly int $rowsPerStrip;

	/**
	 * Constructor.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The page's directory.
	 */
	public function __construct(array $tags) {
		$this->width = (int)($tags[TiffCodec::TAG_WIDTH][0] ?? 0);
		$this->height = (int)($tags[TiffCodec::TAG_HEIGHT][0] ?? 0);
		$this->samples = (int)($tags[TiffCodec::TAG_SAMPLES][0] ?? 1);
		$this->bits = (int)($tags[TiffCodec::TAG_BITS][0] ?? 1);
		$this->compression = (int)($tags[TiffCodec::TAG_COMPRESSION][0] ?? TiffCodec::COMPRESSION_NONE);
		$this->photometric = (int)($tags[TiffCodec::TAG_PHOTOMETRIC][0] ?? -1);
		$this->predictor = (int)($tags[TiffCodec::TAG_PREDICTOR][0] ?? 1);
		$this->rowsPerStrip = min($this->height, max(1, (int)($tags[TiffCodec::TAG_ROWS_PER_STRIP][0] ?? $this->height)));
	}//end __construct()

	/**
	 * Bytes per stored row. Only meaningful once the size has been checked.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function rowBytes(): int {
		return intdiv((($this->width * $this->samples * $this->bits) + 7), 8);
	}//end rowBytes()

	/**
	 * The photometric interpretation, samples and bits as "p/s/b".
	 *
	 * @return string
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function layout(): string {
		return sprintf('%d/%d/%d', $this->photometric, $this->samples, $this->bits);
	}//end layout()

	/**
	 * How many rows strip `index` holds: rows per strip, less for the last strip, 0 or fewer past the page.
	 *
	 * @param int $index The strip's index.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function rowsInStrip(int $index): int {
		return min($this->rowsPerStrip, ($this->height - ($index * $this->rowsPerStrip)));
	}//end rowsInStrip()
}//end class
