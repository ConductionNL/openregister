<?php

/**
 * BaseImportHistory: writes a base's history rows onto the audit trail of the records they describe.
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

use OCA\OpenRegister\Kernel\Contracts\ObjectActivityAuditInterface;
use Throwable;

/**
 * One audit entry per history row, on the imported record its link points at.
 *
 * Entries are stamped at import time: the trail is hash-chained and cannot be
 * backdated, so the row's own date stays in the context with its other values.
 * A rollback leaves them, as the trail is append-only.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
class BaseImportHistory {

	public const ACTION = 'import.history';

	/**
	 * Constructor.
	 *
	 * @param ObjectActivityAuditInterface $trail Writes an entry on an object's audit trail, read in the system context.
	 */
	public function __construct(
		private readonly ObjectActivityAuditInterface $trail,
	) {
	}//end __construct()

	/**
	 * Write every row of one history table onto its parent record.
	 *
	 * @param BaseHistoryWrite $write The history table, its parent table and link column, the product the
	 *                                base came from and the importing user.
	 * @param BaseImportPass   $pass  The pass that imported the parent table.
	 *
	 * @return array{table: string, parent: string, entries: int, skipped: int}
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function write(BaseHistoryWrite $write, BaseImportPass $pass): array {
		$outcome = ['table' => $write->table->name, 'parent' => $write->entry['parent'], 'entries' => 0, 'skipped' => 0];
		foreach ($write->table->rows as $rowId => $values) {
			$counted           = $this->writeRow(write: $write, pass: $pass, rowId: $rowId, values: $values);
			$outcome[$counted] = ((int) $outcome[$counted] + 1);
		}

		return $outcome;
	}//end write()

	/**
	 * Write one history row onto its parent record.
	 *
	 * @param BaseHistoryWrite     $write  The history table, its parent table and link column, the product and the user.
	 * @param BaseImportPass       $pass   The pass that imported the parent table.
	 * @param int|string           $rowId  The history row's id.
	 * @param array<string, mixed> $values The history row's values.
	 *
	 * @return string The outcome count it adds to: `entries` when written, `skipped` otherwise.
	 */
	private function writeRow(BaseHistoryWrite $write, BaseImportPass $pass, int|string $rowId, array $values): string {
		$entry = $write->entry;
		$uuid  = $pass->uuidOf(table: $entry['parent'], rowId: $this->parentRowId(values: $values, column: $entry['column']));
		if ($uuid === null) {
			// The parent row was not imported (not in the export, refused, or past a trial's rows).
			return 'skipped';
		}

		unset($values[$entry['column']]);
		$context = $this->contextOf(write: $write, row: ['row' => (string) $rowId, 'values' => $values]);
		return $this->recordedAs(uuid: $uuid, context: $context);
	}//end writeRow()

	/**
	 * The parent row id a history row links to: the first id in its link column, '' without one.
	 *
	 * @param array<string, mixed> $values The history row's values.
	 * @param string               $column The link column.
	 *
	 * @return string
	 */
	private function parentRowId(array $values, string $column): string {
		$parentRow = (array) ($values[$column] ?? []);
		return (string) ($parentRow[0] ?? '');
	}//end parentRowId()

	/**
	 * The audit context of one history row.
	 *
	 * @param BaseHistoryWrite                                    $write The history table, the product and the importing user.
	 * @param array{row: string, values: array<string, mixed>} $row   The row id and its values without the link column.
	 *
	 * @return array<string, mixed>
	 */
	private function contextOf(BaseHistoryWrite $write, array $row): array {
		return [
			'source' => $write->source,
			'table' => $write->table->name,
			'row' => $row['row'],
			'values' => $row['values'],
			'importedBy' => $write->actor?->getUID(),
			'importedByName' => $write->actor?->getDisplayName(),
		];
	}//end contextOf()

	/**
	 * Record one history entry on the parent's audit trail.
	 *
	 * @param string               $uuid    The parent object.
	 * @param array<string, mixed> $context The entry's context.
	 *
	 * @return string The outcome count it adds to: `entries` when written, `skipped` when the write failed.
	 */
	private function recordedAs(string $uuid, array $context): string {
		try {
			$this->trail->record(objectUuid: $uuid, action: self::ACTION, context: $context);
		} catch (Throwable) {
			return 'skipped';
		}

		return 'entries';
	}//end recordedAs()
}//end class
