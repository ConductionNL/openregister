<?php

/**
 * Bulk action jobs — the job table and its per-member outcome table.
 *
 * Creates two tables backing the bulk-action-jobs capability:
 *
 *  - openregister_bulk_jobs: one row per bulk act (action, selection, actor,
 *    justification, state machine, progress counters, resumable cursor and a
 *    summary report).
 *  - openregister_bulk_job_members: the per-object outcome side table, so a
 *    job row stays small whether the selection holds four objects or four
 *    thousand, and so a retry can tell an applied member from a pending one.
 *
 * Idempotent: each table is created only when absent.
 *
 * The columns and indexes are in bulk-job-tables.json. A member's `applied_at`,
 * not its outcome, is the idempotence key: a member the preview says would
 * apply still has to be walked by the commit, and only a real write stamps it,
 * so a retry skips exactly the members that were written (D-5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Create the bulk job and bulk job member tables.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
class Version1Date20260914210000 extends TargetedMigrationStep {
	/**
	 * The tables, in creation order: each table's columns as name => [type, options] and its indexes as
	 * name => [columns, unique]. The primary key is always `id`.
	 */
	private const TABLES_FILE = __DIR__.'/bulk-job-tables.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === false) {
				(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
				$output->info('Created '.$tableName.' table');
			}
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
