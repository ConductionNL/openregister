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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;
/**
 * Writes one requested batch of objects: checked by default, all-or-nothing
 * when `atomic` is set, streamed for administrators when `stream` is set.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkBatchWriter {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService The object operations that save the rows.
	 * @param IDBConnection             $db            The connection an atomic batch runs in.
	 * @param BulkGates                 $gates         Decides who may stream.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly IDBConnection $db,
		private readonly BulkGates $gates,
	) {
	}//end __construct()

	/**
	 * Write an accepted batch through the path the request asked for.
	 *
	 * @param array $data     The request parameters: the validated `objects`, and atomic, stream, partial.
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return JSONResponse The batch outcome.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function writeRequestedBatch(array $data, array $resolved): JSONResponse {
		// `atomic` wins over `stream` and `partial`: see writeAtomicBatch().
		$batch = BulkSaveResponses::requestedBatch(data: $data, resolved: $resolved);
		if (BulkSaveResponses::flagOn(data: $data, flag: 'atomic') === true) {
			return $this->writeAtomicBatch(batch: $batch);
		}

		// `stream` is opt-in and defaults to the existing behaviour, because
		// neither path is universally better and the caller is the one who knows
		// the payload. Defaulting streaming on would silently slow down flat
		// payloads, and choosing automatically would need a threshold nobody has
		// measured. Both paths report a shortfall the same way — see
		// bulkSaveResponse() for what `partial` does and does not change.
		if (BulkSaveResponses::flagOn(data: $data, flag: 'stream') === true) {
			return $this->writeStreamedBatch(batch: $batch);
		}

		return $this->writeCheckedBatch(batch: $batch);
	}//end writeRequestedBatch()

	/**
	 * Write a batch in one transaction: every row, or none (REQ-ATOMIC-001).
	 *
	 * The save path refuses invalid rows one by one and keeps writing the rest,
	 * so the transaction is what makes it all or nothing: when any row is
	 * refused, or the save throws, every row it wrote is rolled back and the
	 * answer names the first refused row. The per-chunk transactions inside the
	 * save nest as savepoints under this one. The bulk path dispatches no object
	 * events (`events: false`), so nothing leaves the transaction before it
	 * commits; the audit rows it writes are rolled back with the objects.
	 * `stream` and `partial` do not apply: the streaming path commits per row,
	 * and a partial result is exactly what an atomic batch refuses.
	 *
	 * @param BulkSaveBatch $batch The rows, register and schema; never partial.
	 *
	 * @return JSONResponse 200 when every row wrote; 422 naming the first refused row; 413 over the limit.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function writeAtomicBatch(BulkSaveBatch $batch): JSONResponse {
		$requestedCount = count($batch->objects);
		$refusal = BulkSaveResponses::atomicBatchLimitRefusal(requestedCount: $requestedCount);
		if ($refusal !== null) {
			return $refusal;
		}

		$this->db->beginTransaction();
		try {
			$response = $this->writeCheckedBatch(batch: $batch);
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return $this->settleAtomicBatch(response: $response, requestedCount: $requestedCount);
	}//end writeAtomicBatch()

	/**
	 * Commit the atomic batch when every row wrote, otherwise roll it back.
	 *
	 * @param JSONResponse $response       The batch outcome written inside the transaction.
	 * @param int          $requestedCount The rows the caller sent.
	 *
	 * @return JSONResponse 200 when committed; 422 naming the first refused row.
	 */
	private function settleAtomicBatch(JSONResponse $response, int $requestedCount): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === false) {
			$data = [];
		}

		if (($data['success'] ?? false) === true) {
			$this->db->commit();
			$data['atomic'] = true;
			return new JSONResponse(data: $data);
		}

		$this->db->rollBack();

		return BulkSaveResponses::atomicRollbackResponse(data: $data, requestedCount: $requestedCount);
	}//end settleAtomicBatch()

	/**
	 * Write a batch row at a time, for administrators only.
	 *
	 * Streaming puts each row through saveObject(), which engages the
	 * reference-validation cache — repeated targets resolve from memory — and
	 * consumes the payload lazily. It also isolates failures per row rather than
	 * failing the whole call, which is why its `success` reflects the failed
	 * count instead of being a constant: a caller reading only the HTTP status
	 * would otherwise take a partial import for a complete one.
	 *
	 * @param BulkSaveBatch $batch The rows, register, schema and partial flag.
	 *
	 * @return JSONResponse The batch outcome, or 403 for a caller who is no administrator.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function writeStreamedBatch(BulkSaveBatch $batch): JSONResponse {
		// Each streamed row goes straight to the save handler, past the per-row
		// create, update, draft and organisation checks of the default path.
		if ($this->gates->callerIsAdministrator() === false) {
			return BulkRefusals::forbidden(error: 'Streaming bulk saves are for administrators. Send the batch without "stream".');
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
	}//end writeStreamedBatch()

	/**
	 * Hand a streamed batch's rows straight to the save handler.
	 *
	 * @param BulkSaveBatch $batch The rows, register and schema.
	 *
	 * @return BatchOperationStatusInterface The streaming save's status.
	 */
	private function streamRows(BulkSaveBatch $batch): BatchOperationStatusInterface {
		return $this->objectService->saveObjectsStreaming(
			save: new StreamingSave(register: $batch->register, schema: $batch->schema, rows: $batch->objects)
		);
	}//end streamRows()

	/**
	 * Write a batch through the checked default path.
	 *
	 * The default uses MagicMapper's ultraFastBulkSave: fastest writes, but it
	 * never consults the reference-validation cache, so rows that reference each
	 * other cost N×M database round-trips resolving them.
	 *
	 * @param BulkSaveBatch $batch The rows, register, schema and partial flag.
	 *
	 * @return JSONResponse The batch outcome.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function writeCheckedBatch(BulkSaveBatch $batch): JSONResponse {
		$savedObjects = $this->saveChecked(batch: $batch);
		$summary = BulkSaveResponses::checkedSummary(savedObjects: $savedObjects, requestedCount: count($batch->objects));

		return BulkSaveResponses::bulkSaveResponse(
			report: new BulkSaveReport(
				summary: $summary,
				outcome: BulkSaveResponses::saveOutcome(result: $savedObjects, summary: $summary),
				partial: $batch->partial
			)
		);
	}//end writeCheckedBatch()

	/**
	 * Save a batch's rows through the bulk save, validated, with RBAC and multitenancy, without events.
	 *
	 * @param BulkSaveBatch $batch The rows, register and schema.
	 *
	 * @return array The bulk save result.
	 */
	private function saveChecked(BulkSaveBatch $batch): array {
		return $this->objectService->saveObjects(
			objects: $batch->objects,
			options: $batch->checkedOptions(),
			_rbac: true,
			_multitenancy: true
		);
	}//end saveChecked()
}//end class
