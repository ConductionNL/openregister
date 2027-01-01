<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The case layer's store: two tables, additive only.
 *
 * `openregister_case_items` holds one row per plan-item INSTANCE, anchored to
 * an OpenRegister object by the same triple a flow run and a task already
 * carry (`object_uuid`, `register_id`, `schema_id`). This is the replacement
 * for the reference implementation's single `casePlanState` string: a plan
 * item is a row with its own state column, so "which cases have an active
 * item of type X" is an indexed query and two caseworkers completing two
 * different items never overwrite each other.
 *
 * Three deliberate absences, same rule as `openregister_tasks`:
 *
 * - NO `overdue`, `days_until_due` or `days_overdue` column. Deadlines are
 *   CARRIED (`due_at`, `expires_at`, `doorlooptijd`, `servicenorm`) and
 *   never computed on here; that is flow-business-timers' work.
 * - NO case entity and NO case id. The anchoring object IS the case.
 * - NO column on `openregister_tasks`: the link runs plan item -> task via
 *   `realisation_uuid`, never the other way.
 *
 * `openregister_case_item_audit` is append-only. Its mapper exposes no update
 * and no delete, and deleting a plan item does not cascade into it.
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
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the plan-item and plan-item-audit tables.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
 */
class Version1Date20260901150000 extends SimpleMigrationStep {

	/**
	 * The JSON file beside this migration that holds the plan-item table and the append-only audit table, in
	 * creation order: each with its columns (name => [type, options]) and its indexes (name => [columns,
	 * unique]), and a `comments` map that explains the column groups and indexes. Every table's primary key is
	 * `id`.
	 */
	private const TABLES_FILE = __DIR__ . '/case-plan-tables.json';

	/**
	 * Create both tables and their indexes, each only when it is missing.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Returns the ISchemaWrapper.
	 * @param array<string, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when nothing changed.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();

		$tables = (new MigrationData())->read(file: self::TABLES_FILE)['tables'];
		$missing = array_filter(array_keys($tables), static fn (string $name): bool => $schema->hasTable($name) === false);
		foreach ($missing as $tableName) {
			(new TableBlueprint(columns: $tables[$tableName]['columns'], indexes: $tables[$tableName]['indexes']))
				->createIn(schema: $schema, tableName: $tableName);
		}

		if ($missing !== []) {
			$output->info('Created the case-plan tables: ' . implode(', ', array_keys($tables)) . '.');
		}

		return $schema;
	}//end changeSchema()
}//end class
