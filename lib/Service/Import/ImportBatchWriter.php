<?php

/**
 * ImportBatchWriter: writes the decided rows of a committed import preview.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use DateTime;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use Throwable;

/**
 * The write half of the previewed import: a batch at a time, then row by row when a batch fails.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ImportRowPayload is a pure static helper over row arrays.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportBatchWriter {

	/**
	 * Builds the options of a write.
	 *
	 * @var ImportSaveOptions
	 */
	private readonly ImportSaveOptions $options;

	/**
	 * Constructor.
	 *
	 * @param ImportPreviewStore         $store      The row persistence and the logger.
	 * @param ImportPreviewTargets       $targets    The write path.
	 * @param ImportProvenanceLedger|null $provenance Remembers where a written row came from.
	 */
	public function __construct(
		private readonly ImportPreviewStore $store,
		private readonly ImportPreviewTargets $targets,
		private readonly ?ImportProvenanceLedger $provenance=null,
	) {
		$this->options = new ImportSaveOptions();
	}//end __construct()

	/**
	 * Write one batch of decided rows.
	 *
	 * @param ImportRun $run The preview being committed, its destination and actor.
	 * @param array<int, ImportPreviewRow> $batch The rows to write.
	 *
	 * @return void
	 */
	public function writeBatch(ImportRun $run, array $batch): void {
		if ($this->writeBulk(run: $run, batch: $batch) === true) {
			return;
		}

		foreach ($batch as $row) {
			$this->writeRow(run: $run, row: $row);
		}
	}//end writeBatch()

	/**
	 * Write a batch in one bulk save, and stamp each row's outcome.
	 *
	 * @param ImportRun $run The preview being committed, its destination and actor.
	 * @param array<int, ImportPreviewRow> $batch The rows to write.
	 *
	 * @return bool True when every row got its outcome; false when the batch
	 *              must be walked row by row instead.
	 */
	private function writeBulk(ImportRun $run, array $batch): bool {
		try {
			return $this->saveBatch(run: $run, batch: $batch);
		} catch (Throwable $exception) {
			// A batch that threw says nothing about which row was at fault, and
			// a per-row outcome is the whole point of a previewed import. Walk
			// the batch one row at a time so every row gets its own verdict.
			$this->store->logger->warning(
				message: '[ImportPreviewService] Batch write failed, isolating rows: '.$exception->getMessage(),
				context: ['previewId' => $run->preview->getId()]
			);
		}

		return false;
	}//end writeBulk()

	/**
	 * Save a batch in one call and stamp its rows when the result names the refused ones.
	 *
	 * @param ImportRun                    $run   The run.
	 * @param array<int, ImportPreviewRow> $batch The rows to write.
	 *
	 * @return bool True when every row got its outcome, false when the batch must be walked row by row.
	 */
	private function saveBatch(ImportRun $run, array $batch): bool {
		$result = $this->bulkSave(run: $run, batch: $batch);

		$refused = $this->refusalsIn(batch: $batch, invalid: ($result['invalid'] ?? []));
		if ($refused === null) {
			return false;
		}

		$this->stampRefusedRows(preview: $run->preview, rows: $this->withRefusalReasons(batch: $batch, refused: $refused));
		$this->stampApplied(preview: $run->preview, rows: array_diff_key($batch, $refused));

		return true;
	}//end saveBatch()

	/**
	 * Save a batch's payloads in one call, without validation or events.
	 *
	 * @param ImportRun                    $run   The run, for its destination.
	 * @param array<int, ImportPreviewRow> $batch The rows to write.
	 *
	 * @return array The bulk save result.
	 */
	private function bulkSave(ImportRun $run, array $batch): array {
		return $this->targets->objectService->saveObjects(
			objects: ImportRowPayload::payloadsOf(batch: $batch),
			options: $this->options->bulk(run: $run)
		);
	}//end bulkSave()

	/**
	 * The refused rows of a bulk save, each carrying the reason it was refused.
	 *
	 * @param array<int, ImportPreviewRow> $batch The rows sent.
	 * @param array<int, string> $refused The reason per refused row, keyed like the batch.
	 *
	 * @return array<int, ImportPreviewRow> The refused rows, in refusal order.
	 */
	private function withRefusalReasons(array $batch, array $refused): array {
		$rows = [];
		foreach ($refused as $key => $reason) {
			$batch[$key]->setReason('The write failed: '.$reason);
			$rows[] = $batch[$key];
		}

		return $rows;
	}//end withRefusalReasons()

	/**
	 * Stamp the refused rows of a bulk save as failed.
	 *
	 * @param ImportPreview $preview The preview being committed.
	 * @param array<int, ImportPreviewRow> $rows The refused rows, reasons set.
	 *
	 * @return void
	 */
	private function stampRefusedRows(ImportPreview $preview, array $rows): void {
		foreach ($rows as $row) {
			$this->stampFailed(preview: $preview, row: $row);
		}
	}//end stampRefusedRows()

	/**
	 * Write one decided row, and record its own outcome.
	 *
	 * @param ImportRun $run The preview being committed, its destination and actor.
	 * @param ImportPreviewRow $row The row.
	 *
	 * @return void
	 */
	private function writeRow(ImportRun $run, ImportPreviewRow $row): void {
		try {
			$this->targets->objectService->saveObject(object: ($row->getPayload() ?? []), options: $this->options->row(run: $run));
			$this->stampApplied(preview: $run->preview, rows: [$row]);
		} catch (Throwable $exception) {
			$row->setReason('The write failed: '.$exception->getMessage());
			$this->stampFailed(preview: $run->preview, row: $row);
		}
	}//end writeRow()

	/**
	 * The reason per batch row that the bulk save refused.
	 *
	 * @param array<int, ImportPreviewRow> $batch   The rows sent.
	 * @param array<int, mixed>            $invalid The refused items of the save result.
	 *
	 * @return array<int, string>|null The reasons, keyed like the batch, or null when a
	 *                                 refusal matches no row, so no row can be stamped as written.
	 */
	private function refusalsIn(array $batch, array $invalid): ?array {
		$refused = [];
		foreach ($invalid as $item) {
			$key = ImportRowPayload::batchKeyOf(batch: $batch, object: ($item['object'] ?? $item));
			if ($key === null) {
				$this->store->logger->warning(message: '[ImportPreviewService] A refused row matches no row of its batch');
				return null;
			}

			$refused[$key] = (string)($item['error'] ?? 'Validation failed');
		}

		return $refused;
	}//end refusalsIn()

	/**
	 * Stamp a row that was not written, with the reason it already carries.
	 *
	 * @param ImportPreview    $preview The preview being committed.
	 * @param ImportPreviewRow $row     The row.
	 *
	 * @return void
	 */
	private function stampFailed(ImportPreview $preview, ImportPreviewRow $row): void {
		$row->setAppliedAt(new DateTime());
		$row->setOutcome(ImportPreviewRow::OUTCOME_FAILED);
		$this->store->rowMapper->persist(row: $row);
		$preview->setFailed(($preview->getFailed() + 1));
	}//end stampFailed()

	/**
	 * Stamp rows as written, which is what a retry reads.
	 *
	 * @param ImportPreview $preview The preview being committed.
	 * @param array<int, ImportPreviewRow> $rows The rows that were written.
	 *
	 * @return void
	 */
	private function stampApplied(ImportPreview $preview, array $rows): void {
		$now = new DateTime();

		foreach ($rows as $row) {
			$row->setAppliedAt($now);
			$row->setOutcome(ImportPreviewRow::OUTCOME_WRITTEN);
			if ($row->getTargetUuid() === null) {
				// A create row's uuid was fixed at preview time on its payload;
				// naming it on the row makes the created object reachable from it.
				$row->setTargetUuid(ImportRowPayload::idOf(object: ($row->getPayload() ?? [])));
			}

			$this->provenance?->remember(preview: $preview, row: $row);
			$this->store->rowMapper->persist(row: $row);
		}

		$preview->setApplied(($preview->getApplied() + count($rows)));
	}//end stampApplied()
}//end class
