<?php

/**
 * Keep an import run as a durable record: its lineage, its row outcomes and its prune.
 *
 * The import preview already is the run record (the file, its fingerprint,
 * the mapping, the policy, the actor, the moment and the counts). Four columns
 * make it one that survives itself:
 *
 * - `openregister_import_previews.cause_run`: the uuid of the run a retry was
 *   made from, so a retry is a new run naming the original (D-6).
 * - `openregister_import_previews.rows_pruned_at`: when the per-row detail was
 *   pruned, so a pruned run says so rather than reading as one with no rows (D-5).
 * - `openregister_import_preview_rows.source`: the row as it was submitted, so
 *   a failed row can be exported in that shape and loaded again.
 * - `openregister_import_preview_rows.outcome`: `written` or `failed` once a
 *   commit wrote the row or failed to.
 *
 * Idempotent: every column is added only while it is missing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Add the run lineage, the prune mark, the submitted row and the row outcome.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class Version1Date20261114120000 extends TargetedMigrationStep {
	private const PREVIEWS = 'openregister_import_previews';

	private const ROWS = 'openregister_import_preview_rows';

	/**
	 * The submitted row and its outcome, in the order they are added.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const ROW_COLUMNS = [
		'source'  => [Types::TEXT, ['notnull' => false]],
		'outcome' => [Types::STRING, ['notnull' => false, 'length' => 16]],
	];

	/**
	 * Add the four columns.
	 *
	 * @param IOutput              $output        Migration output.
	 * @param Closure              $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper The schema, changed or not: a null return drops the shared snapshot.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-import-leaves-a-durable-record-with-an-outcome-per-row-req-rcn-005
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		$changed = in_array(
			true,
			[
				$this->extendPreviews(schema: $schema),
				$schema->hasTable(self::ROWS) === true
					&& $this->addMissingColumns(table: $schema->getTable(self::ROWS), columns: self::ROW_COLUMNS) === true,
			],
			true
		);

		if ($changed === true) {
			$output->info('Added the import run lineage, prune mark, submitted row and row outcome columns');
		}

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add the run lineage column (with its index) and the prune mark to the previews table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 *
	 * @return bool True when a column was added.
	 */
	private function extendPreviews(ISchemaWrapper $schema): bool {
		if ($schema->hasTable(self::PREVIEWS) === false) {
			return false;
		}

		$table   = $schema->getTable(self::PREVIEWS);
		$changed = $this->addCauseRun(table: $table);

		if ($table->hasColumn('rows_pruned_at') === false) {
			$table->addColumn('rows_pruned_at', Types::DATETIME, ['notnull' => false]);
			$changed = true;
		}

		return $changed;
	}//end extendPreviews()

	/**
	 * Add the cause_run column and its index, when the column is missing.
	 *
	 * @param mixed $table The previews table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 *
	 * @return bool Whether the column was added.
	 */
	private function addCauseRun($table): bool {
		if ($table->hasColumn('cause_run') === true) {
			return false;
		}

		$table->addColumn('cause_run', Types::STRING, ['notnull' => false, 'length' => 36]);
		$table->addIndex(['cause_run'], 'idx_or_imprev_cause');
		return true;
	}//end addCauseRun()

	/**
	 * Add every column of the list that the table does not have yet, in list order.
	 *
	 * Untyped on purpose: Nextcloud 35 hands an ITable, Nextcloud 32-34 a Doctrine Table.
	 *
	 * @param object                                                  $table   The table (ITable or Doctrine Table).
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns Column name to type and options.
	 *
	 * @return bool True when a column was added.
	 */
	private function addMissingColumns(object $table, array $columns): bool {
		$changed = false;
		foreach ($columns as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$changed = true;
		}

		return $changed;
	}//end addMissingColumns()
}//end class
