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

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableScanInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Re-saves objects in batches, serially or in chunks of batches, and collects the counts,
 * errors, timings and memory use of the run in the shape SettingsService::massValidate()
 * returns. The log lines are {@see MassValidationLog}; the counts and the outcome are
 * {@see MassValidationOutcome}.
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
	 * The service that re-saves objects, resolved on the first save.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * Every magic table as its search query and object count, read on first use.
	 *
	 * @var list<array{query: array, count: int}>|null
	 */
	private ?array $tables = null;

	/**
	 * Logs the run's start, progress and chunks.
	 *
	 * @var MassValidationLog
	 */
	private MassValidationLog $log;

	/**
	 * Collects this run's counts and outcome.
	 *
	 * @var MassValidationOutcome
	 */
	private MassValidationOutcome $outcome;

	/**
	 * Constructor.
	 *
	 * @param ObjectTableScanInterface $objectMapper Mapper that counts and reads the objects.
	 * @param AppSettingsInterface     $settings     Settings service, for formatting byte counts.
	 * @param LoggerInterface          $logger       Logger.
	 * @param ContainerInterface       $container    Container that provides the ObjectService at save time.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function __construct(
		private readonly ObjectTableScanInterface $objectMapper,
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
		$this->log    = new MassValidationLog(logger: $this->logger, config: $config);

		$totalObjects = $this->countObjects();
		$this->log->start(totalObjects: $totalObjects);
		$this->outcome = $this->newOutcome(totalObjects: $totalObjects);
		$batchJobs     = $this->createBatchJobs(totalObjects: $totalObjects, batchSize: $config['batch_size']);
		$this->outcome->setBatchCount(count: count($batchJobs));
		$this->log->batchJobsCreated(batchCount: count($batchJobs));

		$this->processJobs(batchJobs: $batchJobs);

		return $this->outcome->finish(start: $this->start);
	}//end run()

	/**
	 * The outcome this run reports into, for the configuration already read.
	 *
	 * @param int $totalObjects The number of objects the run covers.
	 *
	 * @return MassValidationOutcome The outcome.
	 */
	private function newOutcome(int $totalObjects): MassValidationOutcome {
		return new MassValidationOutcome(
			settings: $this->settings,
			logger: $this->logger,
			config: $this->config,
			totalObjects: $totalObjects
		);
	}//end newOutcome()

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
			$batch = $this->saveBatch(job: $job);
			$this->outcome->addBatch(batch: $batch);
			$this->log->progress(batch: (['batchNumber' => $job['batchNumber']] + $batch), totals: $this->totals());
			if ($job['batchNumber'] % 10 === 0) {
				$this->log->cleanupMemory();
			}
		}
	}//end processJobsSerial()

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
			$this->log->chunkStart(chunkIndex: $chunkIndex, batchChunks: $batchChunks);
			$chunkStartTime = microtime(true);
			$chunkResults = $this->saveChunk(chunk: $chunk);
			$this->log->chunkDone(
				result: new ValidationChunkResult(index: $chunkIndex, startedAt: $chunkStartTime, batches: $chunkResults),
				totalProcessed: $this->outcome->stat(key: 'processed_objects')
			);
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
			$chunkResults[] = $this->saveBatch(job: $job);
		}

		foreach ($chunkResults as $batch) {
			$this->outcome->addBatch(batch: $batch);
		}

		return $chunkResults;
	}//end saveChunk()

	/**
	 * Number of objects to validate: all objects, capped by max_objects when set.
	 *
	 * @return int The object count.
	 */
	private function countObjects(): int {
		$totalObjects = array_sum(array_column($this->tables(), 'count'));

		$maxObjects = $this->config['max_objects'];
		if ($maxObjects > 0 && $maxObjects < $totalObjects) {
			return $maxObjects;
		}

		return $totalObjects;
	}//end countObjects()

	/**
	 * Re-save the objects of one batch job.
	 *
	 * Without collect_errors the batch stops at its first failure. Serial runs log each failure.
	 *
	 * @param array $job The batch job.
	 *
	 * @return array{processed: int, successful: int, failed: int, errors: list<array>, duration: float}
	 */
	private function saveBatch(array $job): array {
		$batchStartTime = microtime(true);
		$objects = $this->objectsAt(offset: $job['offset'], limit: $job['limit']);

		$batch = $this->resaveAll(objects: $objects);
		$batch['failed'] = count($batch['errors']);
		$batch['duration'] = microtime(true) - $batchStartTime;
		return $batch;
	}//end saveBatch()

	/**
	 * Every magic table, as the query that names its register and schema and its object count.
	 *
	 * Objects live in one table per register and schema; a search or count that
	 * names neither answers nothing, so the run walks the tables.
	 *
	 * @return list<array{query: array, count: int}>
	 */
	private function tables(): array {
		if ($this->tables !== null) {
			return $this->tables;
		}

		$this->tables = [];
		foreach ($this->objectMapper->getAllRegisterSchemaPairs() as $pair) {
			$this->tables[] = $this->tableFor(pair: $pair);
		}

		return $this->tables;
	}//end tables()

	/**
	 * The unscoped query for one register/schema table and its object count.
	 *
	 * @param array<string, mixed> $pair The register and schema ids.
	 *
	 * @return array{query: array<string, mixed>, count: int} The table.
	 */
	private function tableFor(array $pair): array {
		$query = [
			'@self' => ['register' => (int)$pair['registerId'], 'schema' => (int)$pair['schemaId']],
			'_rbac' => false,
			'_multitenancy' => false,
		];
		$count = $this->objectMapper->countSearchObjects(query: $query, _activeOrgUuid: null, _rbac: false, _multitenancy: false);

		return ['query' => $query, 'count' => $count];
	}//end tableFor()

	/**
	 * The objects at a run-wide offset, read table by table in the order of tables().
	 *
	 * @param int $offset The run-wide offset.
	 * @param int $limit  The number of objects.
	 *
	 * @return list<ObjectEntity>
	 */
	private function objectsAt(int $offset, int $limit): array {
		$objects = [];
		foreach ($this->tables() as $table) {
			// Once the limit is spent the remaining tables are passed over
			// without a query.
			if ($limit <= 0 || $offset >= $table['count']) {
				$offset -= $table['count'];
				continue;
			}

			$objects = array_merge($objects, $this->pageOf(query: $table['query'], window: ['_limit' => $limit, '_offset' => $offset]));
			$limit  -= min($limit, $table['count'] - $offset);
			$offset = 0;
		}//end foreach

		return $objects;
	}//end objectsAt()

	/**
	 * One page of one table, read without RBAC or multitenancy.
	 *
	 * @param array                              $query  The table's query.
	 * @param array{_limit: int, _offset: int}   $window The page's limit and offset within the table.
	 *
	 * @return list<ObjectEntity> The page; empty when the mapper returns no list.
	 */
	private function pageOf(array $query, array $window): array {
		$page = $this->objectMapper->searchObjects(
			query: $query + $window,
			_activeOrgUuid: null,
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($page) === true) {
			return $page;
		}

		return [];
	}//end pageOf()

	/**
	 * Re-save objects in order, stopping at the first failure unless collect_errors is set.
	 *
	 * @param iterable<ObjectEntity> $objects The objects.
	 *
	 * @return array{processed: int, successful: int, failed: int, errors: list<array>} The counts.
	 */
	private function resaveAll(iterable $objects): array {
		$batch = ['processed' => 0, 'successful' => 0, 'failed' => 0, 'errors' => []];
		foreach ($objects as $object) {
			$batch['processed']++;
			$error = $this->resave(object: $object);
			if ($error !== null) {
				$batch['errors'][] = $error;
				if ($this->config['collect_errors'] === false) {
					break;
				}
			}
		}

		// Every re-saved object either succeeded or left exactly one error entry.
		$batch['successful'] = ($batch['processed'] - count($batch['errors']));
		return $batch;
	}//end resaveAll()

	/**
	 * Re-save one object.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array|null The error entry, or null when the save succeeded.
	 */
	private function resave(ObjectEntity $object): ?array {
		try {
			// Re-saving triggers all business logic; saveObject() signals failure by throwing.
			$this->objectService()->saveObject(
				object: $object->getObject(),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
					uuid: $object->getUuid(),
					extend: []
				)
			);
			return null;
		} catch (Exception $e) {
			return $this->recordFailure(object: $object, error: $e);
		}
	}//end resave()

	/**
	 * The ObjectService, taken from the container on first use: SettingsService cannot
	 * receive it at construction because ObjectService depends on it.
	 *
	 * @return ObjectOperationsInterface The service that re-saves objects.
	 */
	private function objectService(): ObjectOperationsInterface {
		if ($this->objectService === null) {
			$this->objectService = $this->container->get(ObjectOperationsInterface::class);
		}

		return $this->objectService;
	}//end objectService()

	/**
	 * Describe a failed re-save, logging it in serial mode.
	 *
	 * @param ObjectEntity $object The object that failed.
	 * @param Exception    $error  The failure.
	 *
	 * @return array The error entry.
	 */
	private function recordFailure(ObjectEntity $object, Exception $error): array {
		$batchMode = 'parallel_optimized';
		if ($this->config['mode'] !== 'parallel') {
			$batchMode = 'serial_optimized';
			$this->logFailure(object: $object, error: $error);
		}

		return [
			'object_id' => $object->getUuid(),
			'object_name' => $object->getName() ?? $object->getUuid(),
			'register' => $object->getRegister(),
			'schema' => $object->getSchema(),
			'error' => $error->getMessage(),
			'batch_mode' => $batchMode,
		];
	}//end recordFailure()

	/**
	 * Log a failed re-save.
	 *
	 * @param ObjectEntity $object The object that failed.
	 * @param Exception    $error  The failure.
	 *
	 * @return void
	 */
	private function logFailure(ObjectEntity $object, Exception $error): void {
		$this->logger->error(
			message: "[SettingsService] Mass validation failed for object {$object->getUuid()}: {$error->getMessage()}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logFailure()

	/**
	 * The batch count and the objects processed so far, for the progress log.
	 *
	 * @return array{batches: int, processed: int}
	 */
	private function totals(): array {
		return [
			'batches' => $this->outcome->stat(key: 'batches_processed'),
			'processed' => $this->outcome->stat(key: 'processed_objects'),
		];
	}//end totals()
}//end class
