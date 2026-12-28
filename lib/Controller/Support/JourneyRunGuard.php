<?php

/**
 * OpenRegister journey run guard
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Counts an attempt on an unknown journey; a throttler failure is logged, never raised.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
 */
final class JourneyRunGuard {
	/**
	 * Bundle the services.
	 *
	 * @param IThrottler      $throttler Counts attempts on unknown journeys.
	 * @param LoggerInterface $logger    Logs a throttler failure.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
	 */
	public function __construct(
		public readonly IThrottler $throttler,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Count an attempt on the journey-run surface; a throttler failure is logged, not raised.
	 *
	 * @param string $action        The throttler action.
	 * @param string $remoteAddress The caller's address.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
	 */
	public function registerAttempt(string $action, string $remoteAddress): void {
		try {
			$this->throttler->registerAttempt($action, $remoteAddress);
		} catch (Throwable $throttlerFailure) {
			$this->logger->warning(
				message: '[JourneyRunController] registerAttempt failed',
				context: ['exception' => $throttlerFailure->getMessage()]
			);
		}
	}//end registerAttempt()
}//end class
