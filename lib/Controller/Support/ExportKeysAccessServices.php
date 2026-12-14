<?php

/**
 * OpenRegister ExportKeysController access services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Who may manage export keys, for ExportKeysController: the caller, whether they administer, and their organisation.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
 */
final class ExportKeysAccessServices {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession                      $userSession  The administrator.
	 * @param IGroupManager                     $groups       Tells an administrator from anyone else.
	 * @param ActiveOrganisationReaderInterface $organisation The caller's active organisation.
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IGroupManager $groups,
		public readonly ActiveOrganisationReaderInterface $organisation,
	) {
	}//end __construct()
}//end class
