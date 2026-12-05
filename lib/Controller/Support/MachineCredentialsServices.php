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
 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\Authorization\AppPasswordIssuerInterface;
use OCA\OpenRegister\Service\Authorization\MachineCredentialService;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use OCP\IGroupManager;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * The collaborators of MachineCredentialsController, wired by DI autowiring.
 *
 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
final class MachineCredentialsServices {
	/**
	 * Bundle the services.
	 *
	 * @param MachineCredentialService     $accounts  Provisions and describes service accounts.
	 * @param AppPasswordIssuerInterface   $passwords Issues and revokes the account's app password.
	 * @param PersonalTokenGrantStore      $grants    Keeps the grant on the issued token.
	 * @param TokenGrantValidator          $validator Refuses a grant that cannot be issued.
	 * @param PermissionCatalogueInterface $catalogue The verbs this instance knows.
	 * @param IGroupManager                $groups    Tells an administrator.
	 * @param IUserManager                 $users     Disables a revoked account.
	 * @param AuditEntryWriterInterface    $trail     Records the administrative act.
	 * @param LoggerInterface              $logger    Logs an audit row that could not be written.
	 */
	public function __construct(
		public readonly MachineCredentialService $accounts,
		public readonly AppPasswordIssuerInterface $passwords,
		public readonly PersonalTokenGrantStore $grants,
		public readonly TokenGrantValidator $validator,
		public readonly PermissionCatalogueInterface $catalogue,
		public readonly IGroupManager $groups,
		public readonly IUserManager $users,
		public readonly AuditEntryWriterInterface $trail,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
