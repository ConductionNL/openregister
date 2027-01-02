<?php

/**
 * BaseImportPass: a whole-base import in progress, and the rows it writes per table.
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

use OCP\IUser;

/**
 * The base, the confirmed proposal, where it was written, and which object
 * each source row became so far. Turns a table's rows into import rows keyed
 * by property, with every link written as the uuid of its target's object.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseImportPass {

	/**
	 * Object uuid by table and source row id.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $uuids = [];

	/**
	 * The tables whose first pass left a link out, by name.
	 *
	 * @var array<string, true>
	 */
	private array $pendingLinks = [];

	/**
	 * The register written.
	 *
	 * @var int
	 */
	public readonly int $registerId;

	/**
	 * The schema written per table.
	 *
	 * @var array<string, int>
	 */
	public readonly array $schemaIds;

	/**
	 * The conflict policy.
	 *
	 * @var string
	 */
	public readonly string $policy;

	/**
	 * The actor.
	 *
	 * @var IUser|null
	 */
	public readonly ?IUser $user;

	/**
	 * Constructor.
	 *
	 * @param BaseSet              $set        The base.
	 * @param array<string, mixed> $proposal   The confirmed proposal.
	 * @param BaseImportTarget     $target     The register and the schema per table written.
	 * @param BaseImportWriteMode  $mode       The conflict policy and the actor.
	 */
	public function __construct(
		public readonly BaseSet $set,
		public readonly array $proposal,
		BaseImportTarget $target,
		BaseImportWriteMode $mode,
	) {
		$this->registerId = $target->registerId;
		$this->schemaIds  = $target->schemaIds;
		$this->policy     = $mode->policy;
		$this->user       = $mode->user;
	}//end __construct()

	/**
	 * Remember which objects source rows of one table became; a row remembered again takes its new object.
	 *
	 * @param string                $table The table.
	 * @param array<string, string> $rows  The objects' uuids, by source row id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function remember(string $table, array $rows): void {
		$this->uuids[$table] = array_replace(($this->uuids[$table] ?? []), $rows);
	}//end remember()

	/**
	 * The uuid a row of a table was imported as, or null when it was not.
	 *
	 * @param string $table The source table.
	 * @param string $rowId The source row id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function uuidOf(string $table, string $rowId): ?string {
		return ($this->uuids[$table][$rowId] ?? null);
	}//end uuidOf()

	/**
	 * The tables that need a second pass for the links their first pass left out.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function pendingLinks(): array {
		return array_map('strval', array_keys($this->pendingLinks));
	}//end pendingLinks()

	/**
	 * A table's rows as import rows.
	 *
	 * A link into a table not written yet, or into the table itself, is left
	 * out unless `$withDeferred`; a link to a row that became no object is dropped.
	 *
	 * @param string $table        The table.
	 * @param bool   $withDeferred Whether this is the pass after every table is written.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function rowsOf(string $table, bool $withDeferred): array {
		$cells = $this->columnPlan(table: $table, withDeferred: $withDeferred);
		$rows  = [];
		foreach (($this->set->table(name: $table)->rows ?? []) as $rowId => $values) {
			$row = [BaseImportRun::SOURCE_ID => (string) $rowId];
			foreach ($cells as [$property, $column]) {
				$row[$property] = $this->cellValue(column: $column, value: ($values[$column->name] ?? null));
			}

			$rows[] = $row;
		}

		return $rows;
	}//end rowsOf()

	/**
	 * Which columns a pass writes, and under which property.
	 *
	 * A link into a table not written yet, or into the table itself, waits for
	 * the pass after every table is written; a table with rows is then marked pending.
	 *
	 * @param string $table        The table.
	 * @param bool   $withDeferred Whether this is the pass after every table is written.
	 *
	 * @return list<array{0: string, 1: BaseColumn}>
	 */
	private function columnPlan(string $table, bool $withDeferred): array {
		$source = $this->set->table(name: $table);
		$names  = (array) ($this->proposal['schemas'][$table]['columns'] ?? []);
		$cells  = [];
		foreach (($source->columns ?? []) as $column) {
			if ($withDeferred === false && $this->waitsForSecondPass(column: $column, table: $table) === true) {
				if (($source->rows ?? []) !== []) {
					$this->pendingLinks[$table] = true;
				}

				continue;
			}

			$cells[] = [(string) ($names[$column->name] ?? $column->name), $column];
		}

		return $cells;
	}//end columnPlan()

	/**
	 * Whether a column links into a table not written yet, or into its own table.
	 *
	 * @param BaseColumn $column The column.
	 * @param string     $table  The table the column is in.
	 *
	 * @return bool
	 */
	private function waitsForSecondPass(BaseColumn $column, string $table): bool {
		if ($column->isLink() === false) {
			return false;
		}

		$target = (string) $column->linkTable;
		return isset($this->uuids[$target]) === false || $target === $table;
	}//end waitsForSecondPass()

	/**
	 * One cell as the value an import row carries: file names, a plain value or the linked uuids.
	 *
	 * @param BaseColumn $column The column.
	 * @param mixed      $value  The source cell.
	 *
	 * @return mixed
	 */
	private function cellValue(BaseColumn $column, mixed $value): mixed {
		if ($column->type === BaseColumn::TYPE_FILE) {
			return BaseAttachments::names(cell: $value);
		}

		if ($column->isLink() === false) {
			return $value;
		}

		return $this->linked(column: $column, value: $value);
	}//end cellValue()

	/**
	 * The uuids a link cell's source ids became; one, or null, for a single link.
	 *
	 * @param BaseColumn $column The link column: its linked table and whether it holds several rows.
	 * @param mixed      $value  The source cell: one source row id or a list of them.
	 *
	 * @return list<string>|string|null
	 */
	private function linked(BaseColumn $column, mixed $value): array|string|null {
		$target = (string) $column->linkTable;
		$uuids  = [];
		foreach ((array) $value as $id) {
			$uuid = ($this->uuids[$target][(string) $id] ?? null);
			if ($uuid !== null) {
				$uuids[] = $uuid;
			}
		}

		if ($column->multiple === true) {
			return $uuids;
		}

		return ($uuids[0] ?? null);
	}//end linked()
}//end class
