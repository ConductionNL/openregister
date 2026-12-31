<?php

/**
 * The collaborators of the photo EXIF endpoint.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Photos\PhotoExifReach;

/**
 * The photo links' services (Photos present, the object resolver) and the photo EXIF lookup.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final class PhotoExifControllerServices {

	/**
	 * The endpoint's collaborators.
	 *
	 * @param PhotoLinksControllerServices $links The photo link service and the object resolver.
	 * @param PhotoExifReach               $reach The photo lookup and the EXIF cache.
	 */
	public function __construct(
		public readonly PhotoLinksControllerServices $links,
		public readonly PhotoExifReach $reach,
	) {
	}//end __construct()
}//end class
