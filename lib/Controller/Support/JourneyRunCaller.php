<?php
/**
 * OpenRegister journey-run caller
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
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Who runs a journey: the signed-in subject, when there is one, and the
 * brute-force count of the caller's attempts on journeys that do not exist.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
 */
final class JourneyRunCaller {
	/**
	 * Constructor.
	 *
	 * @param IUserSession    $userSession The signed-in subject, when there is one.
	 * @param IThrottler      $throttler   Counts attempts on unknown journeys.
	 * @param LoggerInterface $logger      Logs a throttler failure.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The signed-in subject, or null for an anonymous caller.
	 *
	 * @return IUser|null
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
	 */
	public function user(): ?IUser {
		return $this->userSession->getUser();
	}//end user()

	/**
	 * Count an attempt from an address on an action; a throttler failure is logged, not raised.
	 *
	 * @param string $action  The throttler action.
	 * @param string $address The caller's remote address.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
	 */
	public function countAttempt(string $action, string $address): void {
		try {
			$this->throttler->registerAttempt($action, $address);
		} catch (Throwable $throttlerFailure) {
			$this->logger->warning(
				message: '[JourneyRunController] registerAttempt failed',
				context: ['exception' => $throttlerFailure->getMessage()]
			);
		}
	}//end countAttempt()
}//end class
