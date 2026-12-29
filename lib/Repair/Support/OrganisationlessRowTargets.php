<?php

/**
 * OpenRegister organisationless row targets
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Service\Organisation\OrganisationlessRowAdoption;

/**
 * The magic tables and the adoption that counts and writes their organisationless rows.
 *
 * @spec exclude Constructor bundle for the AdoptOrganisationlessRows repair step, no behaviour of its own.
 */
final class OrganisationlessRowTargets {
	/**
	 * Bundle the two.
	 *
	 * @param MagicTableSelection         $selection The magic tables.
	 * @param OrganisationlessRowAdoption $adoption  Counts and writes the rows.
	 *
	 * @spec exclude Constructor bundle for the AdoptOrganisationlessRows repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly MagicTableSelection $selection,
		public readonly OrganisationlessRowAdoption $adoption,
	) {
	}//end __construct()
}//end class
