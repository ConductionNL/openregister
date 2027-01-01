<?php

/**
 * RecordImportTally: what one record import run saw, row by row, and the report it ends in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import\RecordImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import\RecordImport;

use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;

/**
 * The bookkeeping of one import run.
 *
 * Records, by the 0-based position of each row handed to the save (the index
 * the streaming save puts on a failed row), the file line it came from, so a
 * failure names the line the user sees; and the rows refused before the save.
 * Once the save is done, it turns the save's status into the import report.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordImportTally {

	/**
	 * Save position => file line.
	 *
	 * @var array<int, int>
	 */
	private array $lines = [];

	/**
	 * Rows refused before the save.
	 *
	 * @var list<array{line: int|null, reason: string}>
	 */
	private array $refused = [];

	/**
	 * Constructor.
	 *
	 * @param string $statement The mapping's statement, echoed in the report.
	 * @param bool   $dryRun    Whether nothing is written.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The mode is a fact of the run, not a branch of this class.
	 */
	public function __construct(
		private readonly string $statement,
		private readonly bool $dryRun,
	) {
	}//end __construct()

	/**
	 * Note that the next row handed to the save came from this file line.
	 *
	 * @param int $line The file line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function place(int $line): void {
		$this->lines[] = $line;
	}//end place()

	/**
	 * Note a row refused before the save.
	 *
	 * @param int    $line   The file line.
	 * @param string   $reason Why.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function refuse(int $line, string $reason): void {
		$this->refused[] = ['line' => $line, 'reason' => $reason];
	}//end refuse()

	/**
	 * The import report from the save's status.
	 *
	 * @param BatchOperationStatusInterface $status What the streaming save did.
	 *
	 * @return array{dryRun: bool, statement: string, createdCount: int, updatedCount: int, unchangedCount: int,
	 *     failedCount: int, created: list<string>, updated: list<string>, unchanged: list<string>,
	 *     failures: list<array{line: int|null, reason: string}>, referenceCacheHits: int, referenceCacheMisses: int,
	 *     durationSeconds: float|null}
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function report(BatchOperationStatusInterface $status): array {
		$failures = $this->failures(status: $status);

		return $this->counts(status: $status, failed: count($failures)) + [
			'created'              => $this->created(status: $status),
			'updated'              => $status->getUpdated(),
			'unchanged'            => $status->getUnchanged(),
			'failures'             => $failures,
			'referenceCacheHits'   => $status->getReferenceCacheHits(),
			'referenceCacheMisses' => $status->getReferenceCacheMisses(),
			'durationSeconds'      => $status->getDurationSeconds(),
		];
	}//end report()

	/**
	 * The head of the report: the mode, the statement and the counts.
	 *
	 * @param BatchOperationStatusInterface $status What the streaming save did.
	 * @param int                  $failed How many rows failed, refused ones included.
	 *
	 * @return array{dryRun: bool, statement: string, createdCount: int, updatedCount: int, unchangedCount: int, failedCount: int}
	 */
	private function counts(BatchOperationStatusInterface $status, int $failed): array {
		return [
			'dryRun'         => $this->dryRun,
			'statement'      => $this->statement,
			'createdCount'   => $status->getCreatedCount(),
			'updatedCount'   => $status->getUpdatedCount(),
			'unchangedCount' => $status->getUnchangedCount(),
			'failedCount'    => $failed,
		];
	}//end counts()

	/**
	 * The created uuids; none on a dry run, where an object that was not created has no identifier yet.
	 *
	 * @param BatchOperationStatusInterface $status What the streaming save did.
	 *
	 * @return list<string> The uuids.
	 */
	private function created(BatchOperationStatusInterface $status): array {
		if ($this->dryRun === true) {
			return [];
		}

		return $status->getCreated();
	}//end created()

	/**
	 * Every failed row, refused or failed in the save, by file line; one without a line last.
	 *
	 * @param BatchOperationStatusInterface $status What the streaming save did.
	 *
	 * @return list<array{line: int|null, reason: string}> The failures.
	 */
	private function failures(BatchOperationStatusInterface $status): array {
		$failures = $this->refused;
		foreach ($status->getFailed() as $failure) {
			$failures[] = ['line' => ($this->lines[$failure['index'] ?? -1] ?? null), 'reason' => $failure['message']];
		}

		usort($failures, static fn (array $a, array $b): int => ($a['line'] ?? PHP_INT_MAX) <=> ($b['line'] ?? PHP_INT_MAX));

		return $failures;
	}//end failures()
}//end class
