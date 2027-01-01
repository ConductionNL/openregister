<?php

/**
 * Schema versioning & object migration — changelog + run tables.
 *
 * Creates three tables backing the schema-migration capability:
 *
 *  - openregister_schema_changelog: one classified entry per schema-version
 *    change (classification, typed change list, actor, acknowledgement).
 *  - openregister_schema_runs: revalidation / migration / rollback runs over
 *    a schema's object population (state machine, proposed definition, plan,
 *    progress counters, resumable cursor, summary report).
 *  - openregister_schema_run_entries: per-object result side table (outcome,
 *    message, pre/post content-version ids for rollback) so a run row stays
 *    small for large populations.
 *
 * Idempotent: each table is created only when absent.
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
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create the schema changelog and run tables.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
class Version1Date20260614120000 extends SimpleMigrationStep {
	/**
	 * The tables this migration creates, with their columns and indexes.
	 */
	private const TABLES_FILE = __DIR__ . '/schema-change-tables.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Each table is created only when it is missing, and reported when it is.
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === false) {
				$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
				$blueprint->createIn(schema: $schema, tableName: $tableName);
				$output->info("Created $tableName table");
			}
		}

		return $schema;
	}//end changeSchema()
}//end class
