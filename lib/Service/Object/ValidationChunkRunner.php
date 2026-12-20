<?php

/**
 * ValidationChunkRunner
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service\Object;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Bulk-saves a schema revalidation run chunk by chunk.
 *
 * Split out of ValidationHandler, which plans the run (load, limit/offset, chunk size);
 * this class walks the planned chunks, bulk-saves each through the run's save callback,
 * logs progress and adds up the counts.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ValidationChunkRunner {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for chunk progress.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Process all validation chunks and return aggregated totals.
	 *
	 * Memory is collected after every chunk.
	 *
	 * @param array         $allObjects All objects to process.
	 * @param ValidationRun $run        The run.
	 *
	 * @return array{processed: int, updated: int, failed: int} Aggregated totals.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function processAllChunks(array $allObjects, ValidationRun $run): array {
		$totals = ['processed' => 0, 'updated' => 0, 'failed' => 0];

		for ($chunkOffset = 0; $chunkOffset < $run->objectsToProcess; $chunkOffset += $run->chunkSize) {
			$objectsChunk = array_slice($allObjects, $chunkOffset, $run->chunkSize);
			$chunkResult = $this->processValidationChunk(
				chunk: new ValidationChunk(objects: $objectsChunk, offset: $chunkOffset),
				run: $run
			);

			$totals = self::addCounts(totals: $totals, counts: $chunkResult);

			unset($objectsChunk);
			gc_collect_cycles();
		}

		return $totals;
	}//end processAllChunks()

	/**
	 * The running totals with one chunk's counts added.
	 *
	 * @param array{processed: int, updated: int, failed: int} $totals The totals so far.
	 * @param array{processed: int, updated: int, failed: int} $counts The chunk's counts.
	 *
	 * @return array{processed: int, updated: int, failed: int}
	 */
	private static function addCounts(array $totals, array $counts): array {
		foreach (['processed', 'updated', 'failed'] as $key) {
			$totals[$key] += $counts[$key];
		}

		return $totals;
	}//end addCounts()

	/**
	 * Bulk-save one chunk with validation and enrichment, and count the outcome.
	 *
	 * A failing chunk counts all its objects as failed, and the run continues.
	 *
	 * @param ValidationChunk $chunk The chunk.
	 * @param ValidationRun   $run   The run.
	 *
	 * @return array{processed: int, updated: int, failed: int} Chunk processing results.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function processValidationChunk(ValidationChunk $chunk, ValidationRun $run): array {
		$objectsData = $this->convertChunkToArrays(objectsChunk: $chunk->objects);
		$context = $this->chunkLogContext(chunk: $chunk, run: $run);
		$started = $this->chunkStartDetails(chunk: $chunk, run: $run);
		$this->logger->info(message: '[ValidationHandler] Processing validation chunk', context: $context + $started);

		try {
			$counts = $this->bulkSaveCounts(objectsData: $objectsData, run: $run);
			$done = $this->chunkDoneDetails(counts: $counts, run: $run);
			$this->logger->info(message: '[ValidationHandler] Chunk validation completed', context: $context + $done);
			return $counts;
		} catch (\Exception $e) {
			return $this->chunkFailed(chunk: $chunk, context: $context, error: $e);
		}
	}//end processValidationChunk()

	/**
	 * Log a failed chunk and count all its objects as failed.
	 *
	 * @param ValidationChunk      $chunk   The chunk.
	 * @param array<string, mixed> $context The chunk's log context.
	 * @param \Exception           $error   The failure.
	 *
	 * @return array{processed: int, updated: int, failed: int}
	 */
	private function chunkFailed(ValidationChunk $chunk, array $context, \Exception $error): array {
		$this->logger->error(
			message: '[ValidationHandler] Chunk validation failed',
			context: $context + ['chunkOffset' => $chunk->offset, 'error' => $error->getMessage()]
		);

		return ['processed' => 0, 'updated' => 0, 'failed' => count($chunk->objects)];
	}//end chunkFailed()

	/**
	 * The log context every line about one chunk starts with.
	 *
	 * @param ValidationChunk $chunk The chunk.
	 * @param ValidationRun   $run   The run.
	 *
	 * @return array{file: string, line: int, schema_id: int, chunk: string}
	 */
	private function chunkLogContext(ValidationChunk $chunk, ValidationRun $run): array {
		return ['file' => __FILE__, 'line' => __LINE__, 'schema_id' => $run->schemaId, 'chunk' => $run->chunkLabel(chunkOffset: $chunk->offset)];
	}//end chunkLogContext()

	/**
	 * Size, progress and memory logged when a chunk starts.
	 *
	 * Only called from the chunk loop, so there is always at least one object to process.
	 *
	 * @param ValidationChunk $chunk The chunk.
	 * @param ValidationRun   $run   The run.
	 *
	 * @return array{chunk_size: int, progress_pct: float, memory_usage: string}
	 */
	private function chunkStartDetails(ValidationChunk $chunk, ValidationRun $run): array {
		return [
			'chunk_size' => count($chunk->objects),
			'progress_pct' => round(((float) $chunk->offset / (float) $run->objectsToProcess) * 100.0, 1),
			'memory_usage' => (string) round((float)memory_get_usage(true) / 1024.0 / 1024.0) . ' MB',
		];
	}//end chunkStartDetails()

	/**
	 * Bulk-save one chunk and count it: processed objects, saved plus updated, failed.
	 *
	 * @param array         $objectsData The chunk's object data.
	 * @param ValidationRun $run         The run.
	 *
	 * @return array{processed: int, updated: int, failed: int}
	 */
	private function bulkSaveCounts(array $objectsData, ValidationRun $run): array {
		$statistics = ($this->bulkSave(objectsData: $objectsData, run: $run)['statistics'] ?? []);

		return [
			'processed' => count($objectsData),
			'updated' => ($statistics['saved'] ?? 0) + ($statistics['updated'] ?? 0),
			'failed' => $statistics['failed'] ?? $statistics['invalid'] ?? 0,
		];
	}//end bulkSaveCounts()

	/**
	 * Counts, overall progress and memory logged when a chunk is done.
	 *
	 * @param array{processed: int, updated: int, failed: int} $counts The chunk's counts.
	 * @param ValidationRun                                    $run    The run.
	 *
	 * @return array<string, int|string>
	 */
	private function chunkDoneDetails(array $counts, ValidationRun $run): array {
		return [
			'chunk_processed' => $counts['processed'],
			'chunk_updated' => $counts['updated'],
			'chunk_failed' => $counts['failed'],
			'total_progress' => $counts['processed'] . '/' . $run->objectsToProcess,
			'memory_after' => (string) round((float)memory_get_usage(true) / 1024.0 / 1024.0) . ' MB',
		];
	}//end chunkDoneDetails()

	/**
	 * Hand one chunk to the bulk save of the run's save callback, without RBAC, multitenancy or events.
	 *
	 * @param array<int, mixed> $objectsData The chunk as arrays.
	 * @param ValidationRun     $run         The run.
	 *
	 * @return mixed The bulk save result.
	 *
	 * @throws Exception When the callback's object has no bulk save.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function bulkSave(array $objectsData, ValidationRun $run): mixed {
		$objectService = $run->saveCallback[0] ?? null;
		if ($objectService === null || method_exists($objectService, 'saveObjects') === false) {
			throw new Exception('Cannot access bulk save method');
		}

		return $objectService->saveObjects(
			objects: $objectsData,
			options: self::bulkSaveOptions(run: $run),
			_rbac: false,
			_multitenancy: false
		);
	}//end bulkSave()

	/**
	 * The bulk save options of a run: validation and enrichment update metadata like _name;
	 * events are off for performance.
	 *
	 * @param ValidationRun $run The run.
	 *
	 * @return BulkSaveOptions
	 */
	private static function bulkSaveOptions(ValidationRun $run): BulkSaveOptions {
		return new BulkSaveOptions(
			defaults: new BulkBatchDefaults(register: $run->registerId, schema: $run->schemaId),
			validation: true,
			events: false
		);
	}//end bulkSaveOptions()

	/**
	 * Convert a chunk of objects to plain arrays for bulk processing.
	 *
	 * Handles both magic table arrays (already arrays) and ObjectEntity instances.
	 *
	 * @param array $objectsChunk The chunk of objects to convert.
	 *
	 * @return array Array of object data arrays.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function convertChunkToArrays(array $objectsChunk): array {
		$objectsData = [];
		foreach ($objectsChunk as $object) {
			if (is_array($object) === true) {
				$objectsData[] = $object;
				continue;
			}

			$objectsData[] = $object->getObject();
		}

		return $objectsData;
	}//end convertChunkToArrays()
}//end class
