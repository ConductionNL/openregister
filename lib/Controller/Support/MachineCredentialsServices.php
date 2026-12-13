<?php

/**
 * The collaborators of MachineCredentialsController.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Authorization\AppPasswordIssuerInterface;
use OCA\OpenRegister\Service\Authorization\MachineCredentialService;

/**
 * The collaborators of MachineCredentialsController, wired by DI autowiring.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
final class MachineCredentialsServices {
	/**
	 * Bundle the services.
	 *
	 * @param MachineCredentialService          $accounts  Provisions and describes service accounts.
	 * @param AppPasswordIssuerInterface        $passwords Issues and revokes the account's app password.
	 * @param MachineCredentialGrantServices    $grants    The grant store, validator and verb catalogue.
	 * @param MachineCredentialPlatformServices $platform  Users, groups, audit trail and logger.
	 */
	public function __construct(
		public readonly MachineCredentialService $accounts,
		public readonly AppPasswordIssuerInterface $passwords,
		public readonly MachineCredentialGrantServices $grants,
		public readonly MachineCredentialPlatformServices $platform,
	) {
	}//end __construct()
}//end class
