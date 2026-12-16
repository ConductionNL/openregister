<?php
/**
 * SchemaPermissionCheck: the Kernel schema permission check over the permission handler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface;
use OCA\OpenRegister\Service\Object\PermissionEnforcementInterface;

/**
 * Hands a Kernel schema to the permission handler's throwing check; any other schema is refused.
 */
final class SchemaPermissionCheck implements SchemaPermissionCheckInterface {

	/**
	 * Constructor.
	 *
	 * @param PermissionEnforcementInterface $permissions The throwing permission check.
	 */
	public function __construct(
		private readonly PermissionEnforcementInterface $permissions,
	) {
	}//end __construct()

	/**
	 * Check a permission and throw when it is not granted.
	 *
	 * @param SchemaInterface $schema Schema to check permissions for.
	 * @param string          $action Action to check permission for.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the schema is not a stored schema.
	 * @throws \Exception             When the permission is not granted.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function checkPermission(SchemaInterface $schema, string $action): void {
		if ($schema instanceof Schema === false) {
			throw new NotAuthorizedException(message: 'Only a stored schema can be checked.');
		}

		$this->permissions->checkPermission($schema, $action);
	}//end checkPermission()
}//end class
