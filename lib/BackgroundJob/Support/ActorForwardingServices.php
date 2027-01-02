<?php

/**
 * OpenRegister actor forwarding services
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\Deferral\DeferredEntryStore;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The services an ActorForwardedJob needs to run as the captured actor and restore the session afterwards.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ActorForwardingServices {
	/**
	 * Session to impersonate on / restore.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Resolver for the captured user id.
	 *
	 * @var IUserManager
	 */
	public readonly IUserManager $userManager;
	/**
	 * Bundle the services.
	 *
	 * @param ActorUsers                   $users        The session to impersonate on and the manager that resolves the user.
	 * @param OrganisationServiceInterface $organisation Active-organisation resolver.
	 * @param LoggerInterface              $logger       PSR logger.
	 * @param DeferredEntryStore|null      $entryStore   Store of entries too large for a job's arguments.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		ActorUsers $users,
		public readonly OrganisationServiceInterface $organisation,
		public readonly LoggerInterface $logger,
		public readonly ?DeferredEntryStore $entryStore = null,
	) {
		$this->userSession = $users->session;
		$this->userManager = $users->manager;
	}//end __construct()
}//end class
