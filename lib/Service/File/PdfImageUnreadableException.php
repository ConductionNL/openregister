<?php

/**
 * A page image of a PDF could not be read or written back.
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

use RuntimeException;

/**
 * Carries only the reason; {@see PdfImageDecoder::forRegion()} names the file and region.
 *
 * Never leaves the PDF burner: it becomes an {@see ImageRegionNotBurnableException}
 * or a skipped page of {@see PdfImageBurner::pageImages()}.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class PdfImageUnreadableException extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string $reason Why the image cannot be read or written back.
	 */
	public function __construct(public readonly string $reason) {
		parent::__construct(message: $reason);
	}//end __construct()
}//end class
