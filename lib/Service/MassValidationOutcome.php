<?php

/**
 * OpenRegister Mass Validation Outcome
 *
 * The counts, timings, memory use and outcome message of one mass validation run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use Psr\Log\LoggerInterface;

/**
 * The result of one mass validation run: the counts {@see MassValidationRun}
 * adds batch by batch, then the duration, memory use and outcome message, in
 * the shape SettingsService::massValidate() returns.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 */
final class MassValidationOutcome {

	/**
	 * The result being built.
	 *
	 * @var array
	 */
	private array $results;

	/**
	 * Clock and memory readings taken when the run started, handed in by finish().
	 *
	 * @var array{time: float, memory: int, peak: int}
	 */
	private array $start = ['time' => 0.0, 'memory' => 0, 'peak' => 0];

	/**
	 * Constructor.
	 *
	 * @param AppSettingsInterface $settings     Settings service, for formatting byte counts.
	 * @param LoggerInterface      $logger       Logger.
	 * @param array{mode: string, max_objects: int, batch_size: int, collect_errors: bool} $config The run's configuration.
	 * @param int                  $totalObjects How many objects the run covers.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function __construct(
		private readonly AppSettingsInterface $settings,
		private readonly LoggerInterface $logger,
		private readonly array $config,
		int $totalObjects,
	) {
		$this->results = $this->initialResults(totalObjects: $totalObjects);
	}//end __construct()

	/**
	 * Record how many batches the run has.
	 *
	 * @param int $count The number of batches.
	 *
	 * @return void
	 */
	public function setBatchCount(int $count): void {
		$this->results['stats']['batches_processed'] = $count;
	}//end setBatchCount()

	/**
	 * One of the running counts.
	 *
	 * @param string $key The stats key, such as processed_objects or batches_processed.
	 *
	 * @return mixed The value.
	 */
	public function stat(string $key): mixed {
		return $this->results['stats'][$key];
	}//end stat()

	/**
	 * Add the duration, memory use and outcome, log the completion and return the result.
	 *
	 * The start readings come in here rather than through the constructor: this is the
	 * only step that reads them.
	 *
	 * @param array{time: float, memory: int, peak: int} $start Clock and memory readings taken when the run started.
	 *
	 * @return array Mass validation results.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-mass-validation-must-orchestrate-batch-jobs-over-all-objects-with-serial-or-parallel-processing
	 */
	public function finish(array $start): array {
		$this->start = $start;
		$this->recordMetrics();
		$this->recordOutcome();
		return $this->results;
	}//end finish()

	/**
	 * Add one batch's counts and errors to the result.
	 *
	 * @param array $batch The batch counts and errors.
	 *
	 * @return void
	 */
	public function addBatch(array $batch): void {
		$this->results['stats']['processed_objects'] += $batch['processed'];
		$this->results['stats']['successful_saves'] += $batch['successful'];
		$this->results['stats']['failed_saves'] += $batch['failed'];
		$this->results['errors'] = array_merge($this->results['errors'], $batch['errors']);
	}//end addBatch()

	/**
	 * The result before any batch ran.
	 *
	 * @param int $totalObjects Number of objects to validate.
	 *
	 * @return array The initial result.
	 */
	private function initialResults(int $totalObjects): array {
		return [
			'success' => true,
			'message' => 'Mass validation completed successfully',
			'stats' => $this->initialStats(totalObjects: $totalObjects),
			'errors' => [],
			'batches_processed' => 0,
			'timestamp' => date('c'),
			'config_used' => $this->config,
		];
	}//end initialResults()

	/**
	 * The statistics before any batch ran.
	 *
	 * @param int $totalObjects Number of objects to validate.
	 *
	 * @return array<string, int> The initial statistics.
	 */
	private function initialStats(int $totalObjects): array {
		return [
			'total_objects' => $totalObjects,
			'processed_objects' => 0,
			'successful_saves' => 0,
			'failed_saves' => 0,
			'duration_seconds' => 0,
			'batches_processed' => 0,
			'objects_per_second' => 0,
		];
	}//end initialStats()

	/**
	 * Record duration, throughput and memory use.
	 *
	 * @return void
	 */
	private function recordMetrics(): void {
		$endMemory = memory_get_usage(true);
		$peakMemory = max($this->start['peak'], memory_get_peak_usage(true));
		$duration = round(microtime(true) - $this->start['time'], 2);

		$this->results['stats']['duration_seconds'] = $duration;
		if ($duration > 0) {
			$this->results['stats']['objects_per_second'] = round($this->results['stats']['processed_objects'] / $duration, 2);
		}

		$this->results['memory_usage'] = $this->memoryUsage(endMemory: $endMemory, peakMemory: $peakMemory);
	}//end recordMetrics()

	/**
	 * The memory use of the run, raw and formatted.
	 *
	 * @param int $endMemory  Memory in use at the end of the run.
	 * @param int $peakMemory Peak memory use of the run.
	 *
	 * @return array The memory_usage entry of the result.
	 */
	private function memoryUsage(int $endMemory, int $peakMemory): array {
		$peakPercentage = round(((float)$peakMemory / (1024.0 * 1024.0 * 1024.0)) * 100.0, 1);
		return [
			'start_memory' => $this->start['memory'],
			'end_memory' => $endMemory,
			'peak_memory' => $peakMemory,
			'memory_used' => $endMemory - $this->start['memory'],
			'peak_percentage' => $peakPercentage,
			'formatted' => [
				'actual_used' => $this->settings->formatBytes(bytes: $endMemory - $this->start['memory']),
				'peak_usage' => $this->settings->formatBytes(bytes: $peakMemory),
				'peak_percentage' => (string) $peakPercentage . '%',
			],
		];
	}//end memoryUsage()

	/**
	 * Set success and message from the failures, and log the completed run.
	 *
	 * @return void
	 */
	private function recordOutcome(): void {
		$stats = $this->results['stats'];
		if ($stats['failed_saves'] > 0) {
			$this->results['success'] = $this->config['collect_errors'] === true && $stats['successful_saves'] > 0;
			$this->results['message'] = $this->failureMessage(stats: $stats);
		}

		$this->logCompleted(stats: $stats);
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
