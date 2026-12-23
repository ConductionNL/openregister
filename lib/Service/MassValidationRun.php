<?php

/**
 * OpenRegister Mass Validation Run
 *
 * One run of mass validation: re-save objects batch by batch and report the outcome.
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

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Re-saves objects in batches, serially or in chunks of batches, and collects the counts,
 * errors, timings and memory use of the run in the shape SettingsService::massValidate()
 * returns. Reading and re-saving is {@see MassValidationResave}; the counts and the
 * outcome are {@see MassValidationOutcome}.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 */
final class MassValidationRun {

	/**
	 * Number of batches handled per chunk in parallel mode.
	 */
	private const PARALLEL_BATCHES = 4;

	/**
	 * The run's configuration: mode, max_objects, batch_size and collect_errors.
	 *
	 * @var array{mode: string, max_objects: int, batch_size: int, collect_errors: bool}
	 */
	private array $config;

	/**
	 * Clock and memory readings taken when the run started.
	 *
	 * @var array{time: float, memory: int, peak: int}
	 */
	private array $start;

	/**
	 * Reads and re-saves this run's objects.
	 *
	 * @var MassValidationResave
	 */
	private MassValidationResave $resave;

	/**
	 * Collects this run's counts and outcome.
	 *
	 * @var MassValidationOutcome
	 */
	private MassValidationOutcome $outcome;

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface          $objectMapper Mapper that counts and reads the objects.
	 * @param AppSettingsInterface $settings     Settings service, for formatting byte counts.
	 * @param LoggerInterface      $logger       Logger.
	 * @param ContainerInterface   $container    Container that provides the ObjectService at save time.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function __construct(
		private readonly MagicMapperInterface $objectMapper,
		private readonly AppSettingsInterface $settings,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Run mass validation.
	 *
	 * @param array{mode: string, max_objects: int, batch_size: int, collect_errors: bool} $config Validated configuration.
	 *
	 * @return array Mass validation results.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function run(array $config): array {
		$this->start  = $this->readClock();
		$this->config = $config;
		$this->resave = new MassValidationResave(
			objectMapper: $this->objectMapper,
			logger: $this->logger,
			container: $this->container,
			config: $config
		);

		$totalObjects = $this->resave->countObjects();
		$this->logStart(totalObjects: $totalObjects);
		$this->outcome = new MassValidationOutcome(
			settings: $this->settings,
			logger: $this->logger,
			config: $config,
			start: $this->start,
			totalObjects: $totalObjects
		);
		$batchJobs     = $this->createBatchJobs(totalObjects: $totalObjects, batchSize: $config['batch_size']);
		$this->outcome->setBatchCount(count: count($batchJobs));
		$this->logBatchJobsCreated(batchCount: count($batchJobs));

		$this->processJobs(batchJobs: $batchJobs);

		return $this->outcome->finish();
	}//end run()

	/**
	 * Clock and memory readings at this moment.
	 *
	 * @return array{time: float, memory: int, peak: int}
	 */
	private function readClock(): array {
		return [
			'time' => microtime(true),
			'memory' => memory_get_usage(true),
			'peak' => memory_get_peak_usage(true),
		];
	}//end readClock()

	/**
	 * Log the start of the run.
	 *
	 * @param int $totalObjects Number of objects to validate.
	 *
	 * @return void
	 */
	private function logStart(int $totalObjects): void {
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
	}//end logStart()

	/**
	 * Log how many batch jobs the run will process.
	 *
	 * @param int $batchCount Number of batch jobs.
	 *
	 * @return void
	 */
	private function logBatchJobsCreated(int $batchCount): void {
		$this->logger->info(
			message: '[SettingsService] 📋 BATCH JOBS CREATED',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'totalBatches' => $batchCount,
				'estimatedDuration' => (string) round(($batchCount * 2)) . 's',
			]
		);
	}//end logBatchJobsCreated()

	/**
	 * Split the objects into batch jobs of at most batchSize objects.
	 *
	 * @param int $totalObjects Number of objects.
	 * @param int $batchSize    Objects per batch.
	 *
	 * @return array<int, array{batchNumber: int, offset: int, limit: int}> The batch jobs.
	 */
	private function createBatchJobs(int $totalObjects, int $batchSize): array {
		$batchJobs = [];
		$offset = 0;
		$batchNumber = 0;

		while ($offset < $totalObjects) {
			$currentBatchSize = min($batchSize, $totalObjects - $offset);
			$batchJobs[] = [
				'batchNumber' => ++$batchNumber,
				'offset' => $offset,
				'limit' => $currentBatchSize,
			];
			$offset += $currentBatchSize;
		}

		return $batchJobs;
	}//end createBatchJobs()

