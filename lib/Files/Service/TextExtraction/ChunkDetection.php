<?php

/**
 * ChunkDetection: what a detection method found in a scanned chunk, with the scan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * A detection, or a method's list of detections, together with the chunk scan it came from.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
final readonly class ChunkDetection {
	/**
	 * Bundle a detection with its scan.
	 *
	 * @param array           $detected One detection (type, value, positions) or a method's list of them.
	 * @param ChunkEntityScan $scan     The chunk, its text, the method and the context window.
	 */
	public function __construct(
		public array $detected,
		public ChunkEntityScan $scan,
	) {
	}//end __construct()
}//end class
