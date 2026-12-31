<?php

/**
 * The caller of a share on an object's folder: the folder and the caller's uid.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\Files\Folder;

/**
 * The object's folder and the caller who shares it.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class FolderCaller {

	/**
	 * Constructor.
	 *
	 * @param Folder $folder The object's folder.
	 * @param string $uid    The caller.
	 */
	public function __construct(
		public readonly Folder $folder,
		public readonly string $uid,
	) {
	}//end __construct()
}//end class
