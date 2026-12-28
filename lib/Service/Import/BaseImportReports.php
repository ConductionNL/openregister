<?php

/**
 * BaseImportReports: the history tables and saved views of a whole-base import, written and reported.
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

/**
 * Writes a base's history tables onto the audit trail and its views as saved views, and reports both.
 *
 * Split out of BaseImportRun (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class BaseImportReports {

	/**
	 * Constructor.
	 *
	 * @param BaseImportViews|null   $views   Saves the base's record views, or null where a test built the run without it.
	 * @param BaseImportHistory|null $history Writes history tables onto the audit trail, or null where a test built the run without it.
	 */
	public function __construct(
		private readonly ?BaseImportViews $views=null,
		private readonly ?BaseImportHistory $history=null,
	) {
	}//end __construct()

	/**
	 * The report's `history` and `views` entries, each only when there is something to write.
	 *
	 * @param BaseSet          $read   The base as read, history tables included.
	 * @param BaseStagedImport $staged The job, whose actor (or starter) owns the views.
	 * @param BaseImportPass   $pass   The pass that imported the parents.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function of(BaseSet $read, BaseStagedImport $staged, BaseImportPass $pass): array {
		return $this->historyReport(read: $read, pass: $pass) + $this->views(staged: $staged, pass: $pass);
	}//end of()

	/**
	 * The history tables written onto the audit trail, as the report's `history` entry.
	 *
	 * @param BaseSet        $read The base as read, history tables included.
	 * @param BaseImportPass $pass The pass that imported the parents, and its user.
	 *
	 * @return array<string, mixed> `['history' => ...]`, or nothing when there is no history to write.
	 */
	private function historyReport(BaseSet $read, BaseImportPass $pass): array {
		$history = BaseHistoryTables::detect(set: $read);
		if ($history === [] || $this->history === null) {
			return [];
		}

		return ['history' => $this->writeHistory(read: $read, history: $history, pass: $pass)];
	}//end historyReport()

	/**
	 * The saved views, when the administrator asked for them, as the report's `views` entry.
	 *
	 * @param BaseStagedImport $staged The job, whose actor (or starter) owns the views.
	 * @param BaseImportPass   $pass   The pass: the base without its history tables, the register and schema ids.
	 *
	 * @return array<string, mixed> `['views' => ...]`, or nothing.
	 */
	private function views(BaseStagedImport $staged, BaseImportPass $pass): array {
		if ((($staged->job['parameters']['views'] ?? false) !== true) || $this->views === null) {
			return [];
		}

		return [
			'views' => $this->views->save(
				set: $pass->set,
				registerId: $pass->registerId,
				schemaIds: $pass->schemaIds,
				owner: $staged->owner()
			),
		];
	}//end views()

	/**
	 * Write each history table's rows onto the audit trail of the records they describe.
	 *
	 * @param BaseSet                                              $read    The base as read, history tables included.
	 * @param array<string, array{parent: string, column: string}> $history The history tables found.
	 * @param BaseImportPass                                       $pass    The pass that imported the parents, and its user.
	 *
	 * @return list<array{table: string, parent: string, entries: int, skipped: int}>
	 */
	private function writeHistory(BaseSet $read, array $history, BaseImportPass $pass): array {
		$outcomes = [];
		foreach ($history as $name => $entry) {
			$table = $read->table(name: (string) $name);
			if ($table === null || $this->history === null) {
				continue;
			}

			$outcomes[] = $this->history->write(
				write: new BaseHistoryWrite(table: $table, entry: $entry, source: $read->source, actor: $pass->user),
				pass: $pass
			);
		}

		return $outcomes;
	}//end writeHistory()
}//end class
