<?php

/**
 * BaseImportPipeline: Writes the register, the schemas and every table of a staged base import.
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
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;

/**
 * Writes the register, the schemas and every table of a staged base import.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
class BaseImportPipeline {
	/**
	 * Reads the base and gives the load order.
	 *
	 * @var BaseImportPlanner
	 */
	private readonly BaseImportPlanner $planner;

	/**
	 * The job records.
	 *
	 * @var RunRecordsInterface
	 */
	private readonly RunRecordsInterface $records;

	/**
	 * Starts the pass.
	 *
	 * @var BaseImportPassStarter
	 */
	private readonly BaseImportPassStarter $starter;

	/**
	 * Imports each table.
	 *
	 * @var BaseTableImporter
	 */
	private readonly BaseTableImporter $tables;

	/**
	 * The history and saved-views entries of the report.
	 *
	 * @var BaseImportReportParts
	 */
	private readonly BaseImportReportParts $reports;

	/**
	 * Constructor.
	 *
	 * @param BaseImportRunServices $services The job records, the planner and the writers.
	 * @param BaseImportExtras|null $extras   Views, attachments and history writers; null where a test built the run without them.
	 *
	 * @return void
	 */
	public function __construct(BaseImportRunServices $services, ?BaseImportExtras $extras=null) {
		$this->planner = $services->planner;
		$this->records = $services->records;
		$this->starter = new BaseImportPassStarter(planner: $services->planner, schemaWriter: new BaseImportSchemaWriter(writers: $services->writers));
		$this->tables  = new BaseTableImporter(writers: $services->writers, files: $extras?->files);
		$this->reports = new BaseImportReportParts(views: $extras?->views, history: $extras?->history);
	}//end __construct()

	/**
	 * Write the register, the schemas and every table.
	 *
	 * @param BaseStagedImport $staged The job, its staged export and the actor.
	 *
	 * @return array<string, mixed> The report.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function import(BaseStagedImport $staged): array {
		$read  = $this->starter->readExport(parameters: $staged->parameters(), path: $staged->path);
		$set   = BaseHistoryTables::without(set: $read, history: BaseHistoryTables::detect(set: $read));
		$order = $this->planner->loadOrder(set: $set);
		$pass  = $this->starter->newPass(set: $set, staged: $staged);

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
