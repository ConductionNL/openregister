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
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCP\BackgroundJob\IJobList;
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
	 * The prefix of a staged base export.
	 *
	 * @var string
	 */
	private const FILE_PREFIX = 'openregister-base-import-';

	/**
	 * How many rows per table a trial import writes.
	 *
	 * @var int
	 */
	public const TRIAL_ROWS = 100;

	/**
	 * How many skipped attachments per table the report names; the count covers all of them.
	 *
	 * @var int
	 */
	public const FILE_SKIPS_REPORTED = 50;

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
	 * The history and saved-views entries of the report.
	 *
	 * @var BaseImportReportParts
	 */
	private readonly BaseImportReportParts $reports;

	/**
	 * Writes the register and schemas.
	 *
	 * @var BaseImportSchemaWriter
	 */
	private readonly BaseImportSchemaWriter $schemaWriter;

	/**
	 * Imports each table.
	 *
	 * @var BaseTableImporter
	 */
	private readonly BaseTableImporter $tables;

	/**
	 * Constructor.
	 *
	 * @param BaseImportRunServices $services The job records, the queue, the planner and the writers.
	 * @param BaseImportExtras|null $extras   Views, attachments and history writers; null where a test built the run without them.
	 */
	public function __construct(BaseImportRunServices $services, ?BaseImportExtras $extras=null) {
		$this->records        = $services->records;
		$this->jobList        = $services->jobList;
		$this->planner        = $services->planner;
		$this->schemaWriter   = new BaseImportSchemaWriter(writers: $services->writers);
		$this->reports        = new BaseImportReportParts(views: $extras?->views, history: $extras?->history);
		$this->tables         = new BaseTableImporter(writers: $services->writers, files: $extras?->files);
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
			return array_map(static fn (int $rows): int => min($rows, self::TRIAL_ROWS), $tables);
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
			'action'        => self::ACTION,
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
		$staged = rtrim(sys_get_temp_dir(), '/').'/'.self::FILE_PREFIX.bin2hex(random_bytes(8));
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
			self::assertStaged(path: $path);
			$report = $this->import(staged: new BaseStagedImport(job: $job, path: $path, user: $user));
			$report['finishedAt'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
			$state = RunRecordsInterface::STATE_COMPLETED;
		} catch (Throwable $error) {
			$report = ['error' => $error->getMessage()];
			$state  = RunRecordsInterface::STATE_FAILED;
		} finally {
			@unlink($path);
		}

		return $this->records->save((int) $job['id'], ['state' => $state, 'report' => $report]);
	}//end run()

	/**
	 * Refuse a path that is not a staged base export that still exists.
	 *
	 * @param string $path The path the job names.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the staged export is gone.
	 */
	private static function assertStaged(string $path): void {
		if (str_starts_with(basename($path), self::FILE_PREFIX) === false || is_file($path) === false) {
			throw new InvalidArgumentException('The staged base export is gone.');
		}
	}//end assertStaged()

	/**
	 * Write the register, the schemas and every table.
	 *
	 * @param BaseStagedImport $staged The job, its staged export and the actor.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function import(BaseStagedImport $staged): array {
		$read  = $this->readExport(parameters: $staged->parameters(), path: $staged->path);
		$set   = BaseHistoryTables::without(set: $read, history: BaseHistoryTables::detect(set: $read));
		$order = $this->planner->loadOrder(set: $set);
		$pass  = $this->newPass(set: $set, staged: $staged);

		$report = [
			'register' => $pass->registerId,
			'schemas'  => $pass->schemaIds,
			'order'    => $order['order'],
			'tables'   => $this->importTables(pass: $pass, order: $order['order'], staged: $staged),
			'links'    => $pass->proposal['outcomes'],
		];

		return $report + $this->reports->historyReport(read: $read, pass: $pass) + $this->reports->views(staged: $staged, pass: $pass);
	}//end import()

	/**
	 * Propose the schemas with the administrator's changes, write them, and start the pass over the base.
	 *
	 * @param BaseSet          $set    The base without its history tables.
	 * @param BaseStagedImport $staged The job (its overrides and policy) and the actor.
	 *
	 * @return BaseImportPass
	 */
	private function newPass(BaseSet $set, BaseStagedImport $staged): BaseImportPass {
		$parameters = $staged->parameters();
		$proposal   = $this->proposal(set: $set, overrides: (array) ($parameters['overrides'] ?? []));
		[$registerId, $schemaIds] = $this->schemaWriter->writeSchemas(proposal: $proposal);

		return new BaseImportPass(
			set: $set,
			proposal: $proposal,
			registerId: $registerId,
			schemaIds: $schemaIds,
			policy: (string) ($parameters['policy'] ?? ConflictPolicyNames::UPSERT),
			user: $staged->user
		);
	}//end newPass()



	/**
	 * The proposal for the base, with the administrator's changes.
	 *
	 * @param BaseSet              $set       The base without its history tables.
	 * @param array<string, mixed> $overrides The changes.
	 *
	 * @return array<string, mixed>
	 */
	private function proposal(BaseSet $set, array $overrides): array {
		return BaseProposalOverrides::withOverrides(
			proposal: $this->planner->proposer()->propose(set: $set),
			overrides: $overrides
		);
	}//end proposal()

	/**
	 * Read the staged export, cut to TRIAL_ROWS rows per table for a trial.
	 *
	 * @param array<string, mixed> $parameters The job parameters.
	 * @param string               $path       The staged export.
	 *
	 * @return BaseSet
	 */
	private function readExport(array $parameters, string $path): BaseSet {
		$read = $this->planner->read(format: (string) $parameters['format'], filePath: $path);
		if (($parameters['trial'] ?? false) === true) {
			$read = $read->firstRows(limit: self::TRIAL_ROWS);
		}

		return $read;
	}//end readExport()

	/**
	 * Import every table in load order, reporting progress after each, then write the deferred links.
	 *
	 * @param BaseImportPass   $pass   The run so far.
	 * @param list<string>     $order  The tables in load order.
	 * @param BaseStagedImport $staged The job and its staged export.
	 *
	 * @return list<array<string, mixed>> The table outcomes.
	 */
	private function importTables(BaseImportPass $pass, array $order, BaseStagedImport $staged): array {
		$tables = [];
		foreach ($order as $table) {
			$tables[] = $this->tables->importTable(step: new BaseTableStep(pass: $pass, table: $table, withDeferred: false, path: $staged->path));
			$this->progress(jobId: $staged->jobId(), tables: $tables);
		}

		foreach ($pass->pendingLinks() as $table) {
			$tables[] = $this->tables->importTable(step: new BaseTableStep(pass: $pass, table: $table, withDeferred: true));
		}

		return $tables;
	}//end importTables()



















	/**
	 * Report progress after a table.
	 *
	 * @param int                        $jobId  The job.
	 * @param list<array<string, mixed>> $tables The table outcomes so far.
	 *
	 * @return void
	 */
	private function progress(int $jobId, array $tables): void {
		$counts = ['processed' => 0, 'applied' => 0, 'skipped' => 0, 'refused' => 0, 'failed' => 0];
		foreach ($tables as $table) {
			$counts['processed'] += ($table['applied'] + $table['failed'] + $table['skipped'] + $table['refused']);
			$counts['applied']   += $table['applied'];
			$counts['skipped']   += $table['skipped'];
			$counts['refused']   += $table['refused'];
			$counts['failed']    += $table['failed'];
		}

		$this->records->save($jobId, $counts + ['report' => ['tables' => $tables]]);
	}//end progress()
}//end class
