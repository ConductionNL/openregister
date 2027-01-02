<?php

/**
 * What a finder answered about one image region: how sure it was and who it was.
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
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * The confidence, the source and the stored relation of one region.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */
final class RegionFinding {

	/**
	 * Constructor.
	 *
	 * @param float    $confidence How sure the finder was, 0..1.
	 * @param string   $source     `ocr-text`, or the detector name and version.
	 * @param int|null $relationId The stored EntityRelation, once stored.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function __construct(
		public readonly float $confidence,
		public readonly string $source,
		public readonly ?int $relationId = null,
	) {
	}//end __construct()
}//end class
