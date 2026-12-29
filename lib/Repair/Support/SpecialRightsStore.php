<?php

/**
 * OpenRegister special rights store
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

use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use OCP\IAppConfig;

/**
 * The writer of special rights and the app config that records that the step ran.
 *
 * @spec exclude Constructor bundle for the OpenSpecialRightsToEveryone repair step, no behaviour of its own.
 */
final class SpecialRightsStore {
	/**
	 * Bundle the two.
	 *
	 * @param OrganisationSpecialRightsInterface $specialRights The one writer of special rights.
	 * @param IAppConfig                         $appConfig     Records that the step ran.
	 *
	 * @spec exclude Constructor bundle for the OpenSpecialRightsToEveryone repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly OrganisationSpecialRightsInterface $specialRights,
		public readonly IAppConfig $appConfig,
	) {
	}//end __construct()
}//end class
