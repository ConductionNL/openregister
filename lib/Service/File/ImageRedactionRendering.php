<?php

/**
 * OpenRegister image redaction rendering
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

use OCA\OpenRegister\Kernel\Contracts\Core\ImageBurnerInterface;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;

/**
 * What the image redaction service reads page images with and burns regions into pixels with.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class ImageRedactionRendering {
	/**
	 * Bundle the services.
	 *
	 * @param ImageBurnerInterface        $burner    Burns regions into pixels.
	 * @param OfficeMediaBurner|null      $media     Burns regions into the images of DOCX and ODT files.
	 * @param PdfPageImagesInterface|null $pdfImages Reads the page images of a PDF for the detectors; none hands them no PDF.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		public readonly ImageBurnerInterface $burner,
		public readonly ?OfficeMediaBurner $media = null,
		public readonly ?PdfPageImagesInterface $pdfImages = null,
	) {
	}//end __construct()
}//end class