	/**
	 * Run the batch jobs in the configured mode.
	 *
	 * @param array $batchJobs The batch jobs.
	 *
	 * @return void
	 */
	private function processJobs(array $batchJobs): void {
		if ($this->config['mode'] === 'parallel') {
			$this->processJobsParallel(batchJobs: $batchJobs);
			return;
		}

		$this->processJobsSerial(batchJobs: $batchJobs);
	}//end processJobs()

	/**
	 * Run the batch jobs one after the other, logging progress per batch.
	 *
	 * @param array $batchJobs The batch jobs.
	 *
	 * @return void
	 */
	private function processJobsSerial(array $batchJobs): void {
		foreach ($batchJobs as $job) {
			$batch = $this->resave->saveBatch(job: $job);
			$this->outcome->addBatch(batch: $batch);
			$this->logProgress(job: $job, batch: $batch);
			if ($job['batchNumber'] % 10 === 0) {
				$this->cleanupMemory();
			}
		}
	}//end processJobsSerial()

	/**
	 * Log the progress after one serial batch.
	 *
	 * @param array $job   The batch job.
	 * @param array $batch The batch counts.
	 *
	 * @return void
	 */
	private function logProgress(array $job, array $batch): void {
		$this->logger->info(
			message: '[SettingsService] 📈 MASS VALIDATION PROGRESS',
			context: array_merge(
				['file' => __FILE__, 'line' => __LINE__],
				$this->progressContext(job: $job, batch: $batch)
			)
		);
	}//end logProgress()

	/**
	 * The progress figures logged after one serial batch.
	 *
	 * The run's batch count was recorded before any batch ran.
	 *
	 * @param array $job   The batch job.
	 * @param array $batch The batch counts.
	 *
	 * @return array<string, mixed> The log context, without file and line.
	 */
	private function progressContext(array $job, array $batch): array {
		return [
			'batchNumber' => $job['batchNumber'],
			'totalBatches' => $this->outcome->stat(key: 'batches_processed'),
			'processed' => $batch['processed'],
			'successful' => $batch['successful'],
			'failed' => $batch['failed'],
			'batchDuration' => (string) round($batch['duration'] * 1000) . 'ms',
			'objectsPerSecond' => $this->objectsPerSecond(batch: $batch),
			'totalProcessed' => $this->outcome->stat(key: 'processed_objects'),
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
	private function cleanupMemory(): void {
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
	 * Run the batch jobs in chunks of PARALLEL_BATCHES, logging progress per chunk.
	 *
	 * @param array $batchJobs The batch jobs.
	 *
	 * @return void
	 */
	private function processJobsParallel(array $batchJobs): void {
		$batchChunks = array_chunk($batchJobs, self::PARALLEL_BATCHES);
		foreach ($batchChunks as $chunkIndex => $chunk) {
			$this->logChunkStart(chunkIndex: $chunkIndex, batchChunks: $batchChunks);
			$chunkStartTime = microtime(true);
			$chunkResults = $this->saveChunk(chunk: $chunk);
			$this->logChunkDone(result: new ValidationChunkResult(index: $chunkIndex, startedAt: $chunkStartTime, batches: $chunkResults));
			gc_collect_cycles();
		}
	}//end processJobsParallel()

	/**
	 * Re-save every batch of a chunk, then add the batches to the result.
	 *
	 * @param array $chunk The batch jobs of the chunk.
	 *
	 * @return list<array> The batch counts, in job order.
	 */
	private function saveChunk(array $chunk): array {
		$chunkResults = [];
		foreach ($chunk as $job) {
			$chunkResults[] = $this->resave->saveBatch(job: $job);
		}

		foreach ($chunkResults as $batch) {
			$this->outcome->addBatch(batch: $batch);
		}

		return $chunkResults;
	}//end saveChunk()

	/**
	 * Log the start of a parallel chunk.
	 *
	 * @param int         $chunkIndex  Zero-based chunk index.
	 * @param list<array> $batchChunks All chunks of batch jobs.
	 *
	 * @return void
	 */
	private function logChunkStart(int $chunkIndex, array $batchChunks): void {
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
	}//end logChunkStart()

	/**
	 * Log the end of a parallel chunk.
	 *
	 * @param ValidationChunkResult $result The chunk: its index, start time and batch counts.
	 *
	 * @return void
	 */
	private function logChunkDone(ValidationChunkResult $result): void {
		$this->logger->info(
			message: '[SettingsService] ✅ COMPLETED PARALLEL CHUNK',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunkIndex' => $result->index + 1,
				'chunkTime' => (string) round((microtime(true) - $result->startedAt) * 1000.0, 2) . 'ms',
				'objectsProcessed' => array_sum(array_column($result->batches, 'processed')),
				'totalProcessed' => $this->outcome->stat(key: 'processed_objects'),
			]
		);
	}//end logChunkDone()
}//end class
