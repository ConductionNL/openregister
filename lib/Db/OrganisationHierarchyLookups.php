<?php

/**
 * OpenRegister organisation hierarchy lookups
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
 * The mapper an organisation hierarchy belongs to and the chains shared across requests.
 *
 * @spec openspec/specs/organisation-tenancy-scope/spec.md
 */
final class OrganisationHierarchyLookups {
	/**
	 * Bundle the services.
	 *
	 * @param OrganisationMapperInterface $mapper The mapper this hierarchy belongs to
	 * @param OrganisationReadCache|null  $reads  Chains shared across requests, or null to read every time
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md
	 */
	public function __construct(
		public readonly OrganisationMapperInterface $mapper,
		public readonly ?OrganisationReadCache $reads = null,
	) {
	}//end __construct()
}//end class
