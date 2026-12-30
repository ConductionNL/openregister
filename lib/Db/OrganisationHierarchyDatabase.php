<?php

/**
 * OpenRegister organisation hierarchy database
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\IConfig;
use OCP\IDBConnection;

/**
 * The connection and the configuration that names the table prefix of an organisation hierarchy.
 *
 * @spec openspec/specs/organisation-tenancy-scope/spec.md
 */
final class OrganisationHierarchyDatabase {
	/**
	 * Bundle the services.
	 *
	 * @param IDBConnection $db     Database connection
	 * @param IConfig       $config System configuration (DB table prefix)
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md
	 */
	public function __construct(
		public readonly IDBConnection $db,
		public readonly IConfig $config,
	) {
	}//end __construct()
}//end class
