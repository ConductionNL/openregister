<?php

/**
 * What the image redaction service finds and burns regions with.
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
 * @spec openspec/specs/image-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;

/**
 * The tools of the image redaction service: the detectors, the OCR word locator, the
 * burners for images and office media, and the PDF page image and text-layer readers.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class ImageRedactionTools {
	/**
	 * Finds values among OCR words. It holds no state, so the bundle builds it itself.
	 *
	 * @var OcrWordLocator
	 */
	public readonly OcrWordLocator $locator;

	/**
	 * Places a scanned PDF's text-layer words on its page image. It holds no state either,
	 * so the bundle builds it too.
	 *
	 * @var PdfTextLayerWords
	 */
	public readonly PdfTextLayerWords $textLayer;

	/**
	 * Bundle the tools.
	 *
	 * @param ImageRegionDetectorRegistry $detectors The registered detectors.
	 * @param ImageBurnerInterface        $burner    Burns regions into pixels.
	 * @param OfficeMediaBurner|null      $media     Burns regions into the images of DOCX and ODT files.
	 * @param PdfPageImagesInterface|null $pdfImages Reads the page images of a PDF for the detectors; none hands them no PDF.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		public readonly ImageRegionDetectorRegistry $detectors,
		public readonly ImageBurnerInterface $burner,
		public readonly ?OfficeMediaBurner $media = null,
		public readonly ?PdfPageImagesInterface $pdfImages = null,
	) {
		$this->locator   = new OcrWordLocator();
		$this->textLayer = new PdfTextLayerWords();
	}//end __construct()
}//end class
