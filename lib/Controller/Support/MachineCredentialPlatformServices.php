<?php

/**
 * The platform collaborators of MachineCredentialsController.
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

use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCP\IGroupManager;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * The users, groups, audit trail and logger of MachineCredentialsController, wired by DI autowiring.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
final class MachineCredentialPlatformServices {
	/**
	 * Bundle the services.
	 *
	 * @param IGroupManager             $groups Tells an administrator.
	 * @param IUserManager              $users  Disables a revoked account.
	 * @param AuditEntryWriterInterface $trail  Records the administrative act.
	 * @param LoggerInterface           $logger Logs an audit row that could not be written.
	 */
	public function __construct(
		public readonly IGroupManager $groups,
		public readonly IUserManager $users,
		public readonly AuditEntryWriterInterface $trail,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
