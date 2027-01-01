<?php

/**
 * BaseImportQueue: checks a base upload, stages it and queues the import as a bulk job.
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
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCP\BackgroundJob\IJobList;

/**
 * Stages a base export and queues its import as a `bulk-action-jobs` record.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
class BaseImportQueue {

	/**
	 * The bulk job records.
	 *
	 * @var RunRecordsInterface
	 */
	private readonly RunRecordsInterface $records;

	/**
	 * The background job queue.
	 *
	 * @var IJobList
	 */
	private readonly IJobList $jobList;

	/**
	 * Reads, proposes and orders the base.
	 *
	 * @var BaseImportPlanner
	 */
	private readonly BaseImportPlanner $planner;

	/**
	 * Constructor.
	 *
	 * @param BaseImportRunServices $services The job records, the queue, the planner and the writers.
	 */
	public function __construct(BaseImportRunServices $services) {
		$this->records = $services->records;
		$this->jobList = $services->jobList;
		$this->planner = $services->planner;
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
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function queue(BaseImportUpload $upload, BaseImportOptions $options): array {
		$plan   = $this->planner->plan(format: $upload->format, filePath: $upload->filePath);
		$tables = self::queuedTables(tables: $plan['tables'], trial: $options->trial);
		$staged = self::stage(filePath: $upload->filePath);
		$job    = $this->records->open(
			self::jobRecord(format: (string) $plan['format'], options: $options) + [
				'selection' => ['path' => $staged, 'tables' => $tables],
				'state'     => RunRecordsInterface::STATE_RUNNING,
				'total'     => array_sum($tables),
				'startedBy' => $upload->uid,
			]
		);
		$this->enqueue(job: $job);

		return $job;
	}//end queue()

	/**
	 * The rows per table the job will import: at most TRIAL_ROWS each for a trial.
	 *
	 * @param array<string, int> $tables The rows per table the planner counted.
	 * @param bool               $trial  Whether the import is a trial.
	 *
	 * @return array<string, int>
	 */
	private static function queuedTables(array $tables, bool $trial): array {
		if ($trial === true) {
			return array_map(static fn (int $rows): int => min($rows, BaseImportRun::TRIAL_ROWS), $tables);
		}

		return $tables;
	}//end queuedTables()

	/**
	 * The fixed head of the job record: its action, parameters and selection type.
	 *
	 * @param string            $format  The product format the planner read.
	 * @param BaseImportOptions $options The administrator's choices.
	 *
	 * @return array<string, mixed>
	 */
	private static function jobRecord(string $format, BaseImportOptions $options): array {
		return [
			'action'        => BaseImportRun::ACTION,
			'parameters'    => self::jobParameters(format: $format, options: $options),
			'selectionType' => RunRecordsInterface::SELECTION_FILE_ROWS,
		];
	}//end jobRecord()

	/**
	 * Put the job on the background runner's base phase.
	 *
	 * @param array<string, mixed> $job The opened job.
	 *
	 * @return void
	 */
	private function enqueue(array $job): void {
		$this->jobList->add(
			ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER,
			['phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_BASE, 'job_id' => $job['id']]
		);
	}//end enqueue()

	/**
	 * Copy the uploaded export to a temp file the background run reads.
	 *
	 * @param string $filePath The uploaded export's temp path.
	 *
	 * @return string The staged copy.
	 *
	 * @throws InvalidArgumentException When the copy fails.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) A failed copy is checked and answered; @ silences its warning.
	 */
	private static function stage(string $filePath): string {
		$staged = rtrim(sys_get_temp_dir(), '/').'/'.BaseImportRun::FILE_PREFIX.bin2hex(random_bytes(8));
		if (@copy($filePath, $staged) === false) {
			throw new InvalidArgumentException('The base export could not be staged for the import.');
		}

		return $staged;
	}//end stage()

	/**
	 * The parameters the background run reads back from the job.
	 *
	 * @param string            $format  The product format the planner read.
	 * @param BaseImportOptions $options The administrator's choices.
	 *
	 * @return array<string, mixed>
	 */
	private static function jobParameters(string $format, BaseImportOptions $options): array {
		return [
			'format'    => $format,
			'overrides' => $options->overrides,
			'policy'    => ConflictPolicy::resolve(policy: $options->policy),
			'trial'     => $options->trial,
			'views'     => $options->views,
		];
	}//end jobParameters()
}//end class
