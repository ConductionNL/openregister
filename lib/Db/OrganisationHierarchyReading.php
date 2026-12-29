<?php

/**
 * OpenRegister organisation hierarchy reading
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

use Psr\Log\LoggerInterface;

/**
 * How an organisation hierarchy is read: its mapper, the shared chain cache and the logger.
 *
 * @spec openspec/specs/organisation-tenancy-scope/spec.md
 */
final class OrganisationHierarchyReading {
	/**
	 * Bundle the services.
	 *
	 * @param LoggerInterface              $logger  Logger interface
	 * @param OrganisationHierarchyLookups $lookups The mapper and the chain cache.
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md
	 */
	public function __construct(
		public readonly LoggerInterface $logger,
		public readonly OrganisationHierarchyLookups $lookups,
	) {
	}//end __construct()
}//end class
