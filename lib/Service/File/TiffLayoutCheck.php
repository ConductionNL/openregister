<?php

/**
 * The layout and encoding checks TiffCodec runs before it decodes a TIFF page.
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
 * Why a page's size, tiling, plane layout, fill order, sample depths,
 * compression or predictor cannot be burned, or '' when they can.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class TiffLayoutCheck {

	/**
	 * Why a page's size, tiling, plane layout, fill order or sample depths cannot be burned, or '' when they can.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags  The directory.
	 * @param TiffPageShape                               $shape The page.
	 *
	 * @return string The reason, or ''.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function layoutProblem(array $tags, TiffPageShape $shape): string {
		if (self::isBurnableSize(shape: $shape) === false) {
			return sprintf('the TIFF page is %dx%d pixels, outside what can be burned.', $shape->width, $shape->height);
		}

		if (isset($tags[TiffCodec::TAG_TILE_WIDTH]) === true) {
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
	 * Why a page's compression or predictor cannot be decoded, or '' when it can: a compression this
	 * codec decodes, and a predictor of none or 8-bit horizontal.
	 *
	 * @param TiffPageShape $shape The page.
	 *
	 * @return string The reason, or ''.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function encodingProblem(TiffPageShape $shape): string {
		if (in_array($shape->compression, TiffCodec::DECODABLE, true) === false) {
			return sprintf('TIFF compression %d cannot be burned on this instance.', $shape->compression);
		}

		if ($shape->predictor !== 1 && ($shape->predictor !== 2 || $shape->bits !== 8)) {
			return sprintf('TIFF predictor %d cannot be burned on this instance.', $shape->predictor);
		}

		return '';
	}//end encodingProblem()

	/**
	 * Whether a page of this size can be burned: at least one pixel, at most MAX_PIXELS.
	 *
	 * @param TiffPageShape $shape The page.
	 *
	 * @return bool
	 */
	private static function isBurnableSize(TiffPageShape $shape): bool {
		return $shape->width >= 1 && $shape->height >= 1 && ($shape->width * $shape->height) <= TiffCodec::MAX_PIXELS;
	}//end isBurnableSize()

	/**
	 * Whether the samples are stored chunky (interleaved) with the most significant bit first.
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The directory.
	 *
	 * @return bool
	 */
	private static function isChunkyMsbFirst(array $tags): bool {
		return (int)($tags[TiffCodec::TAG_PLANAR][0] ?? 1) === 1 && (int)($tags[TiffCodec::TAG_FILL_ORDER][0] ?? 1) === 1;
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
		foreach (($tags[TiffCodec::TAG_BITS] ?? [1]) as $sampleBits) {
			if ($sampleBits !== $bits) {
				return true;
			}
		}

		return false;
	}//end hasMixedBits()
}//end class
