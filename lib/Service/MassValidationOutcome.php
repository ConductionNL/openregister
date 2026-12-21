<?php

/**
 * OpenRegister Mass Validation Outcome
 *
 * The success flag, message and completion log of a mass validation run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author	Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link	  https://www.OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Psr\Log\LoggerInterface;

/**
 * Turns the stats of a finished {@see MassValidationRun} into its success flag and message,
 * and logs the completed run.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 */
final class MassValidationOutcome {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 * @param array           $config The run's configuration (mode, collect_errors).
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly array $config,
	) {
	}//end __construct()

	/**
	 * Set success and message from the failures, and log the completed run.
	 *
	 * @param array $results The run's results, its stats complete.
	 *
	 * @return array The results with success and message set.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function recordOutcome(array $results): array {
		$stats = $results['stats'];
		if ($stats['failed_saves'] > 0) {
			$results['success'] = $this->config['collect_errors'] === true && $stats['successful_saves'] > 0;
			$results['message'] = $this->failureMessage(stats: $stats);
		}

		$this->logCompleted(stats: $stats);
		return $results;
	}//end recordOutcome()

	/**
	 * The result message of a run with failures.
	 *
	 * @param array $stats The run statistics.
	 *
	 * @return string The message.
	 */
	private function failureMessage(array $stats): string {
		if ($this->config['collect_errors'] === true) {
			return $this->collectedMessage(stats: $stats);
		}

		return $this->stoppedMessage(stats: $stats);
	}//end failureMessage()

	/**
	 * The result message of a run that collected its failures.
	 *
	 * @param array $stats The run statistics.
	 *
	 * @return string The message.
	 */
	private function collectedMessage(array $stats): string {
		return sprintf(
			'Mass validation completed with %d errors out of %d objects (%d successful)',
			$stats['failed_saves'],
			$stats['total_objects'],
			$stats['successful_saves']
		);
	}//end collectedMessage()

	/**
	 * The result message of a run that stopped at its first failure.
	 *
	 * @param array $stats The run statistics.
	 *
	 * @return string The message.
	 */
	private function stoppedMessage(array $stats): string {
		return sprintf(
			'Mass validation stopped after %d errors (processed %d out of %d objects)',
			$stats['failed_saves'],
			$stats['processed_objects'],
			$stats['total_objects']
		);
	}//end stoppedMessage()

	/**
	 * Log the completed run.
	 *
	 * @param array $stats The run statistics.
	 *
	 * @return void
	 */
	private function logCompleted(array $stats): void {
		$this->logger->info(
			message: '[SettingsService] ✅ MASS VALIDATION COMPLETED',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'successful' => $stats['successful_saves'],
				'failed' => $stats['failed_saves'],
				'total' => $stats['processed_objects'],
				'duration' => $stats['duration_seconds'] . 's',
				'objectsPerSecond' => $stats['objects_per_second'],
				'mode' => $this->config['mode'],
			]
		);
	}//end logCompleted()
}//end class
