<?php

/**
 * OpenRegister PropertyRbacCaller
 *
 * Who a property-level RBAC verdict is about: the session that names the
 * caller and the group manager that resolves their groups.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCP\IGroupManager;
use OCP\IUser;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The caller collaborators of PropertyRbacHandler, wired by DI autowiring.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */
final class PropertyRbacCaller {
	/**
	 * The recorder built for the last logger and collector asked for.
	 *
	 * @var PropertyRevealRecorder|null
	 */
	private ?PropertyRevealRecorder $recorder = null;

	/**
	 * The logger the cached recorder was built with.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $recorderLogger = null;

	/**
	 * The collector the cached recorder was built with.
	 *
	 * @var RevealCollector|null
	 */
	private ?RevealCollector $recorderReveals = null;

	/**
	 * Bundle the services.
	 *
	 * @param IUserSession  $userSession  User session for current user context.
	 * @param IGroupManager $groupManager Group manager for user group operations.
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The recorder of the reveals of audited properties, for this caller's session.
	 *
	 * @param LoggerInterface      $logger  Logger for a reveal that could not be recorded.
	 * @param RevealCollector|null $reveals Records the reveals; null records nothing.
	 *
	 * @return PropertyRevealRecorder
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-protected-property-can-audit-every-reveal
	 */
	public function revealRecorder(LoggerInterface $logger, ?RevealCollector $reveals): PropertyRevealRecorder {
		if ($this->recorder === null || $this->recorderLogger !== $logger || $this->recorderReveals !== $reveals) {
			$this->recorderLogger  = $logger;
			$this->recorderReveals = $reveals;
			$this->recorder        = new PropertyRevealRecorder(userSession: $this->userSession, logger: $logger, reveals: $reveals);
		}

		return $this->recorder;
	}//end revealRecorder()

	/**
	 * Nextcloud's administrator verdict for a user; false for none.
	 *
	 * @param IUser|null $user The user, or null when nobody is signed in.
	 *
	 * @return bool Whether the user is an administrator.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function isAdministrator(?IUser $user): bool {
		if ($user === null) {
			return false;
		}

		return AdministratorCheck::isAdministrator(groupManager: $this->groupManager, user: $user);
	}//end isAdministrator()
}//end class
