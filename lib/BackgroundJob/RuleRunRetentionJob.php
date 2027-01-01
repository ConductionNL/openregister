<?php

/**
 * OpenRegister RuleRunRetentionJob
 *
 * Prunes the rule run log daily, under its own configured period, and leaves
 * every summary row where it is.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTime;
use OCA\OpenRegister\BackgroundJob\Support\RuleRunRetentionServices;
use OCA\OpenRegister\Db\RuleRunMapperInterface;
use OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The daily prune of the rule run log.
 *
 * D-3. A rule that fires on every object save writes a row per save, so the
 * detail log is a first-class retention subject with its own period. The
 * summary is NOT pruned here and that is the whole point: after this job has
 * deleted a rule's last thousand rows, the inventory still reports when that
 * rule last ran and what it last errored with.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class RuleRunRetentionJob extends TimedJob {

	/**
	 * Runs, taken from the constructor bundle.
	 *
	 * @var RuleRunMapperInterface
	 */
	private readonly RuleRunMapperInterface $runs;

	/**
	 * Recorder, taken from the constructor bundle.
	 *
	 * @var RuleRunRecorderInterface
	 */
	private readonly RuleRunRecorderInterface $recorder;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime               $runtime  The job runtime: scheduler clock and run log.
	 * @param RuleRunRetentionServices $services The rule run store a retention sweep deletes from and the recorder holding the retention period.
	 *
	 * @return void
	 */
	public function __construct(
		JobRuntime $runtime,
		RuleRunRetentionServices $services,
	) {
		$this->runs = $services->runs;
		$this->recorder = $services->recorder;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);

		$this->setInterval(seconds: 86400);

	}//end __construct()

	/**
	 * Delete the detail rows past their period.
	 *
	 * @param mixed $argument The job argument, unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$days = $this->recorder->retentionDays();

		$deleted = $this->prunedRows(days: $days);
		if ($deleted === null || $deleted === 0) {
			return;
		}

		$this->logger->info(
			'[RuleRunRetention] Removed ' . $deleted . ' rule run rows older than ' . $days . ' days.',
			['file' => __FILE__, 'line' => __LINE__]
		);
	}//end run()

	/**
	 * Prune the rule runs older than the retention period.
	 *
	 * @param int $days The retention period.
	 *
	 * @return int|null How many rows were removed; null, logged, when the prune failed.
	 */
	private function prunedRows(int $days): ?int {
		try {
			return $this->runs->pruneBefore(before: new DateTime('-' . $days . ' days'));
		} catch (Throwable $e) {
			$this->logger->warning(
				'[RuleRunRetention] Sweep failed: ' . $e->getMessage(),
				['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end prunedRows()
}//end class
