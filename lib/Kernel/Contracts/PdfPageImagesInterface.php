<?php
/**
 * PdfPageImagesInterface: the page images of a PDF, as the image detectors read them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Reads the image of every page of a PDF that holds exactly one decodable image.
 *
 * Implemented by \OCA\OpenRegister\Service\File\PdfImageBurner (Core); the image redaction
 * service (Files) reaches it only through this contract (ADR-013 Rule 1).
 */
interface PdfPageImagesInterface {

	/**
	 * The type whose page images this reads.
	 */
	public const MIME_TYPE = 'application/pdf';

	/**
	 * The image of every page that holds exactly one decodable image, as PNG, by 1-based page.
	 *
	 * @param string $bytes    The PDF.
	 * @param string $fileName The file, for the reasons.
	 *
	 * @throws \RuntimeException When the PDF does not load.
	 *
	 * @return array{images: array<int, string>, skipped: array<int, string>} The PNG per page, and why the other pages have none.
	 */
	public function pageImages(string $bytes, string $fileName): array;
}//end interface
