<?php

/**
 * OpenRegister BulkSaveResponses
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
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OCA\OpenRegister\Dto\BulkRowCount;
use OCA\OpenRegister\Dto\BulkSaveOutcomeInterface;
use OCA\OpenRegister\Dto\BulkSaveOutcomes;
use OCA\OpenRegister\Dto\StreamedRowCount;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The answers of the bulk save endpoint that need no state: the atomic-
 * batch limit and rollback bodies, the save summaries and outcome, and the
 * batch read from the request. Extracted from BulkController so the
 * controller keeps the request flow only (phpmd ExcessiveClassLength).
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkSaveResponses {

	/**
	 * The most rows one atomic batch may carry (REQ-ATOMIC-001).
	 *
	 * @var integer
	 */
	public const ATOMIC_BATCH_LIMIT = 1000;

	/**
	 * Refuse an atomic batch over ATOMIC_BATCH_LIMIT rows.
	 *
	 * @param int $requestedCount The rows the caller sent.
	 *
	 * @return JSONResponse|null The 413 answer, or null when the batch fits.
	 */
	public static function atomicBatchLimitRefusal(int $requestedCount): ?JSONResponse {
		if ($requestedCount <= self::ATOMIC_BATCH_LIMIT) {
			return null;
		}

		return new JSONResponse(
			data: [
				'error' => self::atomicLimitError(requestedCount: $requestedCount),
				'limit' => self::ATOMIC_BATCH_LIMIT,
				'requested_count' => $requestedCount,
			],
			statusCode: Http::STATUS_REQUEST_ENTITY_TOO_LARGE
		);
	}//end atomicBatchLimitRefusal()

	/**
	 * The error text of an atomic batch over ATOMIC_BATCH_LIMIT rows.
	 *
	 * @param int $requestedCount The rows the caller sent.
	 *
	 * @return string The error naming the limit and the batch size.
	 */
	private static function atomicLimitError(int $requestedCount): string {
		return sprintf(
			'An atomic batch may carry at most %d rows; this one has %d. Split it, or send it without atomic.',
			self::ATOMIC_BATCH_LIMIT,
			$requestedCount
		);
	}//end atomicLimitError()

	/**
	 * The 422 answer of a rolled-back atomic batch.
	 *
	 * @param array $data           The batch outcome that was rolled back.
	 * @param int   $requestedCount The rows the caller sent.
	 *
	 * @return JSONResponse The 422 answer.
	 */
	public static function atomicRollbackResponse(array $data, int $requestedCount): JSONResponse {
		return new JSONResponse(
			data: self::rollbackData(data: $data, requestedCount: $requestedCount),
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end atomicRollbackResponse()

	/**
	 * The body of a rolled-back atomic batch: nothing saved, the failures, the first one named.
	 *
	 * @param array $data           The batch outcome that was rolled back.
	 * @param int   $requestedCount The rows the caller sent.
	 *
	 * @return array<string, mixed> The body.
	 */
	private static function rollbackData(array $data, int $requestedCount): array {
		$failures = ($data['failures'] ?? []);

		return [
			'success' => false,
			'atomic' => true,
			'message' => self::rollbackMessage(first: ($failures[0] ?? [])),
			'saved_count' => 0,
			'failed_count' => (int)($data['failed_count'] ?? count($failures)),
			'requested_count' => $requestedCount,
			'failures' => $failures,
			'partial' => false,
		];
	}//end rollbackData()

	/**
	 * The message of a rolled-back atomic batch, naming the first refused row and why.
	 *
	 * @param array $first The first failure, or an empty array.
	 *
	 * @return string
	 */
	private static function rollbackMessage(array $first): string {
		$reason = (string)($first['error'] ?? 'no reason recorded');
		$where = 'a row';
		if (isset($first['index']) === true) {
			$where = 'row '.(int)$first['index'];
		}

		return sprintf('Atomic batch rolled back: %s was refused (%s). No row was written.', $where, $reason);
	}//end rollbackMessage()

	/**
	 * The summary of a streamed batch: rows created or updated are saved, unchanged ones accounted for.
	 *
	 * @param BatchOperationStatusInterface $status         The streaming status.
	 * @param int                           $requestedCount The rows the caller sent.
	 *
	 * @return BulkSaveSummary
	 */
	public static function streamedSummary(BatchOperationStatusInterface $status, int $requestedCount): BulkSaveSummary {
		$savedCount = ($status->getCreatedCount() + $status->getUpdatedCount());
		$accounted = ($savedCount + $status->getUnchangedCount());

		return new BulkSaveSummary(
			successMessage: 'Bulk save operation completed (streaming)',
			counts: new BulkSaveCounts(requested: $requestedCount, saved: $savedCount, accounted: $accounted),
			extra: ['saved_objects' => $status->toArray()]
		);
	}//end streamedSummary()

	/**
	 * The summary of a checked batch, from the statistics the bulk save reports.
	 *
	 * @param array $savedObjects   The bulk save result.
	 * @param int   $requestedCount The rows the caller sent.
	 *
	 * @return BulkSaveSummary
	 */
	public static function checkedSummary(array $savedObjects, int $requestedCount): BulkSaveSummary {
		$statistics = ($savedObjects['statistics'] ?? []);
		$savedCount = ((int)($statistics['saved'] ?? 0) + (int)($statistics['updated'] ?? 0));
		$accounted = ($savedCount + (int)($statistics['unchanged'] ?? 0));

		return new BulkSaveSummary(
			successMessage: 'Bulk save operation completed successfully',
			counts: new BulkSaveCounts(requested: $requestedCount, saved: $savedCount, accounted: $accounted),
			extra: ['saved_objects' => $savedObjects]
		);
	}//end checkedSummary()

	/**
	 * What a save path lost, and why.
	 *
	 * @param BatchOperationStatusInterface|array $result  The streaming status, or the bulk result.
	 * @param BulkSaveSummary                     $summary The rows submitted and accounted for.
	 *
	 * @return BulkSaveOutcomeInterface
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkSaveOutcomes::from*() are named
	 *   constructors on a value object, not calls into a collaborator — there is
	 *   nothing here a test would want to substitute.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function saveOutcome(BatchOperationStatusInterface|array $result, BulkSaveSummary $summary): BulkSaveOutcomeInterface {
		$requestedCount = $summary->requestedCount;
		$accountedCount = $summary->accountedCount;
		if ($result instanceof BatchOperationStatusInterface) {
			return BulkSaveOutcomes::fromBatchStatus(
				status: $result,
				rows: new StreamedRowCount(requested: $requestedCount, accounted: $accountedCount)
			);
		}

		return BulkSaveOutcomes::fromBulkResult(
			bulkResult: $result,
			rows: new BulkRowCount(requested: $requestedCount, accounted: $accountedCount)
		);
	}//end saveOutcome()

	/**
	 * Answer one bulk save; see BulkSaveReport for why a shortfall never reads as a success.
	 *
	 * @param BulkSaveReport $report What the path wrote and lost, and whether partial was asked.
	 *
	 * @return JSONResponse The batch outcome.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function bulkSaveResponse(BulkSaveReport $report): JSONResponse {
		return new JSONResponse(data: $report->body(), statusCode: $report->status());
	}//end bulkSaveResponse()

	/**
	 * The 422 answer for a batch whose client-supplied UUID or unique field collided with a stored row.
	 *
	 * WF3 (wave-11): the collision happens at a non-upsert boundary (e.g. a
	 * unique-slug constraint, or a concurrent insert race). It surfaces as a
	 * human-readable 422 instead of leaking a raw DBAL trace.
	 *
	 * @param UniqueConstraintViolationException $exception The collision.
	 *
	 * @return JSONResponse
	 */
	public static function uuidConflict(UniqueConstraintViolationException $exception): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'One or more objects contain a UUID or unique field that conflicts with an existing record.',
				'error_code' => 'uuid_conflict',
				'detail' => $exception->getMessage(),
			],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end uuidConflict()

	/**
	 * Whether the request data switches a flag on; a form or query request delivers the string "true".
	 *
	 * @param array  $data The request parameters.
	 * @param string $flag The flag's name.
	 *
	 * @return bool
	 */
	public static function flagOn(array $data, string $flag): bool {
		return filter_var(($data[$flag] ?? false), FILTER_VALIDATE_BOOLEAN) === true;
	}//end flagOn()

	/**
	 * The batch a request asks to write; an atomic batch is never partial.
	 *
	 * @param array $data     The request parameters: the validated `objects`, and atomic, partial.
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return BulkSaveBatch The batch.
	 */
	public static function requestedBatch(array $data, array $resolved): BulkSaveBatch {
		// Determine schema to use (null for mixed-schema, resolved for single-schema).
		$schemaToUse = $resolved['schema'];
		if ($resolved['schema'] === 0) {
			$schemaToUse = null;
		}

		return new BulkSaveBatch(
			objects: $data['objects'],
			register: $resolved['register'],
			schema: $schemaToUse,
			partial: (self::flagOn(data: $data, flag: 'atomic') === false && self::flagOn(data: $data, flag: 'partial') === true)
		);
	}//end requestedBatch()
}//end class
