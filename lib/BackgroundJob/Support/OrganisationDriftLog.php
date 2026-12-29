<?php

/**
 * OpenRegister organisation drift log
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

use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Logs when a forwarded job's user has moved to another active organisation since the work was captured.
 *
 * The job proceeds under the user's CURRENT authority: the captured
 * organisation is observability metadata, never a privilege source.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class OrganisationDriftLog {
	/**
	 * Hold the organisation resolver and the logger.
	 *
	 * @param OrganisationServiceInterface $organisation Resolves the user's active organisation now.
	 * @param LoggerInterface              $logger       Receives the drift line.
	 */
	public function __construct(
		private readonly OrganisationServiceInterface $organisation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Log when the user's active organisation changed since capture.
	 *
	 * Nothing is logged for work captured without a user or an organisation,
	 * or when the active organisation cannot be read.
	 *
	 * @param DeferredListenerContext $context The captured context.
	 * @param string                  $job     The job's name, for the log line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-deferred-listeners-must-forward-the-acting-context-to-their-background-jobs
	 */
	public function check(DeferredListenerContext $context, string $job): void {
		$captured = $context->getOrganisationUuid();
		if ($captured === null || $context->getUserId() === null) {
			return;
		}

		try {
			$current = $this->organisation->getActiveOrganisation()?->getUuid();
		} catch (Throwable) {
			return;
		}

		if ($current !== $captured) {
			$this->logDrift(job: $job, drift: ['captured' => $captured, 'current' => $current]);
		}
	}//end check()

	/**
	 * Log that the active organisation is not the one captured.
	 *
	 * @param string                    $job   The job's name.
	 * @param array<string, string|null> $drift The organisation captured at dispatch (`captured`) and the user's active one now (`current`).
	 *
	 * @psalm-param array{captured: string, current: ?string} $drift
	 *
	 * @return void
	 */
	private function logDrift(string $job, array $drift): void {
		$this->logger->info(
			message: '[ActorForwardedJob] Active organisation drifted since capture — running under current authority',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'job' => $job,
				'captured' => $drift['captured'],
				'current' => $drift['current'],
			]
		);
	}//end logDrift()
}//end class
