<?php

/**
 * OpenRegister bulk batch writer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;

/**
 * Writes one accepted bulk-save batch: checked, atomic or streamed.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkBatchWriter {
	/**
	 * Bundle the services.
	 *
	 * @param BulkStore    $store The bulk store: its object service saves the rows.
	 * @param IDBConnection $db    The connection an atomic batch runs its transaction on.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly BulkStore $store,
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Write the batch in one transaction: all rows land or none do.
	 *
	 * @param BulkSaveBatch $batch The accepted batch.
	 *
	 * @return JSONResponse The refusal, the committed answer or the rollback answer.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function atomic(BulkSaveBatch $batch): JSONResponse {
		$requestedCount = count($batch->objects);
		$refusal        = BulkSaveResponses::atomicBatchLimitRefusal(requestedCount: $requestedCount);
		if ($refusal !== null) {
			return $refusal;
		}

		$this->db->beginTransaction();
		try {
			$response = $this->checked(batch: $batch);
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return $this->settle(response: $response, requestedCount: $requestedCount);
	}//end atomic()

	/**
	 * Write the batch row by row through the streaming save, past the per-row checks.
	 *
	 * @param BulkSaveBatch $batch The accepted batch.
	 *
	 * @return JSONResponse The save answer.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function streamed(BulkSaveBatch $batch): JSONResponse {
		$status  = $this->streamRows(batch: $batch);
		$summary = BulkSaveResponses::streamedSummary(status: $status, requestedCount: count($batch->objects));

		return BulkSaveResponses::bulkSaveResponse(
			report: new BulkSaveReport(
				summary: $summary,
				outcome: BulkSaveResponses::saveOutcome(result: $status, summary: $summary),
				partial: $batch->partial
			)
		);
	}//end streamed()

	/**
	 * Write the batch through the default path, with the per-row checks.
	 *
	 * @param BulkSaveBatch $batch The accepted batch.
	 *
	 * @return JSONResponse The save answer.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function checked(BulkSaveBatch $batch): JSONResponse {
		$savedObjects = $this->saveChecked(batch: $batch);
		$summary      = BulkSaveResponses::checkedSummary(savedObjects: $savedObjects, requestedCount: count($batch->objects));

		return BulkSaveResponses::bulkSaveResponse(
			report: new BulkSaveReport(
				summary: $summary,
				outcome: BulkSaveResponses::saveOutcome(result: $savedObjects, summary: $summary),
				partial: $batch->partial
			)
		);
	}//end checked()

	/**
	 * Commit an atomic batch that succeeded, roll back one that did not.
	 *
	 * @param JSONResponse $response       The answer of the checked write.
	 * @param int          $requestedCount The rows the caller sent.
	 *
	 * @return JSONResponse The committed or the rollback answer.
	 */
	private function settle(JSONResponse $response, int $requestedCount): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === false) {
			$data = [];
		}

		if (($data['success'] ?? false) === true) {
			$this->db->commit();
			$data['atomic'] = true;
			return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
		}

		$this->db->rollBack();

		return BulkSaveResponses::atomicRollbackResponse(data: $data, requestedCount: $requestedCount);
	}//end settle()

	/**
	 * Stream the rows to the save handler.
	 *
	 * @param BulkSaveBatch $batch The accepted batch.
	 *
	 * @return BatchOperationStatusInterface The streaming outcome.
	 */
	private function streamRows(BulkSaveBatch $batch): BatchOperationStatusInterface {
		return $this->store->objectService->saveObjectsStreaming(
			save: new StreamingSave(register: $batch->register, schema: $batch->schema, rows: $batch->objects)
		);
	}//end streamRows()

	/**
	 * Save the rows with validation and RBAC on.
	 *
	 * @param BulkSaveBatch $batch The accepted batch.
	 *
	 * @return array The saved objects.
	 */
	private function saveChecked(BulkSaveBatch $batch): array {
		return $this->store->objectService->saveObjects(
			objects: $batch->objects,
			options: new BulkSaveOptions(
				defaults: new BulkBatchDefaults(register: $batch->register, schema: $batch->schema),
				validation: true,
				events: false
			),
			_rbac: true,
			_multitenancy: true
		);
	}//end saveChecked()
}//end class
