<?php

/**
 * BaseImportWork: one queued whole-base import written, table by table.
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

use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;

/**
 * Writes one queued whole-base import: the register and schemas, every table in load order, the deferred links,
 * the history tables and the saved views, reporting progress on the job after each table.
 *
 * Split out of BaseImportRun (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class BaseImportWork {

	/**
	 * The bulk job records.
	 *
	 * @var RunRecordsInterface
	 */
	private readonly RunRecordsInterface $records;

	/**
	 * Reads, proposes and orders the base.
	 *
	 * @var BaseImportPlanner
	 */
	private readonly BaseImportPlanner $planner;

	/**
	 * Reads the export and writes the register and schemas the pass starts from.
	 *
	 * @var BaseImportStart
	 */
	private readonly BaseImportStart $start;

	/**
	 * Previews and commits each table, and writes its attachments.
	 *
	 * @var BaseTableImport
	 */
	private readonly BaseTableImport $tableImport;

	/**
	 * Writes the history tables and the saved views, and reports them.
	 *
	 * @var BaseImportReports
	 */
	private readonly BaseImportReports $reports;

	/**
	 * Constructor.
	 *
	 * @param BaseImportRunServices $services The job records, the planner and the writers.
	 * @param BaseImportExtras|null $extras   Views, attachments and history writers; null where a test built the run without them.
	 */
	public function __construct(BaseImportRunServices $services, ?BaseImportExtras $extras=null) {
		$this->records     = $services->records;
		$this->planner     = $services->planner;
		$this->start       = new BaseImportStart(
			planner: $services->planner,
			schemaWrite: new BaseSchemaWrite(
				transfer: $services->writers->transfer,
				configurations: $services->writers->configurations
			)
		);
		$this->tableImport = new BaseTableImport(
			previews: $services->writers->previews,
			rows: $services->writers->rows,
			files: $extras?->files
		);
		$this->reports     = new BaseImportReports(views: $extras?->views, history: $extras?->history);
	}//end __construct()

	/**
	 * Write the register, the schemas and every table.
	 *
	 * @param BaseStagedImport $staged The job, its staged export and the actor.
	 *
	 * @return array<string, mixed> The report.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function import(BaseStagedImport $staged): array {
		$read  = $this->start->read(parameters: $staged->parameters(), path: $staged->path);
		$set   = BaseHistoryTables::without(set: $read, history: BaseHistoryTables::detect(set: $read));
		$order = $this->planner->loadOrder(set: $set);
		$pass  = $this->start->pass(set: $set, staged: $staged);

		$report = [
			'register' => $pass->registerId,
			'schemas'  => $pass->schemaIds,
			'order'    => $order['order'],
			'tables'   => $this->importTables(pass: $pass, plan: ['order' => $order['order'], 'staged' => $staged]),
			'links'    => $pass->proposal['outcomes'],
		];

		return $report + $this->reports->of(read: $read, staged: $staged, pass: $pass);
	}//end import()

	/**
	 * Import every table in load order, reporting progress after each, then write the deferred links.
	 *
	 * @param BaseImportPass                                      $pass The run so far.
	 * @param array{order: list<string>, staged: BaseStagedImport} $plan The tables in load order, and the job with its staged export.
	 *
	 * @return list<array<string, mixed>> The table outcomes.
	 */
	private function importTables(BaseImportPass $pass, array $plan): array {
		$staged = $plan['staged'];
		$tables = [];
		foreach ($plan['order'] as $table) {
			$tables[] = $this->tableImport->import(step: new BaseTableStep(pass: $pass, table: $table, withDeferred: false, path: $staged->path));
			$this->progress(jobId: $staged->jobId(), tables: $tables);
		}

		foreach ($pass->pendingLinks() as $table) {
			$tables[] = $this->tableImport->import(step: new BaseTableStep(pass: $pass, table: $table, withDeferred: true));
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
