<?php

/**
 * OpenRegister sharer access sweep reads
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;

/**
 * The managed folders and objects a sharer access sweep walks.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class SharerAccessSweepReads {
	/**
	 * Bundle the services.
	 *
	 * @param ManagedFolderRootInterface $folders The managed object folders.
	 * @param ObjectReaderInterface      $objects Reads the object behind a folder.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly ManagedFolderRootInterface $folders,
		public readonly ObjectReaderInterface $objects,
	) {
	}//end __construct()
}//end class
