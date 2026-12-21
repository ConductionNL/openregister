<?php

/**
 * The consent step of a FlowRunWorker pass: release or fail parked runs.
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

use DateTime;
use OCA\OpenRegister\BackgroundJob\FlowRunWorkerServices;
use OCA\OpenRegister\Service\Flow\FlowConsentSweepInterface;
use Throwable;

/**
 * Releases or fails runs parked waiting for somebody to allow a delegation,
 * once per worker pass.
 *
 * 🔴 A MISSING COLLABORATOR IS REPORTED, NOT SKIPPED SILENTLY. If the
 * consent sweep is absent, parked runs simply never move — and a sweep
 * that skipped produces exactly the same output as one that found nothing to
 * do. So the absence is only mentioned when runs are ACTUALLY parked, which
 * is the only time it is a fault rather than noise.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
final class FlowConsentSettlement {

	/**
	 * Constructor.
	 *
	 * @param FlowRunWorkerServices          $services The runs, the config and the logger of the pass.
	 * @param FlowConsentSweepInterface|null $consent  Settles parked runs; null when no delegation service exists.
	 */
	public function __construct(
		private readonly FlowRunWorkerServices $services,
		private readonly ?FlowConsentSweepInterface $consent,
	) {
	}//end __construct()

	/**
	 * Release or fail the parked runs whose consent was decided or timed out.
	 *
	 * @param DateTime $now The current time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function settle(DateTime $now): void {
		if ($this->consent === null) {
			$this->reportParkedWithoutSweep();
			return;
		}

		$outcome = $this->sweep(now: $now, hours: $this->waitHours());
		if ($outcome === null || ($outcome['released'] === 0 && $outcome['failed'] === 0)) {
			return;
		}

		$this->logSettled(outcome: $outcome);

	}//end settle()

	/**
	 * Log how many parked runs a consent sweep released and failed.
	 *
	 * @param array{released: int, failed: int} $outcome The sweep outcome.
	 *
	 * @return void
	 */
	private function logSettled(array $outcome): void {
		$this->services->logger->info(
			message: '[FlowRunWorker] Settled parked runs',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'released' => $outcome['released'],
				'failed' => $outcome['failed'],
			]
		);
	}//end logSettled()

	/**
	 * Report runs parked awaiting consent while no sweep can settle them.
	 *
	 * @return void
	 */
	private function reportParkedWithoutSweep(): void {
		$parked = $this->services->mapper->findAwaitingConsent(limit: 1);
		if ($parked !== []) {
			$this->services->logger->error(
				message: '[FlowRunWorker] Runs are parked awaiting consent but no delegation service is '
					. 'available to settle them; they will not move.',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end reportParkedWithoutSweep()

	/**
	 * How long a run may wait for consent; the default when unset or not positive.
	 *
	 * @return int Hours.
	 */
	private function waitHours(): int {
		$hours = $this->services->intSetting(key: 'flow_consent_wait_hours', default: FlowConsentSweepInterface::DEFAULT_WAIT_HOURS);

		if ($hours <= 0) {
			$hours = FlowConsentSweepInterface::DEFAULT_WAIT_HOURS;
		}

		return $hours;
	}//end waitHours()

	/**
	 * Run the consent sweep, logging (never throwing) a failure.
	 *
	 * @param DateTime $now   The current time.
	 * @param int      $hours How long a run may wait for consent.
	 *
	 * @return array{released: int, failed: int}|null The outcome, null when the sweep failed.
	 */
	private function sweep(DateTime $now, int $hours): ?array {
		try {
			return $this->consent?->sweep(now: $now, waitHours: $hours);
		} catch (Throwable $e) {
			$this->services->logger->error(
				message: '[FlowRunWorker] The consent sweep failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);

			return null;
		}
	}//end sweep()
}//end class
