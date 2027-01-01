<?php

/**
 * The decided regions of one file, with the file's name for messages.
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
 * The regions to burn into one file, and the file name a refusal names.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class FileRegions {

	/**
	 * Constructor.
	 *
	 * @param list<ImageRegion> $regions  The decided regions.
	 * @param string            $fileName The file, for messages.
	 */
	public function __construct(
		public readonly array $regions,
		public readonly string $fileName,
	) {
	}//end __construct()
}//end class
