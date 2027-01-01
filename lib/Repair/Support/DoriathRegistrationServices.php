<?php

/**
 * OpenRegister doriath registration services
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

use OCP\App\IAppManager;
use OCP\Security\ICredentialsManager;

/**
 * The app manager that probes for doriath and the credentials store that holds OpenRegister's private key.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final readonly class DoriathRegistrationServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IAppManager         $appManager         Probes whether the doriath app is enabled.
	 * @param ICredentialsManager $credentialsManager Holds OR's private key (system-scoped).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		public IAppManager $appManager,
		public ICredentialsManager $credentialsManager,
	) {
	}//end __construct()
}//end class
