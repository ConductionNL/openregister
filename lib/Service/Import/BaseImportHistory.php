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
	 * @param BaseTable                 $table   The history table.
	 * @param array{parent: string, column: string} $entry The parent table and the link column to it.
	 * @param BaseImportPass            $pass    The pass that imported the parent table.
	 * @param string                    $source  The product the base came from.
	 * @param string|null               $actorId The importing user.
	 * @param string|null               $actorName The importing user's display name.
	 *
	 * @return array{table: string, parent: string, entries: int, skipped: int}
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function write(
		BaseTable $table,
		array $entry,
		BaseImportPass $pass,
		string $source,
		?string $actorId=null,
		?string $actorName=null
	): array {
		$outcome = ['table' => $table->name, 'parent' => $entry['parent'], 'entries' => 0, 'skipped' => 0];
		foreach ($table->rows as $rowId => $values) {
			$parentRow = (array) ($values[$entry['column']] ?? []);
			$uuid      = $pass->uuidOf(table: $entry['parent'], rowId: (string) ($parentRow[0] ?? ''));
			if ($uuid === null) {
				// The parent row was not imported (not in the export, refused, or past a trial's rows).
				$outcome['skipped']++;
				continue;
			}

			unset($values[$entry['column']]);
			try {
				$this->trail->record(
					objectUuid: $uuid,
					action: self::ACTION,
					context: [
						'source' => $source,
						'table' => $table->name,
						'row' => (string) $rowId,
						'values' => $values,
						'importedBy' => $actorId,
						'importedByName' => $actorName,
					]
				);
				$outcome['entries']++;
			} catch (Throwable) {
				$outcome['skipped']++;
			}
		}//end foreach

		return $outcome;
	}//end write()
}//end class
