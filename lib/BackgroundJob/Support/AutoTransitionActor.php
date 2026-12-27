<?php

/**
 * OpenRegister auto transition actor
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

use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCP\IUserManager;

/**
 * Who an automatic transition runs as: the actor-forwarded run and the user lookup.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class AutoTransitionActor {
	/**
	 * Bundle the services.
	 *
	 * @param ActorForwardedRunInterface $forwarded   Runs the work as the actor captured with the entries.
	 * @param IUserManager               $userManager Resolves the acting user.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly ActorForwardedRunInterface $forwarded,
		public readonly IUserManager $userManager,
	) {
	}//end __construct()
}//end class
