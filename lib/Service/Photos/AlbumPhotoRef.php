<?php

/**
 * Which photo is asked for: a file in an album linked to an object.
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
 * The object, the album linked to it, and the photo's file id.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final readonly class AlbumPhotoRef {

	/**
	 * Constructor.
	 *
	 * @param string $objectUuid The object the album is linked to.
	 * @param int    $albumId    The album.
	 * @param int    $fileId     The photo's file id.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function __construct(
		public string $objectUuid,
		public int $albumId,
		public int $fileId,
	) {
	}//end __construct()
}//end class
