<?php

/**
 * The kind of a share on an object's folder: its core share type and the permissions it carries.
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

use OCP\Share\IShare;

/**
 * The core share type and core permissions of one folder share.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class FolderShareKind {

	/**
	 * Constructor.
	 *
	 * @param IShare::TYPE_* $type        Core share type.
	 * @param int            $permissions The core permissions the share will carry.
	 */
	public function __construct(
		public readonly int $type,
		public readonly int $permissions,
	) {
	}//end __construct()
}//end class
