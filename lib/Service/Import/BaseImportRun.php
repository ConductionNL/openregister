<?php

/**
 * BaseImportRun: a confirmed base proposal written as a register, its schemas and one import per table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCP\IUser;
use Throwable;

/**
 * Runs a confirmed whole-base import as one `bulk-action-jobs` record (REQ-IPC-006).
 *
 * The register and its schemas go through the configuration import, each
 * schema carrying a `sourceRowId` property that holds the row's id in the
 * source product. Every table then goes through the preview and the conflict
 * policy of REQ-IPC-002/003 in dependency order, matched on `sourceRowId`, so
 * running the same base again updates rather than duplicates. A link is
 * written as the uuid of the object its target row became; a link into a
 * table that is not written yet (a cycle) or into the table itself is left out
 * of the first pass and written by a second, upserting pass once every table
 * is in. A link to a row
 * that is not in the export is dropped and named in the outcome.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
class BaseImportRun {

	/**
	 * The bulk job action of a whole-base import.
	 *
	 * @var string
	 */
	public const ACTION = 'import.base';

	/**
	 * The property every proposed schema gets for the source row id.
	 *
	 * @var string
	 */
	public const SOURCE_ID = 'sourceRowId';

	/**
	 * How many rows per table a trial import writes.
	 *
	 * @var int
	 */
	public const TRIAL_ROWS = 100;

	/**
	 * The bulk job records.
	 *
	 * @var RunRecordsInterface
	 */
	private readonly RunRecordsInterface $records;

	/**
	 * Checks, stages and queues a confirmed import.
	 *
	 * @var BaseImportQueue
	 */
	private readonly BaseImportQueue $queueing;

	/**
	 * Writes the register, the schemas, every table, the history and the views.
	 *
	 * @var BaseImportWork
	 */
	private readonly BaseImportWork $work;

	/**
	 * Constructor.
	 *
	 * @param BaseImportRunServices $services The job records, the queue, the planner and the writers.
	 * @param BaseImportExtras|null $extras   Views, attachments and history writers; null where a test built the run without them.
	 */
	public function __construct(BaseImportRunServices $services, ?BaseImportExtras $extras=null) {
		$this->records  = $services->records;
		$this->queueing = new BaseImportQueue(records: $services->records, jobList: $services->jobList, planner: $services->planner);
		$this->work     = new BaseImportWork(services: $services, extras: $extras);
	}//end __construct()

	/**
	 * Check the upload reads, stage it and queue the import.
	 *
	 * @param BaseImportUpload  $upload  The administrator confirming, the product format and the uploaded export's temp path.
	 * @param BaseImportOptions $options The proposal changes, the conflict policy (upsert when null), and whether
	 *                                   the import is a trial of TRIAL_ROWS rows per table and the views become saved views.
	 *
	 * @return array<string, mixed> The running job.
	 *
	 * @throws InvalidArgumentException When the export cannot be read or staged.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function queue(BaseImportUpload $upload, BaseImportOptions $options): array {
		return $this->queueing->queue(upload: $upload, options: $options);
	}//end queue()

	/**
	 * A running whole-base job, or null when there is none to run.
	 *
	 * @param int $id The job id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function runnable(int $id): ?array {
		$job = $this->records->find($id);
		if ($job === null || $job['action'] !== self::ACTION || $job['state'] !== RunRecordsInterface::STATE_RUNNING) {
			return null;
		}

		return $job;
	}//end runnable()

	/**
	 * Run a queued whole-base import to its end.
	 *
	 * @param array<string, mixed> $job  The job.
	 * @param IUser|null           $user The administrator who confirmed it.
	 *
	 * @return array<string, mixed> The completed or failed job.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Best-effort temp-file cleanup; a missing file must not fail it.
	 */
	public function run(array $job, ?IUser $user): array {
		$path = (string) ($job['selection']['path'] ?? '');
		try {
			$this->queueing->assertStaged(path: $path);
			$report = $this->work->import(staged: new BaseStagedImport(job: $job, path: $path, user: $user));
			$report['finishedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
			$state = RunRecordsInterface::STATE_COMPLETED;
		} catch (Throwable $error) {
			$report = ['error' => $error->getMessage()];
			$state  = RunRecordsInterface::STATE_FAILED;
		} finally {
			@unlink($path);
		}

		return $this->records->save((int) $job['id'], ['state' => $state, 'report' => $report]);
	}//end run()
}//end class
