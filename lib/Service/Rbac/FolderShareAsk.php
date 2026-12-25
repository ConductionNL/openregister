<?php

/**
 * One share to make on an object's folder: the object, the share type, the permissions and how the caller was admitted.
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

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * What {@see ObjectSharingService} is asked to share on an object's folder.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class FolderShareAsk {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $object      The object, which the caller may share.
	 * @param int          $shareType   Core share type.
	 * @param int          $permissions The core permissions the share will carry.
	 * @param string       $admittedAs  How the caller was admitted (GrantManageGuard::AS_OWNER or AS_HOLDER).
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly int $shareType,
		public readonly int $permissions,
		public readonly string $admittedAs = GrantManageGuard::AS_OWNER,
	) {
	}//end __construct()
}//end class
