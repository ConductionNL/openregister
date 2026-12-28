<?php

/**
 * OpenRegister journey run services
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

use OCA\OpenRegister\Service\Form\JourneyRunService;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;

/**
 * The services of the journey run API.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
 */
final class JourneyRunServices {

	/**
	 * Drives the run.
	 *
	 * @var JourneyRunService
	 */
	public readonly JourneyRunService $runs;

	/**
	 * The signed-in subject, when there is one.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Counts attempts on unknown journeys.
	 *
	 * @var IThrottler
	 */
	public readonly IThrottler $throttler;

	/**
	 * Logs a throttler failure.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * Bundle the services.
	 *
	 * @param JourneyRunSubject $run   The run service and its subject.
	 * @param JourneyRunGuard   $guard The throttler and its logger.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
	 */
	public function __construct(JourneyRunSubject $run, JourneyRunGuard $guard) {
		$this->runs        = $run->runs;
		$this->userSession = $run->userSession;
		$this->throttler   = $guard->throttler;
		$this->logger      = $guard->logger;
	}//end __construct()
}//end class
