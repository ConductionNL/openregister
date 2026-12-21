<?php

/**
 * OpenRegister Harvest Batch Errors
 *
 * Records the per-item errors of a harvest run: fetch failures and the errors a batch fetcher names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordInputs;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records a harvest run's per-item errors as fetch_error records and lists them for the summary.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final class HarvestBatchErrors {

	/**
	 * The most per-item errors a run summary lists.
	 */
	public const MAX_SUMMARY_ERRORS = 100;

	/**
	 * Constructor.
	 *
	 * @param SyncRecordMapperInterface $records Per-record tracking persistence.
	 * @param LoggerInterface           $logger  Logger.
	 */
	public function __construct(
		private readonly SyncRecordMapperInterface $records,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record every per-item error the batch names.
	 *
	 * @param HarvestRun   $harvest The run.
	 * @param HarvestBatch $batch   The batch.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function recordBatchErrors(HarvestRun $harvest, HarvestBatch $batch): void {
		foreach ($batch->errorsById() as $externalId => $message) {
			$this->recordItemError(harvest: $harvest, externalId: (string)$externalId, message: $message);
		}
	}//end recordBatchErrors()

	/**
	 * Count a failed fetch as an attempt, record it as fetch_error, and say so.
	 *
	 * @param SyncRecord $record The record whose fetch failed.
	 * @param Throwable  $error  Why it failed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function markFetchFailed(SyncRecord $record, Throwable $error): void {
		$record->setAttempts((int)$record->getAttempts() + 1);
		$this->records->recordFailure(
			record: $record,
			failure: SyncRecordInputs::failure(status: SyncRecordStatus::FETCH_ERROR, message: $error->getMessage())
		);
		$this->logger->warning(
			message: sprintf('[HarvestPipeline] Fetch failed for %s: %s', $record->getExternalId(), $error->getMessage())
		);
	}//end markFetchFailed()

	/**
	 * The batch's errors as the summary lists them, at most MAX_SUMMARY_ERRORS.
	 *
	 * @param HarvestBatch $batch The batch.
	 *
	 * @return list<array{externalId: string|null, message: string}> The errors.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function errorList(HarvestBatch $batch): array {
		$list = [];
		foreach (array_slice($batch->errors, 0, self::MAX_SUMMARY_ERRORS) as $error) {
			$externalId = ($error['externalId'] ?? null);
			if ($externalId !== null) {
				$externalId = (string)$externalId;
			}

			$list[] = ['externalId' => $externalId, 'message' => (string)($error['message'] ?? '')];
		}

		return $list;
	}//end errorList()

	/**
	 * Record a per-item error: the id keeps its last good data, under status fetch_error.
	 *
	 * The run's own record of the id copies rawData, contentHash, objectUuid and
	 * lastAppliedAt from the id's previous record, so the next run compares
	 * against the last good import and the linked object is left as it is. An id
	 * with no previous record gets a record with the error and no object.
	 *
	 * @param HarvestRun $harvest    The run.
	 * @param string     $externalId The errored id.
	 * @param string     $message    The fetcher's message.
	 *
	 * @return void
	 */
	private function recordItemError(HarvestRun $harvest, string $externalId, string $message): void {
		$record = $this->errorRecord(harvest: $harvest, externalId: $externalId);
		$record->setAttempts(1);
		$this->records->recordFailure(
			record: $record,
			failure: SyncRecordInputs::failure(status: SyncRecordStatus::FETCH_ERROR, message: $message)
		);
		$this->logger->warning(
			message: sprintf('[HarvestPipeline] Fetcher reported an error for %s: %s', $externalId, $message),
			context: ['source' => $harvest->source->getUuid(), 'execution' => $harvest->executionId]
		);
	}//end recordItemError()

	/**
	 * The run's record for an errored id, carrying the id's last good data when it has a previous record.
	 *
	 * @param HarvestRun $harvest    The run.
	 * @param string     $externalId The errored id.
	 *
	 * @return SyncRecord
	 */
	private function errorRecord(HarvestRun $harvest, string $externalId): SyncRecord {
		$previous = $this->records->findByExternalId(sourceId: (int)$harvest->source->getId(), externalId: $externalId);
		$record   = $this->records->createPending(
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
}//end class
