<?php

/**
 * Fires the calculation moments that have come due, every five minutes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Cron
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Calculation\Moment\MomentFiring;
use OCP\BackgroundJob\TimedJob;
use Throwable;

/**
 * Runs one bounded pass of moment firing per tick (design D-4), on the 300 s cadence of FlowTimerWorker.
 *
 * An instance that was down fires what it missed, once, on the first pass after it comes back: the moments
 * are rows, not scheduled callbacks.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DateTimeImmutable::createFromInterface is PHP's own conversion of the job clock.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
class CalculationMomentWorker extends TimedJob {

	public const INTERVAL_SECONDS = 300;

	/**
	 * App-config key for the per-pass batch limit, and its default.
	 */
	public const CONFIG_BATCH = 'calculation_moment_batch';

	public const DEFAULT_BATCH = 200;

	/**
	 * Constructor.
	 *
	 * @param ConfiguredJobRuntime $runtime The job runtime: scheduler clock, app settings and run log.
	 * @param MomentFiring         $firing  Claims and fires the due moments.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function __construct(
		private readonly ConfiguredJobRuntime $runtime,
		private readonly MomentFiring $firing,
	) {
		parent::__construct(time: $runtime->time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
	}//end __construct()

	/**
	 * Fire one batch of due moments; a failing pass is logged, never thrown.
	 *
	 * @param mixed $argument The job argument (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) `$argument` is TimedJob's signature.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$batch = max(1, $this->runtime->appConfig->getValueInt(app: 'openregister', key: self::CONFIG_BATCH, default: self::DEFAULT_BATCH));
		try {
			$result = $this->firing->fire(now: DateTimeImmutable::createFromInterface($this->time->getDateTime()), batch: $batch);
		} catch (Throwable $e) {
			$this->runtime->logger->error(
				message: '[CalculationMomentWorker] Pass failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e]
			);
			return;
		}

		$this->report(result: $result);
	}//end run()

	/**
	 * Log a pass that fired, found objects gone, failed or was truncated; stay quiet otherwise.
	 *
	 * @param array{fired: int, gone: int, failed: int, skipped: int, truncated: bool} $result The tally of the pass.
	 *
	 * @return void
	 */
	private function report(array $result): void {
		if (($result['fired'] + $result['gone'] + $result['failed']) === 0 && $result['truncated'] === false) {
			return;
		}

		$this->runtime->logger->info(
			message: sprintf(
				'[CalculationMomentWorker] Fired %d moment(s); %d object(s) gone; %d failed; truncated: %s',
				$result['fired'],
				$result['gone'],
				$result['failed'],
				var_export($result['truncated'], true)
			),
			context: ['file' => __FILE__, 'line' => __LINE__] + $result
		);
	}//end report()
}//end class
