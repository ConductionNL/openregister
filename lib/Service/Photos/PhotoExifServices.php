<?php

/**
 * What the photo EXIF endpoint reads through: the album photo finder and the EXIF cache.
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
 * Finds a photo through a linked album, and serves its cached EXIF.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final readonly class PhotoExifServices {

	/**
	 * Bundle the collaborators.
	 *
	 * @param AlbumPhotoFile $photoFiles Finds a photo through a linked album.
	 * @param PhotoExifCache $exifCache  A photo's cached EXIF.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function __construct(
		public AlbumPhotoFile $photoFiles,
		public PhotoExifCache $exifCache,
	) {
	}//end __construct()
}//end class
