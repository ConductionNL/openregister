<?php

/**
 * Who makes a share on an object's folder: the caller and the account the share is made in the name of.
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

/**
 * The caller at the object's folder, and the account the share is made in the name of.
 *
 * The account is the caller, unless a holder of the right to manage grants
 * shares in the name of the folder's own account.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class FolderSharer {

	/**
	 * Constructor.
	 *
	 * @param FolderCaller $caller  The object's folder and the caller.
	 * @param string       $account The account the share is made in the name of.
	 */
	public function __construct(
		public readonly FolderCaller $caller,
		public readonly string $account,
	) {
	}//end __construct()
}//end class
