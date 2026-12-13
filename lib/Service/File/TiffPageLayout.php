<?php

/**
 * The layout one TIFF page's tags describe.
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
 * The size, sample layout and encoding of one TIFF page, read from its tags with
 * the baseline defaults. Nothing is checked here: {@see TiffCodec} refuses what
 * it cannot burn.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final readonly class TiffPageLayout {

	/**
	 * Pixels per row.
	 *
	 * @var integer
	 */
	public int $width;

	/**
	 * Rows.
	 *
	 * @var integer
	 */
	public int $height;

	/**
	 * Samples per pixel.
	 *
	 * @var integer
	 */
	public int $samples;

	/**
	 * Bits per sample (of the first sample).
	 *
	 * @var integer
	 */
	public int $bits;

	/**
	 * The compression scheme.
	 *
	 * @var integer
	 */
	public int $compression;

	/**
	 * The photometric interpretation, -1 when absent.
	 *
	 * @var integer
	 */
	public int $photometric;

	/**
	 * The predictor.
	 *
	 * @var integer
	 */
	public int $predictor;

	/**
	 * Read the layout from a page's tags.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The page's tags.
	 */
	public function __construct(public array $tags) {
		$this->width = (int)($tags[TiffCodec::TAG_WIDTH][0] ?? 0);
		$this->height = (int)($tags[TiffCodec::TAG_HEIGHT][0] ?? 0);
		$this->samples = (int)($tags[TiffCodec::TAG_SAMPLES][0] ?? 1);
		$this->bits = (int)($tags[TiffCodec::TAG_BITS][0] ?? 1);
		$this->compression = (int)($tags[TiffCodec::TAG_COMPRESSION][0] ?? TiffCodec::COMPRESSION_NONE);
		$this->photometric = (int)($tags[TiffCodec::TAG_PHOTOMETRIC][0] ?? -1);
		$this->predictor = (int)($tags[TiffCodec::TAG_PREDICTOR][0] ?? 1);
	}//end __construct()

	/**
	 * The photometric/samples/bits key the colour models are listed by.
	 *
	 * @return string The layout, e.g. `2/3/8`.
	 */
	public function key(): string {
		return sprintf('%d/%d/%d', $this->photometric, $this->samples, $this->bits);
	}//end key()

	/**
	 * Bytes per row, padded to whole bytes. Ask only once the size was accepted.
	 *
	 * @return int The row length.
	 */
	public function rowBytes(): int {
		return intdiv((($this->width * $this->samples * $this->bits) + 7), 8);
	}//end rowBytes()
}//end class
