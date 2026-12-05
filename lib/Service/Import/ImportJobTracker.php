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

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapperInterface;
use OCA\OpenRegister\Db\ImportPreview;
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
	 * The job being kept in step, or null when no phase is tracked.
	 *
	 * @var BulkJob|null
	 */
	private ?BulkJob $job = null;

	/**
	 * Constructor.
	 *
	 * @param BulkJobMapperInterface $jobMapper The bulk job persistence.
	 */
	public function __construct(
		private readonly BulkJobMapperInterface $jobMapper,
	) {
	}//end __construct()

	/**
	 * Open a running bulk job for one phase of a preview.
	 *
	 * @param ImportPreview $preview The preview about to run.
	 * @param bool          $commit  True for the writing phase, false for the deciding one.
	 *
	 * @return BulkJob The running job.
	 */
	public function open(ImportPreview $preview, bool $commit): BulkJob {
		$action = self::ACTION_PREVIEW;
		if ($commit === true) {
			$action = self::ACTION_COMMIT;
		}

		$this->job = $this->jobMapper->createFromArray(
			[
				'action'        => $action,
				'parameters'    => ['policy' => $preview->getPolicy(), 'matchKey' => $preview->getMatchKey()],
				'selectionType' => BulkJob::SELECTION_FILE_ROWS,
				'selection'     => [
					'preview'    => $preview->getUuid(),
					'sourceName' => $preview->getSourceName(),
					'sourceHash' => $preview->getSourceHash(),
				],
				'registerId'    => $preview->getRegisterId(),
				'schemaId'      => $preview->getSchemaId(),
				'state'         => BulkJob::STATE_RUNNING,
				'total'         => $preview->getTotal(),
				'startedBy'     => $preview->getCreatedBy(),
			]
		);

		return $this->job;
	}//end open()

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
	 */
	public function progress(ImportPreview $preview): void {
		if ($this->job === null) {
			return;
		}

		if ($this->jobMapper->readState((int)$this->job->getId()) === BulkJob::STATE_CANCELLING) {
			throw new ImportCancelledException(message: 'The import was cancelled from its bulk job.');
		}

		self::copyCounts(job: $this->job, preview: $preview);
		$this->job = $this->jobMapper->save($this->job);
	}//end progress()

	/**
	 * Close the tracked job with the phase's outcome.
	 *
	 * @param ImportPreview  $preview The preview after the phase.
	 * @param Throwable|null $failure Why the phase stopped, or null when it finished.
	 *
	 * @return BulkJob|null The closed job, or null when no phase was tracked.
	 */
	public function close(ImportPreview $preview, ?Throwable $failure=null): ?BulkJob {
		if ($this->job === null) {
			return null;
		}

		$job = $this->job;
		$this->job = null;

		self::copyCounts(job: $job, preview: $preview);
		$job->setState(self::closingState(failure: $failure));
		$job->setReport(
			[
				'preview' => $preview->getUuid(),
				'state'   => $preview->getState(),
				'error'   => $failure?->getMessage(),
				'report'  => $preview->getReport(),
			]
		);

		return $this->jobMapper->save($job);
	}//end close()

	/**
	 * The state a phase ends the job in.
	 *
	 * @param Throwable|null $failure Why the phase stopped, or null.
	 *
	 * @return string The bulk job state.
	 */
	private static function closingState(?Throwable $failure): string {
		if ($failure instanceof ImportCancelledException) {
			return BulkJob::STATE_CANCELLED;
		}

		if ($failure !== null) {
			return BulkJob::STATE_FAILED;
		}

		return BulkJob::STATE_COMPLETED;
	}//end closingState()

	/**
	 * Map the preview's counters onto the job's.
	 *
	 * In the deciding phase a row counts as applied when it would be created
	 * or updated; in the writing phase applied and failed are the writes.
	 *
	 * @param BulkJob       $job     The job.
	 * @param ImportPreview $preview The preview.
	 *
	 * @return void
	 */
	private static function copyCounts(BulkJob $job, ImportPreview $preview): void {
		$job->setTotal($preview->getTotal());
		$job->setSkipped($preview->getToSkip());
		$job->setRefused($preview->getToRefuse());

		if ($job->getAction() === self::ACTION_COMMIT) {
			$job->setApplied($preview->getApplied());
			$job->setFailed($preview->getFailed());
			$job->setProcessed($preview->getApplied() + $preview->getFailed() + $preview->getToSkip() + $preview->getToRefuse());
			return;
		}

		$job->setApplied($preview->getToCreate() + $preview->getToUpdate());
		$job->setProcessed($preview->getProcessed());
	}//end copyCounts()
}//end class
