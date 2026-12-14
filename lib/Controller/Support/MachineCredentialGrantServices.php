<?php

/**
 * The grant collaborators of MachineCredentialsController.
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

use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;

/**
 * The grant store, the grant validator and the verb catalogue of MachineCredentialsController, wired by DI autowiring.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
final class MachineCredentialGrantServices {
	/**
	 * Bundle the services.
	 *
	 * @param PersonalTokenGrantStore      $store     Keeps the grant on the issued token.
	 * @param TokenGrantValidator          $validator Refuses a grant that cannot be issued.
	 * @param PermissionCatalogueInterface $catalogue The verbs this instance knows.
	 */
	public function __construct(
		public readonly PersonalTokenGrantStore $store,
		public readonly TokenGrantValidator $validator,
		public readonly PermissionCatalogueInterface $catalogue,
	) {
	}//end __construct()
}//end class
