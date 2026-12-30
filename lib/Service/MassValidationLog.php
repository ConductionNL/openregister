<?php

/**
 * OpenRegister Mass Validation Log
 *
 * The log lines of one mass validation run: its start, the batches created, the
 * progress per batch, the parallel chunks and the memory cleanups.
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

use Psr\Log\LoggerInterface;

/**
 * Logs the start, batches, progress and chunks of a {@see MassValidationRun}.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 *
 * @phpstan-type BatchProgress array{batchNumber: int, processed: int, successful: int, failed: int, duration: float}
 */
final class MassValidationLog {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 * @param array{mode: string, max_objects: int, batch_size: int, collect_errors: bool} $config The run's configuration.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly array $config,
	) {
	}//end __construct()

	/**
	 * Log the start of the run.
	 *
	 * @param int $totalObjects Number of objects to validate.
	 *
	 * @return void
	 */
	public function start(int $totalObjects): void {
		$this->logger->info(
			message: '[SettingsService] 🚀 STARTING MASS VALIDATION',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'totalObjects' => $totalObjects,
				'batchSize' => $this->config['batch_size'],
				'mode' => $this->config['mode'],
				'collectErrors' => $this->config['collect_errors'],
			]
		);
	}//end start()

	/**
	 * Log how many batch jobs the run will process.
	 *
	 * @param int $batchCount Number of batch jobs.
	 *
	 * @return void
	 */
	public function batchJobsCreated(int $batchCount): void {
		$this->logger->info(
			message: '[SettingsService] 📋 BATCH JOBS CREATED',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'totalBatches' => $batchCount,
				'estimatedDuration' => (string) round(($batchCount * 2)) . 's',
			]
		);
	}//end batchJobsCreated()

	/**
	 * Log the progress after one serial batch.
	 *
	 * @param array $batch  The batch: its job's number, its counts and its duration.
	 * @param array $totals The batch count and the objects processed so far.
	 *
	 * @phpstan-param BatchProgress                       $batch
	 * @phpstan-param array{batches: int, processed: int} $totals
	 *
	 * @return void
	 */
	public function progress(array $batch, array $totals): void {
		$this->logger->info(
			message: '[SettingsService] 📈 MASS VALIDATION PROGRESS',
			context: array_merge(
				['file' => __FILE__, 'line' => __LINE__],
				$this->progressContext(batch: $batch, totals: $totals)
			)
		);
	}//end progress()

	/**
	 * The progress figures logged after one serial batch.
	 *
	 * The run's batch count was recorded before any batch ran.
	 *
	 * @param array $batch  The batch: its job's number, its counts and its duration.
	 * @param array $totals The batch count and the objects processed so far.
	 *
	 * @phpstan-param BatchProgress                       $batch
	 * @phpstan-param array{batches: int, processed: int} $totals
	 *
	 * @return array<string, mixed> The log context, without file and line.
	 */
	private function progressContext(array $batch, array $totals): array {
		return [
			'batchNumber' => $batch['batchNumber'],
			'totalBatches' => $totals['batches'],
			'processed' => $batch['processed'],
			'successful' => $batch['successful'],
			'failed' => $batch['failed'],
			'batchDuration' => (string) round($batch['duration'] * 1000.0) . 'ms',
			'objectsPerSecond' => $this->objectsPerSecond(batch: $batch),
			'totalProcessed' => $totals['processed'],
		];
	}//end progressContext()

	/**
	 * The throughput of one batch, or 0 when it took no measurable time.
	 *
	 * @param array $batch The batch counts and duration.
	 *
	 * @return float|int Objects per second.
	 */
	private function objectsPerSecond(array $batch): float|int {
		if ($batch['duration'] > 0) {
			return round($batch['processed'] / $batch['duration'], 2);
		}

		return 0;
	}//end objectsPerSecond()

	/**
	 * Log memory use and collect garbage cycles.
	 *
	 * @return void
	 */
	public function cleanupMemory(): void {
		$this->logger->debug(
			message: '[SettingsService] 🧹 MEMORY CLEANUP',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'memoryUsage' => (string) round((float)memory_get_usage() / 1024.0 / 1024.0, 2) . 'MB',
				'peakMemory' => (string) round((float)memory_get_peak_usage() / 1024.0 / 1024.0, 2) . 'MB',
			]
		);
		gc_collect_cycles();
	}//end cleanupMemory()

	/**
	 * Log the start of a parallel chunk.
	 *
	 * @param int         $chunkIndex  Zero-based chunk index.
	 * @param list<array> $batchChunks All chunks of batch jobs.
	 *
	 * @return void
	 */
	public function chunkStart(int $chunkIndex, array $batchChunks): void {
		$this->logger->info(
			message: '[SettingsService] 🔄 PROCESSING PARALLEL CHUNK',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunkIndex' => $chunkIndex + 1,
				'totalChunks' => count($batchChunks),
				'batchesInChunk' => count($batchChunks[$chunkIndex]),
			]
		);
	}//end chunkStart()

	/**
	 * Log the end of a parallel chunk.
	 *
	 * @param ValidationChunkResult $result The chunk: its index, start time and batch counts.
	 * @param int                   $totalProcessed The objects processed so far.
	 *
	 * @return void
	 */
	public function chunkDone(ValidationChunkResult $result, int $totalProcessed): void {
		$this->logger->info(
			message: '[SettingsService] ✅ COMPLETED PARALLEL CHUNK',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunkIndex' => $result->index + 1,
				'chunkTime' => (string) round((microtime(true) - $result->startedAt) * 1000.0, 2) . 'ms',
				'objectsProcessed' => array_sum(array_column($result->batches, 'processed')),
				'totalProcessed' => $totalProcessed,
			]
		);
	}//end chunkDone()
}//end class
