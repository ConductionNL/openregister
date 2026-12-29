<?php

/**
 * The file and etag a cached EXIF row belongs to.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Photos
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Photos;

/**
 * A photo file at one etag: the key of a cached EXIF row (design D-1).
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final class PhotoExifStamp {

	/**
	 * A file at an etag.
	 *
	 * @param int    $fileId The file id.
	 * @param string $etag   The etag the EXIF was read at.
	 */
	public function __construct(
		public readonly int $fileId,
		public readonly string $etag,
	) {
	}//end __construct()
}//end class
