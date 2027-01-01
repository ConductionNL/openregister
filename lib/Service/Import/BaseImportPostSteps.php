<?php

/**
 * BaseImportPostSteps: the history tables and saved views a whole-base import writes after its tables.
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

/**
 * Writes the history tables onto the audit trail and saves the base's record views once the tables are in.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
class BaseImportPostSteps {

	/**
	 * Constructor.
	 *
	 * @param BaseImportViews|null   $views   Saves the base's record views, or null where a test built the run without it.
	 * @param BaseImportHistory|null $history Writes history tables onto the audit trail, or null where a test built the run without it.
	 */
	public function __construct(private readonly ?BaseImportViews $views=null, private readonly ?BaseImportHistory $history=null) {
	}//end __construct()

	/**
	 * The history tables written onto the audit trail, as the report's `history` entry.
	 *
	 * @param BaseSet        $read The base as read, history tables included.
	 * @param BaseImportPass $pass The pass that imported the parents, and its user.
	 *
	 * @return array<string, mixed> `['history' => ...]`, or nothing when there is no history to write.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function historyReport(BaseSet $read, BaseImportPass $pass): array {
		$outcomes = $this->writeHistory(read: $read, pass: $pass);
		if ($outcomes === null) {
			return [];
		}

		return ['history' => $outcomes];
	}//end historyReport()

	/**
	 * The saved views, when the administrator asked for them, as the report's `views` entry.
	 *
	 * @param BaseStagedImport $staged The job, whose actor (or starter) owns the views.
	 * @param BaseImportPass   $pass   The pass: the base without its history tables, the register and schema ids.
	 *
	 * @return array<string, mixed> `['views' => ...]`, or nothing.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function views(BaseStagedImport $staged, BaseImportPass $pass): array {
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
	 * @param BaseSet        $read The base as read, history tables included.
	 * @param BaseImportPass $pass The pass that imported the parents, and its user.
	 *
	 * @return list<array{table: string, parent: string, entries: int, skipped: int}>|null The outcomes, or null
	 *         when the base has no history tables or no history writer is wired.
	 */
	private function writeHistory(BaseSet $read, BaseImportPass $pass): ?array {
		$history = BaseHistoryTables::detect(set: $read);
		if ($history === [] || $this->history === null) {
			return null;
		}

		$outcomes = [];
		foreach ($this->presentTables(read: $read, history: $history) as [$table, $entry]) {
			$outcomes[] = $this->history->write(
				write: new BaseHistoryWrite(table: $table, entry: $entry, source: $read->source, actor: $pass->user),
				pass: $pass
			);
		}

		return $outcomes;
	}//end writeHistory()

	/**
	 * The detected history tables the base holds, each with its entry, in detection order.
	 *
	 * @param BaseSet                                                $read    The base as read.
	 * @param array<string, array{parent: string, column: string}> $history The detected history tables, by name.
	 *
	 * @return list<array{0: BaseTable, 1: array{parent: string, column: string}}>
	 */
	private function presentTables(BaseSet $read, array $history): array {
		$present = [];
		foreach ($history as $name => $entry) {
			$table = $read->table(name: (string) $name);
			if ($table !== null) {
				$present[] = [$table, $entry];
			}
		}

		return $present;
	}//end presentTables()
}//end class
