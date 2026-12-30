<?php

/**
 * ImportJobTracker: runs a previewed import's phase as a bulk-action job.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use Throwable;

/**
 * Keeps one `bulk-action-jobs` record in step with a running import phase (D-6).
 *
 * The bulk job's selection is the file's rows rather than a set of existing
 * objects, so the bulk executor never walks it: the import walks its own rows
 * and this tracker copies the preview's counters onto the job each time the
 * preview flushes them. The job therefore shows in the operations console with
 * its progress and outcome like any other bulk job, and a cancel asked there
 * stops the import at its next flush.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
class ImportJobTracker {

	/**
	 * The bulk job action of the deciding phase.
	 *
	 * @var string
	 */
	public const ACTION_PREVIEW = 'import.preview';

	/**
	 * The bulk job action of the writing phase.
	 *
	 * @var string
	 */
	public const ACTION_COMMIT = 'import.commit';

	/**
	 * The id of the job being kept in step, or null when no phase is tracked.
	 *
	 * @var int|null
	 */
	private ?int $jobId = null;

	/**
	 * Whether the tracked phase is the writing one.
	 *
	 * @var bool
	 */
	private bool $commit = false;

	/**
	 * Constructor.
	 *
	 * @param RunRecordsInterface $records The bulk job records.
	 */
	public function __construct(
		private readonly RunRecordsInterface $records,
	) {
	}//end __construct()

	/**
	 * Open a running bulk job for one phase of a preview.
	 *
	 * @param ImportPreview $preview The preview about to run.
	 * @param bool          $commit  True for the writing phase, false for the deciding one.
	 *
	 * @return array<string, mixed> The running job.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function open(ImportPreview $preview, bool $commit): array {
		$action = self::ACTION_PREVIEW;
		if ($commit === true) {
			$action = self::ACTION_COMMIT;
		}

		$job = $this->records->open(self::jobFields(preview: $preview, action: $action));

		$this->jobId  = (int)$job['id'];
		$this->commit = $commit;

		return $job;
	}//end open()

	/**
	 * The fields of a new bulk job for a phase of the preview.
	 *
	 * @param ImportPreview $preview The preview about to run a phase.
	 * @param string        $action  The phase: preview or commit.
	 *
	 * @return array<string, mixed> The job fields.
	 */
	private static function jobFields(ImportPreview $preview, string $action): array {
		return [
			'action'        => $action,
			'parameters'    => ['policy' => $preview->getPolicy(), 'matchKey' => $preview->getMatchKey()],
			'selectionType' => RunRecordsInterface::SELECTION_FILE_ROWS,
			'selection'     => self::selectionOf(preview: $preview),
			'registerId'    => $preview->getRegisterId(),
			'schemaId'      => $preview->getSchemaId(),
			'state'         => RunRecordsInterface::STATE_RUNNING,
			'total'         => $preview->getTotal(),
			'startedBy'     => $preview->getCreatedBy(),
		];
	}//end jobFields()

	/**
	 * The job's selection: the preview and the source it reads.
	 *
	 * @param ImportPreview $preview The preview.
	 *
	 * @return array<string, mixed> The selection.
	 */
	private static function selectionOf(ImportPreview $preview): array {
		return [
			'preview'    => $preview->getUuid(),
			'sourceName' => $preview->getSourceName(),
			'sourceHash' => $preview->getSourceHash(),
		];
	}//end selectionOf()

	/**
	 * Copy the preview's counters onto the tracked job.
	 *
	 * Called each time the preview flushes its progress. A cancel asked on the
	 * job stops the import here, between two flushes, the way a cancel stops a
	 * bulk job before its next object.
	 *
	 * @param ImportPreview $preview The preview, mid-phase.
	 *
	 * @return void
	 *
	 * @throws ImportCancelledException When the job was asked to stop.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function progress(ImportPreview $preview): void {
		if ($this->jobId === null) {
			return;
		}

		if ($this->records->readState($this->jobId) === RunRecordsInterface::STATE_CANCELLING) {
			throw new ImportCancelledException(message: 'The import was cancelled from its bulk job.');
		}

		$this->records->save($this->jobId, $this->counts(preview: $preview));
	}//end progress()

	/**
	 * Close the tracked job with the phase's outcome.
	 *
	 * @param ImportPreview  $preview The preview after the phase.
	 * @param Throwable|null $failure Why the phase stopped, or null when it finished.
	 *
	 * @return array<string, mixed>|null The closed job, or null when no phase was tracked.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function close(ImportPreview $preview, ?Throwable $failure=null): ?array {
		if ($this->jobId === null) {
			return null;
		}

		$jobId = $this->jobId;
		$fields = $this->counts(preview: $preview);
		$this->jobId = null;

		$fields['state']  = self::closingState(failure: $failure);
		$fields['report'] = self::closingReport(preview: $preview, failure: $failure);

		return $this->records->save($jobId, $fields);
	}//end close()

	/**
	 * The report a phase leaves on the job: the preview, its state, the error and its report.
	 *
	 * @param ImportPreview  $preview The preview after the phase.
	 * @param Throwable|null $failure Why the phase stopped, or null.
	 *
	 * @return array<string, mixed> The report.
	 */
	private static function closingReport(ImportPreview $preview, ?Throwable $failure): array {
		return [
			'preview' => $preview->getUuid(),
			'state'   => $preview->getState(),
			'error'   => $failure?->getMessage(),
			'report'  => $preview->getReport(),
		];
	}//end closingReport()

	/**
	 * The state a phase ends the job in.
	 *
	 * @param Throwable|null $failure Why the phase stopped, or null.
	 *
	 * @return string The bulk job state.
	 */
	private static function closingState(?Throwable $failure): string {
		if ($failure instanceof ImportCancelledException) {
			return RunRecordsInterface::STATE_CANCELLED;
		}

		if ($failure !== null) {
			return RunRecordsInterface::STATE_FAILED;
		}

		return RunRecordsInterface::STATE_COMPLETED;
	}//end closingState()

	/**
	 * The preview's counters as the job's.
	 *
	 * In the deciding phase a row counts as applied when it would be created
	 * or updated; in the writing phase applied and failed are the writes.
	 *
	 * @param ImportPreview $preview The preview.
	 *
	 * @return array<string, int>
	 */
	private function counts(ImportPreview $preview): array {
		$counts = [
			'total'   => $preview->getTotal(),
			'skipped' => $preview->getToSkip(),
			'refused' => $preview->getToRefuse(),
		];

		if ($this->commit === true) {
			return $counts + self::writtenCounts(preview: $preview);
		}

		return $counts + [
			'applied'   => $preview->getToCreate() + $preview->getToUpdate(),
			'processed' => $preview->getProcessed(),
		];
	}//end counts()

	/**
	 * The writing phase's counters: applied and failed are the writes.
	 *
	 * @param ImportPreview $preview The preview.
	 *
	 * @return array<string, int>
	 */
	private static function writtenCounts(ImportPreview $preview): array {
		return [
			'applied'   => $preview->getApplied(),
			'failed'    => $preview->getFailed(),
			'processed' => $preview->getApplied() + $preview->getFailed() + $preview->getToSkip() + $preview->getToRefuse(),
		];
	}//end writtenCounts()
}//end class
