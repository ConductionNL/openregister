<?php

/**
 * Which photo is asked for: a file in an album.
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
 * The album and the photo's file id in it.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final readonly class AlbumPhotoRef {

	/**
	 * Constructor.
	 *
	 * @param int $albumId The album.
	 * @param int $fileId  The photo's file id.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function __construct(
		public int $albumId,
		public int $fileId,
	) {
	}//end __construct()
}//end class
