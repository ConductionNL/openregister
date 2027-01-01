<?php

/**
 * Whether a schedule may still fire as its declared identity (runAs).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\IUser;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The account check of FlowRunAttribution for a schedule run: the declared
 * identity must still be an enabled user account. The user manager is read
 * from the container only when a schedule declares an identity.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class ScheduleIdentityCheck {
	/**
	 * Why a schedule whose declared identity is no user account is stopped.
	 *
	 * @var string
	 */
	private const IDENTITY_GONE = 'Its acting identity "%s" (runAs) is no longer a user account, so the schedule '
		. 'is disabled. Name another identity on the schedule trigger and enable the flow again.';

	/**
	 * Why a schedule whose declared identity is a disabled account is stopped.
	 *
	 * @var string
	 */
	private const IDENTITY_DISABLED = 'Its acting identity "%s" (runAs) is a disabled account, so the schedule '
		. 'is disabled. Name another identity on the schedule trigger and enable the flow again.';

	/**
	 * Why a schedule is stopped when its declared identity cannot be checked at all.
	 *
	 * @var string
	 */
	private const IDENTITY_UNVERIFIABLE = 'Its acting identity "%s" (runAs) could not be checked against the '
		. 'user accounts, so the schedule is disabled rather than fired unchecked.';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The app container.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Why a schedule may not fire as its declared identity, or null when that identity is a live account.
	 *
	 * A schedule fires with nobody present, so a `runAs` whose account was removed or disabled
	 * after the schedule was saved would otherwise keep firing runs that every step refuses.
	 * Refusing here lets the queue disable the schedule and record why on the flow. Fails
	 * closed: an identity that cannot be checked is not fired as.
	 *
	 * @param string|null $runAs The declared identity, null when none was declared.
	 *
	 * @return string|null The refusal, or null when the run may act as that identity.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function refusal(?string $runAs): ?string {
		if ($runAs === null) {
			return null;
		}

		try {
			$user = $this->container->get(IUserManager::class)->get($runAs);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowRunAttribution] Could not check a schedule\'s acting identity: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'runAs' => $runAs]
			);
			return sprintf(self::IDENTITY_UNVERIFIABLE, $runAs);
		}

		return $this->accountRefusal(user: $user, runAs: $runAs);
	}//end refusal()

	/**
	 * Why an account may not be acted as: it no longer exists, or it is disabled.
	 *
	 * @param IUser|null $user  The account, or null when the user manager knows none.
	 * @param string     $runAs The declared identity.
	 *
	 * @return string|null The refusal, or null when the account is live.
	 */
	private function accountRefusal(?IUser $user, string $runAs): ?string {
		if ($user === null) {
			return sprintf(self::IDENTITY_GONE, $runAs);
		}

		if ($user->isEnabled() === false) {
			return sprintf(self::IDENTITY_DISABLED, $runAs);
		}

		return null;
	}//end accountRefusal()
}//end class
