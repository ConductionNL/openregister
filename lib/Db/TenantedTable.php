<?php

/**
 * OpenRegister TenantedTable
 *
 * The database connection and the tenancy port a tenanted mapper is built on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCP\IDBConnection;

/**
 * The database connection and the tenancy port a tenanted mapper is built on.
 */
final readonly class TenantedTable {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IDBConnection          $db      Database connection.
	 * @param MapperTenancyInterface $tenancy Multi-tenancy and RBAC checks (Core's port), not yet bound to a table.
	 */
	public function __construct(
		public IDBConnection $db,
		public MapperTenancyInterface $tenancy,
	) {
	}//end __construct()
}//end class
