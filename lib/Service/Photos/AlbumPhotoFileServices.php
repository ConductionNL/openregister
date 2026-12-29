<?php

/**
 * The collaborators AlbumPhotoFile reads an album's files through.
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

use OCP\Files\IRootFolder;
use Psr\Container\ContainerInterface;

/**
 * The container that resolves NC Photos' album mapper, and the file tree.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
final readonly class AlbumPhotoFileServices {

	/**
	 * Bundle the collaborators.
	 *
	 * @param ContainerInterface $container  Resolves NC Photos' album mapper.
	 * @param IRootFolder        $rootFolder The file tree.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function __construct(
		public ContainerInterface $container,
		public IRootFolder $rootFolder,
	) {
	}//end __construct()
}//end class
