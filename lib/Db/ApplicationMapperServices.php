<?php

/**
 * OpenRegister ApplicationMapperServices
 *
 * The tenancy port an application mapper binds to its table and the announcer of its application events.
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
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\ApplicationEventsInterface;

/**
 * The tenancy port an application mapper binds to its table and the announcer of its application events.
 */
final readonly class ApplicationMapperServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param MapperTenancyInterface     $tenancy      Multi-tenancy and RBAC checks (Core's port), not yet bound to a table.
	 * @param ApplicationEventsInterface $entityEvents Announces application events.
	 */
	public function __construct(
		public MapperTenancyInterface $tenancy,
		public ApplicationEventsInterface $entityEvents,
	) {
	}//end __construct()
}//end class
