<?php

/**
 * Import preview and conflict policy — the preview record and its row outcomes.
 *
 * Creates two tables backing the previewed import:
 *
 *  - openregister_import_previews: one row per previewed import (target
 *    register and schema, the declared conflict policy and match key, the
 *    source file's name, format and hash, the state machine, the four counts
 *    and a summary report).
 *  - openregister_import_preview_rows: the per-row decision, so a preview row
 *    stays small whether the file holds twelve rows or twelve thousand, and so
 *    the commit can apply exactly the decisions the preview made.
 *
 * Idempotent: each table is created only when absent.
 *
 * The columns and indexes are in import-preview-tables.json. Notes on three of
 * them: `source_hash` is the identity of the file the decisions describe, and a
 * commit naming a different hash is refused (D-1); a row's position is
 * `source_row` because `row_number` is a reserved word Doctrine does not quote
 * on MariaDB; `candidates` holds every object the match key hit, so a row
 * matching two objects is refused naming both (D-3); and `applied_at` is the
 * idempotence key, stamped only by a real write, so a retried commit writes
 * only the rows that were not.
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
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Create the import preview and import preview row tables.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class Version1Date20260915050000 extends TargetedMigrationStep {
	/**
	 * The tables, in creation order: each table's columns as name => [type, options] and its indexes as
	 * name => [columns, unique]. The primary key is always `id`.
	 */
	private const TABLES_FILE = __DIR__.'/import-preview-tables.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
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
