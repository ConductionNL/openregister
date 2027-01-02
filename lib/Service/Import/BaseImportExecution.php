<?php

/**
 * BaseImportExecution: writes the register, the schemas and every table of a staged whole-base import.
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

use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;

/**
 * Runs a staged whole-base import: the register and schemas first, then each table in dependency order.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
class BaseImportExecution {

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
	 * Constructor.
	 *
	 * @param BaseImportRunServices $services The job records, the queue, the planner and the writers.
	 * @param BaseImportParts       $parts    The schema writer, the table importer and the post steps.
	 */
	public function __construct(BaseImportRunServices $services, private readonly BaseImportParts $parts) {
		$this->records = $services->records;
		$this->planner = $services->planner;
	}//end __construct()

	/**
	 * Write the register, the schemas and every table.
	 *
	 * @param BaseStagedImport $staged The job, its staged export and the actor.
	 *
	 * @return array<string, mixed> The report.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function import(BaseStagedImport $staged): array {
		$read  = $this->readExport(parameters: $staged->parameters(), path: $staged->path);
		$set   = BaseHistoryTables::without(set: $read, history: BaseHistoryTables::detect(set: $read));
		$order = $this->planner->loadOrder(set: $set);
		$pass  = $this->newPass(set: $set, staged: $staged);

		$report = [
			'register' => $pass->registerId,
			'schemas'  => $pass->schemaIds,
			'order'    => $order['order'],
			'tables'   => $this->importTables(pass: $pass, staged: $staged),
			'links'    => $pass->proposal['outcomes'],
		];

		return $report + $this->parts->postSteps->historyReport(read: $read, pass: $pass) + $this->parts->postSteps->views(staged: $staged, pass: $pass);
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
		[$registerId, $schemaIds] = $this->parts->schemaWriter->writeSchemas(proposal: $proposal);

		return new BaseImportPass(
			set: $set,
			proposal: $proposal,
			target: new BaseImportTarget(registerId: $registerId, schemaIds: $schemaIds),
			mode: new BaseImportWriteMode(
				policy: (string) ($parameters['policy'] ?? ConflictPolicyNames::UPSERT),
				user: $staged->user
			)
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
		return BaseProposalOverrides::apply(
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
			$read = $read->firstRows(limit: BaseImportRun::TRIAL_ROWS);
		}

		return $read;
	}//end readExport()

	/**
	 * Import every table in load order, reporting progress after each, then write the deferred links.
	 *
	 * @param BaseImportPass   $pass   The run so far.
	 * @param BaseStagedImport $staged The job and its staged export.
	 *
	 * @return list<array<string, mixed>> The table outcomes.
	 */
	private function importTables(BaseImportPass $pass, BaseStagedImport $staged): array {
		$tables = [];
		foreach ($this->planner->loadOrder(set: $pass->set)['order'] as $table) {
			$step     = new BaseTableStep(pass: $pass, table: $table, withDeferred: false, path: $staged->path);
			$tables[] = $this->parts->tableImporter->importTable(step: $step);
			$this->progress(jobId: $staged->jobId(), tables: $tables);
		}

		foreach ($pass->pendingLinks() as $table) {
			$tables[] = $this->parts->tableImporter->importTable(step: new BaseTableStep(pass: $pass, table: $table, withDeferred: true));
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
