<?php

/**
 * What the photo EXIF endpoint needs: the photo lookup and the cache.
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
 * Finds a photo through a linked album and answers its cached EXIF.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final class PhotoExifReach {

	/**
	 * The endpoint's collaborators.
	 *
	 * @param AlbumPhotoFile $photoFiles Finds a photo through a linked album.
	 * @param PhotoExifCache $exifCache  A photo's cached EXIF.
	 */
	public function __construct(
		public readonly AlbumPhotoFile $photoFiles,
		public readonly PhotoExifCache $exifCache,
	) {
	}//end __construct()
}//end class
