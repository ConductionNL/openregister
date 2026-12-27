<?php

/**
 * Writes one bulk-save batch the way the caller asked: atomic, streamed or checked.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Writes a bulk-save batch.
 *
 * `atomic` wins over `stream` and `partial`: an atomic batch runs in one
 * transaction and is committed only when every row saved. `stream` is opt-in,
 * because neither path is better for every payload and the caller knows its
 * payload; a streamed row skips the per-row checks, so streaming is for
 * administrators. Every other batch takes the checked path.
 */
final class BulkSaveWriter {
	/**
	 * Bundle the services and the gate.
	 *
	 * @param BulkControllerServices $services The services the bulk routes run on.
	 * @param BulkSchemaGate         $gate     The gate for the administrator check of a streamed batch.
	 */
	public function __construct(
		private readonly BulkControllerServices $services,
		private readonly BulkSchemaGate $gate,
	) {
	}//end __construct()

	/**
	 * Write the batch the request asked for.
	 *
	 * @param array $data     The request parameters, rows scoped to the register.
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return JSONResponse The bulk-save response.
	 */
	public function write(array $data, array $resolved): JSONResponse {
		$batch = BulkSaveResponses::requestedBatch(data: $data, resolved: $resolved);
		if (BulkSaveResponses::flagOn(data: $data, flag: 'atomic') === true) {
			return $this->writeAtomic(batch: $batch);
		}

		if (BulkSaveResponses::flagOn(data: $data, flag: 'stream') === true) {
			return $this->writeStreamed(batch: $batch);
		}

		return $this->writeChecked(batch: $batch);
	}//end write()

	/**
	 * Write the batch in one transaction, committed only when every row saved.
	 *
	 * @param BulkSaveBatch $batch The batch.
	 *
	 * @return JSONResponse The response, or a refusal of an oversized batch.
	 *
	 * @throws \Throwable When a row fails hard; the transaction is rolled back first.
	 */
	private function writeAtomic(BulkSaveBatch $batch): JSONResponse {
		$requestedCount = count($batch->objects);
		$refusal        = BulkSaveResponses::atomicBatchLimitRefusal(requestedCount: $requestedCount);
		if ($refusal !== null) {
			return $refusal;
		}

		$this->services->platform->db->beginTransaction();
		try {
			$response = $this->writeChecked(batch: $batch);
		} catch (\Throwable $e) {
			$this->services->platform->db->rollBack();
			throw $e;
		}

		return $this->settleAtomic(response: $response, requestedCount: $requestedCount);
	}//end writeAtomic()

	/**
	 * Commit the transaction when every row saved, else roll it back.
	 *
	 * @param JSONResponse $response       The response of the checked write.
	 * @param int          $requestedCount The number of rows sent.
	 *
	 * @return JSONResponse The response, marked atomic, or the rollback response.
	 */
	private function settleAtomic(JSONResponse $response, int $requestedCount): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === false) {
			$data = [];
		}

		if (($data['success'] ?? false) === true) {
			$this->services->platform->db->commit();
			$data['atomic'] = true;
			return new JSONResponse(data: $data);
		}

		$this->services->platform->db->rollBack();
		return BulkSaveResponses::atomicRollbackResponse(data: $data, requestedCount: $requestedCount);
	}//end settleAtomic()

	/**
	 * Stream the rows straight to the save handler (administrators only).
	 *
	 * @param BulkSaveBatch $batch The batch.
	 *
	 * @return JSONResponse The response, or a 403 for anyone but an administrator.
	 */
	private function writeStreamed(BulkSaveBatch $batch): JSONResponse {
		$refusal = $this->gate->adminOnly(error: 'Streaming bulk saves are for administrators. Send the batch without "stream".');
		if ($refusal !== null) {
			return $refusal;
		}

		$status  = $this->streamRows(batch: $batch);
		$summary = BulkSaveResponses::streamedSummary(status: $status, requestedCount: count($batch->objects));
		return BulkSaveResponses::bulkSaveResponse(
			report: new BulkSaveReport(
				summary: $summary,
				outcome: BulkSaveResponses::saveOutcome(result: $status, summary: $summary),
				partial: $batch->partial
			)
		);
	}//end writeStreamed()

	/**
	 * Stream the rows of a batch.
	 *
	 * @param BulkSaveBatch $batch The batch.
	 *
	 * @return BatchOperationStatusInterface The status of the streamed save.
	 */
	private function streamRows(BulkSaveBatch $batch): BatchOperationStatusInterface {
		return $this->services->store->objectService->saveObjectsStreaming(
			save: new StreamingSave(register: $batch->register, schema: $batch->schema, rows: $batch->objects)
		);
	}//end streamRows()

	/**
	 * Save the rows with validation, RBAC and multitenancy, and report.
	 *
	 * @param BulkSaveBatch $batch The batch.
	 *
	 * @return JSONResponse The bulk-save response.
	 */
	private function writeChecked(BulkSaveBatch $batch): JSONResponse {
		$savedObjects = $this->saveChecked(batch: $batch);
		$summary      = BulkSaveResponses::checkedSummary(savedObjects: $savedObjects, requestedCount: count($batch->objects));
		return BulkSaveResponses::bulkSaveResponse(
			report: new BulkSaveReport(
				summary: $summary,
				outcome: BulkSaveResponses::saveOutcome(result: $savedObjects, summary: $summary),
				partial: $batch->partial
			)
		);
	}//end writeChecked()

	/**
	 * Save the rows with validation, RBAC and multitenancy.
	 *
	 * @param BulkSaveBatch $batch The batch.
	 *
	 * @return array The save result.
	 */
	private function saveChecked(BulkSaveBatch $batch): array {
		return $this->services->store->objectService->saveObjects(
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
