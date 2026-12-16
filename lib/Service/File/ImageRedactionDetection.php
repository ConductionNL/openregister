<?php

/**
 * OpenRegister image redaction detection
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

use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;

/**
 * What the image redaction service finds regions with: detectors, OCR and text-layer words, and the organisation of a new entity.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class ImageRedactionDetection {
	/**
	 * Bundle the services.
	 *
	 * @param ImageRegionDetectorRegistry              $detectors          The registered detectors.
	 * @param OcrWordLocator                           $locator            Finds values among OCR words.
	 * @param EntityOrganisationResolverInterface|null $entityOrganisation The organisation a new entity belongs to.
	 * @param PdfTextLayerWords|null                   $textLayer          Places a scanned PDF's text-layer words on its page image;
	 *                                                                     none locates nothing without OCR words.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		public readonly ImageRegionDetectorRegistry $detectors,
		public readonly OcrWordLocator $locator,
		public readonly ?EntityOrganisationResolverInterface $entityOrganisation = null,
		public readonly ?PdfTextLayerWords $textLayer = null,
	) {
	}//end __construct()
}//end class
