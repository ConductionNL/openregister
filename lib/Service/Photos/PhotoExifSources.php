<?php

/**
 * Where a photo's EXIF comes from: the cache rows and the file.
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
 * The cache rows and the reader the EXIF cache answers from.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final class PhotoExifSources {

	/**
	 * The cache's sources.
	 *
	 * @param PhotoExifStore  $store  The cache rows.
	 * @param PhotoExifReader $reader Reads EXIF from a file.
	 */
	public function __construct(
		public readonly PhotoExifStore $store,
		public readonly PhotoExifReader $reader,
	) {
	}//end __construct()
}//end class
