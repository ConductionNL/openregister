<?php

/**
 * OpenRegister BulkSaveSummaries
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

use OCA\OpenRegister\Dto\BulkRowCount;
use OCA\OpenRegister\Dto\BulkSaveOutcomeInterface;
use OCA\OpenRegister\Dto\BulkSaveOutcomes;
use OCA\OpenRegister\Dto\StreamedRowCount;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;

/**
 * What a bulk save wrote and lost: the summary of a streamed or a checked
 * batch, and the outcome built from it. Split from BulkSaveResponses, which
 * keeps the endpoint's fixed answers.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkSaveSummaries {

	/**
	 * The summary of a streamed batch: rows created or updated are saved, unchanged ones accounted for.
	 *
	 * @param BatchOperationStatusInterface $status         The streaming status.
	 * @param int                           $requestedCount The rows the caller sent.
	 *
	 * @return BulkSaveSummary
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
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
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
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
	 * The report of a streamed batch: its summary, what it lost and whether the caller accepts a partial save.
	 *
	 * @param BatchOperationStatusInterface $status The streaming status.
	 * @param BulkSaveBatch                 $batch  The accepted batch.
	 *
	 * @return BulkSaveReport
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function streamedReport(BatchOperationStatusInterface $status, BulkSaveBatch $batch): BulkSaveReport {
		$summary = self::streamedSummary(status: $status, requestedCount: count($batch->objects));

		return new BulkSaveReport(summary: $summary, outcome: self::saveOutcome(result: $status, summary: $summary), partial: $batch->partial);
	}//end streamedReport()

	/**
	 * The report of a checked batch: its summary, what it lost and whether the caller accepts a partial save.
	 *
	 * @param array         $savedObjects The bulk save result.
	 * @param BulkSaveBatch $batch        The accepted batch.
	 *
	 * @return BulkSaveReport
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function checkedReport(array $savedObjects, BulkSaveBatch $batch): BulkSaveReport {
		$summary = self::checkedSummary(savedObjects: $savedObjects, requestedCount: count($batch->objects));

		return new BulkSaveReport(summary: $summary, outcome: self::saveOutcome(result: $savedObjects, summary: $summary), partial: $batch->partial);
	}//end checkedReport()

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
}//end class
