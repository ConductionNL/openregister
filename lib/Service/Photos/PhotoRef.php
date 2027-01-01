<?php

/**
 * Which photo of a linked album: the album and the file.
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
 * A photo in an album: the album id and the photo's file id.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final class PhotoRef {

	/**
	 * A photo in an album.
	 *
	 * @param int $albumId The album.
	 * @param int $fileId  The photo's file id.
	 */
	public function __construct(
		public readonly int $albumId,
		public readonly int $fileId,
	) {
	}//end __construct()
}//end class
