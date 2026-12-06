<?php
/**
 * SchemaPermissionCheckInterface: the throwing schema-level permission check, as readers outside Core need it.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use Exception;
use OCA\OpenRegister\Db\Schema;

/**
 * Throws when the current user may not perform an action on a schema's objects.
 *
 * Extended by \OCA\OpenRegister\Service\Object\PermissionEnforcementInterface (Core, which adds the
 * check's options); other components type against this contract (ADR-013 Rule 1).
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface SchemaPermissionCheckInterface {

	/**
	 * Check permission and throw an exception if it is not granted.
	 *
	 * @param Schema $schema Schema to check permissions for.
	 * @param string $action Action to check permission for.
	 *
	 * @return void
	 *
	 * @throws Exception If permission is not granted.
	 */
	public function checkPermission(Schema $schema, string $action): void;
}//end interface
