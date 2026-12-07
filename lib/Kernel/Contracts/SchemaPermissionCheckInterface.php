<?php
/**
 * SchemaPermissionCheckInterface: the throwing schema-level permission check, for readers outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Throws when the current user may not perform an action on a schema's objects.
 *
 * Implemented by \OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck (Core) over the permission
 * handler; other components type against this contract (ADR-013 Rule 1).
 */
interface SchemaPermissionCheckInterface {

	/**
	 * Check a permission and throw when it is not granted.
	 *
	 * @param SchemaInterface $schema Schema to check permissions for.
	 * @param string          $action Action to check permission for.
	 *
	 * @return void
	 *
	 * @throws \Exception When the permission is not granted.
	 */
	public function checkPermission(SchemaInterface $schema, string $action): void;
}//end interface
