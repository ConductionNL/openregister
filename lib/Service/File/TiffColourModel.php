<?php

/**
 * The colour model TiffCodec decodes a TIFF page's samples with.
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
 * How a page's stored samples map to decoded channels: grey (either polarity),
 * RGB, or a 256-entry palette, each optionally with an alpha sample.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class TiffColourModel {

	/**
	 * The grey model's kind for each grey photometric interpretation.
	 */
	private const GREY_KINDS = [0 => 'white-is-zero', 1 => 'grey'];

	/**
	 * The grey layouts read as "photometric/samples/bits": 1- or 8-bit, either polarity, one sample.
	 */
	private const GREY_LAYOUTS = ['0/1/1', '0/1/8', '1/1/1', '1/1/8'];

	/**
	 * The grey layouts that also carry an 8-bit sample, read only when it is alpha.
	 */
	private const GREY_ALPHA_LAYOUTS = ['0/2/8', '1/2/8'];

	/**
	 * How the stored samples map to the decoded channels, or null when unsupported.
	 *
	 * @param TiffPageShape                               $shape The page.
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags  The directory, for the colour map and extra samples.
	 *
	 * @return array{kind: string, samples: int, bits: int, channels: int, palette?: list<int>}|null The model.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function of(TiffPageShape $shape, array $tags): ?array {
		$alpha = self::hasAlphaSample(tags: $tags);
		if (self::isGreyModel(shape: $shape, alpha: $alpha) === true) {
			return ['kind' => self::GREY_KINDS[$shape->photometric], 'samples' => $shape->samples, 'bits' => $shape->bits, 'channels' => $shape->samples];
		}

		if (self::isRgbModel(shape: $shape, alpha: $alpha) === true) {
			return ['kind' => 'rgb', 'samples' => $shape->samples, 'bits' => 8, 'channels' => $shape->samples];
		}

		return self::paletteModel(layout: $shape->layout(), tags: $tags);
	}//end of()

	/**
	 * The palette model: photometric 3 with one 8-bit sample and a full 256-entry colour map, or null.
	 *
	 * @param string                                      $layout The photometric, samples and bits as "p/s/b".
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags   The directory, for the colour map.
	 *
	 * @return array{kind: string, samples: int, bits: int, channels: int, palette: list<int>}|null The model.
	 */
	private static function paletteModel(string $layout, array $tags): ?array {
		$map = ($tags[TiffCodec::TAG_COLOR_MAP] ?? []);
		if ($layout !== '3/1/8' || count($map) !== 768) {
			return null;
		}

		return ['kind' => 'palette', 'samples' => 1, 'bits' => 8, 'channels' => 3, 'palette' => array_map('intval', $map)];
	}//end paletteModel()

	/**
	 * Whether the directory declares its extra sample as alpha (associated or unassociated).
	 *
	 * @param array<int, list<int|array{0: int, 1: int}>> $tags The directory.
	 *
	 * @return bool
	 */
	private static function hasAlphaSample(array $tags): bool {
		return isset($tags[TiffCodec::TAG_EXTRA_SAMPLES]) === true && in_array((int)$tags[TiffCodec::TAG_EXTRA_SAMPLES][0], [1, 2], true);
	}//end hasAlphaSample()

	/**
	 * Whether the samples are 1- or 8-bit grey (either polarity), optionally with an 8-bit alpha sample.
	 *
	 * @param TiffPageShape $shape The page.
	 * @param bool          $alpha Whether an extra sample is alpha.
	 *
	 * @return bool
	 */
	private static function isGreyModel(TiffPageShape $shape, bool $alpha): bool {
		$layout = $shape->layout();
		if (in_array($layout, self::GREY_LAYOUTS, true) === true) {
			return true;
		}

		return $alpha === true && in_array($layout, self::GREY_ALPHA_LAYOUTS, true);
	}//end isGreyModel()

	/**
	 * Whether the samples are 8-bit RGB, optionally with an alpha sample.
	 *
	 * @param TiffPageShape $shape The page.
	 * @param bool          $alpha Whether an extra sample is alpha.
	 *
	 * @return bool
	 */
	private static function isRgbModel(TiffPageShape $shape, bool $alpha): bool {
		if ($shape->photometric !== 2 || $shape->bits !== 8) {
			return false;
		}

		return $shape->samples === 3 || ($shape->samples === 4 && $alpha === true);
	}//end isRgbModel()
}//end class
