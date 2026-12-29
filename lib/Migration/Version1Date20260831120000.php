<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The fleet-generic task store: four tables, additive only.
 *
 * `openregister_tasks` is the ONE task the fleet gets instead of the 23
 * conflicting shapes inventoried on 2026-08-22. Three deliberate absences are
 * part of the schema, not omissions:
 *
 * - NO `overdue`, `days_until_due` or `days_overdue` column. Overdue is a
 *   clock-derived fact; three fleet schemas store it by hand today and it is
 *   wrong between writes. It is computed on read, always.
 * - NO app-named column. The nineteenth consuming entity kind is absorbed by
 *   `openregister_task_relations` with an INSERT, never a migration.
 * - NO closed database-level enum on `performer_type` or `state`: both are
 *   plain strings validated at the service boundary, so an additional
 *   performer type (an external portal party is already being added by an
 *   ADR-098 amendment) is a vocabulary change, not a migration.
 *
 * `openregister_task_candidates` is the index half of the candidate pool: the
 * `candidate_users`/`candidate_groups` JSON on the task is the readable
 * record, and these rows are what the pooled inbox joins against. One write
 * path maintains both inside one transaction (TaskService).
 *
 * `openregister_task_audit` is append-only. No update or delete path exists in
 * its mapper, and deleting a task does not cascade into it.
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
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use Doctrine\DBAL\Schema\Table;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the task, candidate-index, relation and audit tables.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
 */
class Version1Date20260831120000 extends SimpleMigrationStep {

	/**
	 * The JSON file beside this migration that holds the task, candidate, relation and audit tables, in creation
	 * order: each with its columns (name => [type, options]) and its indexes (name => [columns, unique]), and a
	 * `comments` map that explains the column groups and indexes. Every table's primary key is `id`.
	 */
	private const TABLES_FILE = __DIR__ . '/task-tables.json';

	/**
	 * Create the four task tables, each on its own when it is missing, in the file's order.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Returns the ISchemaWrapper.
	 * @param array<string, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();

		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === false) {
				(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			}
		}

		return $schema;
	}//end changeSchema()
}//end class
