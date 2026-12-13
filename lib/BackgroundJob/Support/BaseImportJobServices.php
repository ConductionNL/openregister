<?php

/**
 * The services the import preview job writes a confirmed whole base with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * The base import run and the user it acts as: the administrator who confirmed the base.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final readonly class BaseImportJobServices {
	/**
	 * Bundle the services.
	 *
	 * @param BaseImportRun     $baseRun     Writes a confirmed whole base.
	 * @param IUserManager|null $userManager Finds the administrator who confirmed a base.
	 * @param IUserSession|null $userSession The session a base import acts in.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		public BaseImportRun $baseRun,
		public ?IUserManager $userManager=null,
		public ?IUserSession $userSession=null,
	) {
	}//end __construct()
}//end class
