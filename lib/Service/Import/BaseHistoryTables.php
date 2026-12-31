<?php

/**
 * BaseHistoryTables: finds a base's history tables and leaves them out of the import.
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

/**
 * A history table becomes the audit trail of the records it describes, not a type of its own.
 *
 * The rule is deliberately narrow (DECISION launchpad lane, 5 Dec 2026): a table
 * counts as history only when its name says so (history, geschiedenis,
 * wijziging, logboek, log) AND it has exactly one link column, pointing at
 * another table of the base that is not itself history. Anything else is
 * imported as an ordinary type, so a false negative costs a type, never data.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class BaseHistoryTables {

	/**
	 * Names that mark a history table, matched case-insensitively.
	 */
	private const NAME = '/histor|geschiedenis|wijziging|logboek|(^|[^a-z])log([^a-z]|$)/i';

	/**
	 * The history tables of a base, each with its parent table and the link column to it.
	 *
	 * @param BaseSet $set The read base.
	 *
	 * @return array<string, array{parent: string, column: string}> Keyed by history table name.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function detect(BaseSet $set): array {
		$history = [];
		foreach ($set->tables as $name => $table) {
			if (preg_match(self::NAME, (string) $name) !== 1) {
				continue;
			}

			$links = array_values(array_filter($table->columns, static fn (BaseColumn $column): bool => $column->isLink() === true));
			if (count($links) !== 1 || $links[0]->linkTable === (string) $name) {
				continue;
			}

			$history[(string) $name] = ['parent' => (string) $links[0]->linkTable, 'column' => $links[0]->name];
		}

		// A parent that is history itself would leave its rows nowhere to land.
		return array_filter($history, static fn (array $entry): bool => isset($history[$entry['parent']]) === false);
	}//end detect()

	/**
	 * The base without its history tables, and without the link columns other tables have to them.
	 *
	 * @param BaseSet                                              $set     The read base.
	 * @param array<string, array{parent: string, column: string}> $history What detect() found.
	 *
	 * @return BaseSet
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function without(BaseSet $set, array $history): BaseSet {
		if ($history === []) {
			return $set;
		}

		$tables = [];
		foreach ($set->tables as $name => $table) {
			if (isset($history[(string) $name]) === true) {
				continue;
			}

			$tables[] = self::withoutHistoryLinks(table: $table, history: $history);
		}

		return new BaseSet(name: $set->name, source: $set->source, tables: $tables);
	}//end without()

	/**
	 * A table without the link columns that point at a history table.
	 *
	 * @param BaseTable                                            $table   The table.
	 * @param array<string, array{parent: string, column: string}> $history What detect() found.
	 *
	 * @return BaseTable
	 */
	private static function withoutHistoryLinks(BaseTable $table, array $history): BaseTable {
		$columns = array_values(
			array_filter(
				$table->columns,
				static fn (BaseColumn $column): bool => $column->isLink() === false || isset($history[(string) $column->linkTable]) === false
			)
		);

		return new BaseTable(name: $table->name, columns: $columns, rows: $table->rows, views: $table->views);
	}//end withoutHistoryLinks()

	/**
	 * What step 2 shows for each history table: its parent and its row count.
	 *
	 * @param BaseSet                                              $set     The read base.
	 * @param array<string, array{parent: string, column: string}> $history What detect() found.
	 *
	 * @return array<string, array{parent: string, rows: int}>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function summary(BaseSet $set, array $history): array {
		$summary = [];
		foreach ($history as $name => $entry) {
			$summary[$name] = ['parent' => $entry['parent'], 'rows' => count($set->table(name: $name)->rows ?? [])];
		}

		return $summary;
	}//end summary()
}//end class
