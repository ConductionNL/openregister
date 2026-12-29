<?php

/**
 * OpenRegister auto transition actor check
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

use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Whether the user captured with queued automatic moves may still act.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class AutoTransitionActorCheck {
	/**
	 * Constructor.
	 *
	 * @param IUserManager    $userManager Resolver for the captured user id, for the disabled check.
	 * @param LoggerInterface $logger      Logs a skipped actor.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the captured actor may still act.
	 *
	 * A uid of null is a session-less origin, which the forwarded run already
	 * runs without impersonation; there is no account to check. A uid that
	 * resolves to a DISABLED account is refused here: the base class does not
	 * check, and an automatic move must not run as an account someone switched
	 * off.
	 *
	 * @param string|null $userId The captured acting user id.
	 *
	 * @return bool True when the queued moves may be applied.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function isUsable(?string $userId): bool {
		if ($userId === null) {
			return true;
		}

		$user = $this->userManager->get($userId);
		if ($user !== null && $user->isEnabled() === true) {
			return true;
		}

		$this->logUnusableActor(userId: $userId);
		return false;
	}//end isUsable()

	/**
	 * Log that the queued moves are skipped because their user is gone or disabled.
	 *
	 * @param string $userId The captured acting user id.
	 *
	 * @return void
	 */
	private function logUnusableActor(string $userId): void {
		$this->logger->warning(
			message: '[AutoTransitionJob] The captured user is gone or disabled — queued automatic '
				. 'transitions skipped rather than applied under another identity',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId]
		);
	}//end logUnusableActor()
}//end class
