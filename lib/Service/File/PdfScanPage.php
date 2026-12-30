<?php

/**
 * Tells a scanned PDF page from a born-digital one.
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
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Smalot\PdfParser\Page;

/**
 * A page is a scan when it holds exactly one image XObject, drawn over the whole page by one `cm`.
 *
 * Only on such a page is a place on the page the same place on the image the
 * burn replaces. A page with no image, several images, or one image placed
 * smaller, rotated or through nested matrices is not a scan here.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
 */
class PdfScanPage {

	/**
	 * How far an image's placement may differ from the page and still count as covering it, as a fraction.
	 */
	private const COVER_TOLERANCE = 0.02;

	/**
	 * Whether the page is a scan.
	 *
	 * @param Page                                          $page The page.
	 * @param array{0: float, 1: float, 2: float, 3: float} $size Left, bottom, width and height of its MediaBox.
	 *
	 * @return bool True for a scan.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
	 */
	public function isScan(Page $page, array $size): bool {
		if ($this->imageCount(page: $page) !== 1) {
			return false;
		}

		foreach ($page->getDataCommands() as $command) {
			if (self::isMatrixCommand(command: $command) === true && $this->coversPage(operands: $command['c'], size: $size) === true) {
				return true;
			}
		}

		return false;
	}//end isScan()

	/**
	 * Whether a content-stream command sets the transformation matrix (`cm`) with string operands.
	 *
	 * @param array<string, mixed> $command The parsed command.
	 *
	 * @return bool True for a `cm` command.
	 */
	private static function isMatrixCommand(array $command): bool {
		return ($command['o'] ?? '') === 'cm' && is_string($command['c'] ?? null) === true;
	}//end isMatrixCommand()

	/**
	 * The number of distinct image XObjects on the page.
	 *
	 * The parser lists an XObject under its name and its index, so objects are counted, not entries.
	 *
	 * @param Page $page The page.
	 *
	 * @return int The count.
	 */
	private function imageCount(Page $page): int {
		$images = [];
		foreach ($page->getXObjects() as $xobject) {
			if ((string)$xobject->get('Subtype') === 'Image') {
				$images[spl_object_id($xobject)] = true;
			}
		}

		return count($images);
	}//end imageCount()

	/**
	 * Whether a `cm` matrix places the unit square over the whole page, unrotated.
	 *
	 * @param string                                        $operands The six operands of the `cm`.
	 * @param array{0: float, 1: float, 2: float, 3: float} $size     Left, bottom, width and height of the MediaBox.
	 *
	 * @return bool True when it covers the page.
	 */
	private function coversPage(string $operands, array $size): bool {
		$parts = preg_split('/\s+/', trim($operands));
		if (is_array($parts) === false || count($parts) !== 6) {
			return false;
		}

		[$scaleX, $skewA, $skewB, $scaleY, $left, $bottom] = array_map('floatval', $parts);
		[$pageLeft, $pageBottom, $width, $height] = $size;

		$placements = [
			[$scaleX, $width, $width],
			[$scaleY, $height, $height],
			[$left, $pageLeft, $width],
			[$bottom, $pageBottom, $height],
		];

		return abs($skewA) < 1e-6 && abs($skewB) < 1e-6 && self::allWithinTolerance(placements: $placements);
	}//end coversPage()

	/**
	 * Whether every value lies within the cover tolerance of its target, measured against its span.
	 *
	 * @param list<array{0: float, 1: float, 2: float}> $placements Value, target and span, per check.
	 *
	 * @return bool True when all are within tolerance.
	 */
	private static function allWithinTolerance(array $placements): bool {
		foreach ($placements as [$value, $target, $span]) {
			if (abs($value - $target) > (self::COVER_TOLERANCE * $span)) {
				return false;
			}
		}

		return true;
	}//end allWithinTolerance()
}//end class
