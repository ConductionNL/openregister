<?php

/**
 * OpenRegister harvest batch records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordInputs;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use Psr\Log\LoggerInterface;

/**
 * The sync records of a batch harvest: one FETCHED record per gathered item,
 * one FETCH_ERROR record per item the fetcher reported an error for (keeping
 * the previous record's data), and the summary's error list.
 *
 * Moved out of HarvestPipelineService unchanged.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class HarvestBatchRecords {
	/**
	 * Use the sync record table and the log.
	 *
	 * @param SyncRecordMapperInterface $syncRecordMapper The sync records.
	 * @param LoggerInterface           $logger           Where a reported item error is logged.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		private readonly SyncRecordMapperInterface $syncRecordMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A fetched tracking record for every item the batch returned.
	 *
	 * @param HarvestRun   $harvest The run.
	 * @param HarvestBatch $batch   The batch.
	 *
	 * @return array<int, SyncRecord>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SyncRecordInputs is a stateless factory over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function fetched(HarvestRun $harvest, HarvestBatch $batch): array {
		$execution = SyncRecordInputs::execution(source: $harvest->source, executionId: $harvest->executionId);
		$fetched   = [];
		foreach ($batch->items as $externalId => $raw) {
			$record = $this->syncRecordMapper->createPending(execution: $execution, externalId: (string)$externalId);
			$record->setRawData($raw);
			$record->setAttempts(1);
			$this->syncRecordMapper->transitionStatus(record: $record, newStatus: SyncRecordStatus::FETCHED);
			$fetched[] = $record;
		}

		return $fetched;
	}//end fetched()

	/**
	 * Record every per-item error the batch names.
	 *
	 * @param HarvestRun   $harvest The run.
	 * @param HarvestBatch $batch   The batch.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function recordErrors(HarvestRun $harvest, HarvestBatch $batch): void {
		foreach ($batch->errorsById() as $externalId => $message) {
			$this->storeFetchError(record: $this->errorRecord(harvest: $harvest, externalId: $externalId), message: $message);
			$this->logger->warning(
				message: sprintf('[HarvestPipeline] Fetcher reported an error for %s: %s', $externalId, $message),
				context: ['source' => $harvest->source->getUuid(), 'execution' => $harvest->executionId]
			);
		}
	}//end recordErrors()

	/**
	 * Store a per-item error: the id keeps its last good data, under status fetch_error.
	 *
	 * The run's own record of the id copies rawData, contentHash, objectUuid and
	 * lastAppliedAt from the id's previous record (errorRecord), so the next run
	 * compares against the last good import and the linked object is left as it
	 * is. An id with no previous record gets a record with the error and no object.
	 *
	 * @param SyncRecord $record  The run's record for the errored id.
	 * @param string     $message The fetcher's message.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SyncRecordInputs is a stateless factory over its arguments; there is nothing to inject.
	 */
	private function storeFetchError(SyncRecord $record, string $message): void {
		$record->setAttempts(1);
		$this->syncRecordMapper->recordFailure(
			record: $record,
			failure: SyncRecordInputs::failure(status: SyncRecordStatus::FETCH_ERROR, message: $message)
		);
	}//end storeFetchError()

	/**
	 * The run's record for an errored id, carrying the id's last good data when it has a previous record.
	 *
	 * @param HarvestRun $harvest    The run.
	 * @param string     $externalId The errored id.
	 *
	 * @return SyncRecord
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SyncRecordInputs is a stateless factory over its arguments; there is nothing to inject.
	 */
	private function errorRecord(HarvestRun $harvest, string $externalId): SyncRecord {
		$previous = $this->syncRecordMapper->findByExternalId(sourceId: (int)$harvest->source->getId(), externalId: $externalId);
		$record   = $this->syncRecordMapper->createPending(
			execution: SyncRecordInputs::execution(source: $harvest->source, executionId: $harvest->executionId),
			externalId: $externalId
		);
		if ($previous !== null) {
			$record->setRawData($previous->getRawData());
			$record->setContentHash($previous->getContentHash());
			$record->setObjectUuid($previous->getObjectUuid());
			$record->setLastAppliedAt($previous->getLastAppliedAt());
		}

		return $record;
	}//end errorRecord()

	/**
	 * The batch's errors as the summary lists them, at most MAX_SUMMARY_ERRORS.
	 *
	 * @param HarvestBatch $batch The batch.
	 *
	 * @return list<array{externalId: string|null, message: string}> The errors.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function errorList(HarvestBatch $batch): array {
		$list = [];
		foreach (array_slice($batch->errors, 0, HarvestPipelineService::MAX_SUMMARY_ERRORS) as $error) {
			$externalId = ($error['externalId'] ?? null);
			if ($externalId !== null) {
				$externalId = (string)$externalId;
			}

			$list[] = ['externalId' => $externalId, 'message' => (string)($error['message'] ?? '')];
		}

		return $list;
	}//end errorList()
}//end class
