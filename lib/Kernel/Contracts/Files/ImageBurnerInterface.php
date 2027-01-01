<?php
/**
 * ImageBurnerInterface: burns decided regions into the pixels of an image or a PDF's page images.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Files
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Files;

use OCA\OpenRegister\Service\File\FileRegions;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\TypedImage;

/**
 * Burns regions into an image's pixel data, or into the page images of a PDF.
 *
 * Implemented by \OCA\OpenRegister\Service\File\ImageBurner (Files); the image
 * redaction service and the office media burner (Files) reach it only through
 * this contract (ADR-013 Rule 1).
 */
interface ImageBurnerInterface {

	/**
	 * The type whose page images {@see burnPdfPages()} burns.
	 */
	public const PDF_TYPE = 'application/pdf';

	/**
	 * Burn the regions and answer the re-encoded image.
	 *
	 * @param TypedImage  $image   The image and its MIME type.
	 * @param FileRegions $regions The decided regions, and the file name for messages.
	 *
	 * @return string The burned image.
	 *
	 * @throws ImageRegionNotBurnableException When the type is not supported, the image does not decode or a region does not fit.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function burn(TypedImage $image, FileRegions $regions): string;

	/**
	 * Burn the regions into the page images of a PDF.
	 *
	 * @param string      $bytes   The PDF.
	 * @param FileRegions $regions The decided regions, and the file name for messages.
	 *
	 * @return string The PDF with the affected page images replaced.
	 *
	 * @throws ImageRegionNotBurnableException When the PDF does not load, or a region addresses no single burnable image.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function burnPdfPages(string $bytes, FileRegions $regions): string;
}//end interface
