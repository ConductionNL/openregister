<?php

/**
 * Whether a would-be recipient of a schema change notice exists and may read the schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\IUserManager;

/**
 * Bundles the user store and the permission check a recipient passes before being told.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */
final class SchemaNoticeAccess {

	/**
	 * Bundle the services.
	 *
	 * @param PermissionCheckInterface $permissions Whether a user may read a schema.
	 * @param IUserManager             $users       Whether a user exists.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
	 */
	public function __construct(
		public readonly PermissionCheckInterface $permissions,
		public readonly IUserManager $users,
	) {
	}//end __construct()
}//end class
