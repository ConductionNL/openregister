<?php

/**
 * Who makes a share on an object's folder: the folder, the caller and the account the share is made in the name of.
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
 * The folder a share hangs on, the caller, and the account it is made in the name of.
 *
 * The sharer is the caller, unless a holder of the right to manage grants
 * shares in the name of the folder's own account.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class FolderSharer {

	/**
	 * Constructor.
	 *
	 * @param Folder $folder The object's folder.
	 * @param string $uid    The caller.
	 * @param string $sharer The account the share is made in the name of.
	 */
	public function __construct(
		public readonly Folder $folder,
		public readonly string $uid,
		public readonly string $sharer,
	) {
	}//end __construct()
}//end class
