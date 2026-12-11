<?php
/**
 * ImageBurnerInterface: burn decided regions into one raster image.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;


/**
 * Burns decided regions into the pixels of one raster image, as the Office media burner does for each
 * image inside a document.
 *
 * Core owns the burner (ImageBurner); file storage asks through this contract.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
interface ImageBurnerInterface {

	/**
	 * Burn the regions and answer the re-encoded image.
	 *
	 * @param string                                              $bytes    The image.
	 * @param string                                              $mimeType Its MIME type.
	 * @param list<\OCA\OpenRegister\Service\File\ImageRegion>    $regions  The decided regions.
	 * @param string                                              $fileName The file, for messages.
	 *
	 * @return string The burned image.
	 *
	 * @throws \OCA\OpenRegister\Service\File\ImageRegionNotBurnableException When the type is not supported, the image does not decode or a region does not fit.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function burn(string $bytes, string $mimeType, array $regions, string $fileName): string;
}//end interface
