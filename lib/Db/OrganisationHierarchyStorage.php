<?php

/**
 * OpenRegister organisation hierarchy storage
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

/**
 * Where an organisation hierarchy is stored: the connection and its prefixed table.
 *
 * @spec openspec/specs/organisation-tenancy-scope/spec.md
 */
final class OrganisationHierarchyStorage {
	/**
	 * Bundle the services.
	 *
	 * @param OrganisationHierarchyDatabase $database The connection and the configuration.
	 * @param string                        $table    The unprefixed organisations table
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md
	 */
	public function __construct(
		public readonly OrganisationHierarchyDatabase $database,
		public readonly string $table,
	) {
	}//end __construct()
}//end class
