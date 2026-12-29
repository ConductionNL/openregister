<?php

/**
 * Create the data quality audit tables: the audits, their kept runs and the failing records.
 *
 * - `openregister_quality_audits`: a named population (register, schema,
 *   filters), a rule set, a tolerance and an optional schedule (REQ-RCN-003).
 * - `openregister_quality_audit_runs`: one row per run, with the tolerance AS
 *   IT STOOD, so a later change to the audit does not re-judge it (D-4).
 * - `openregister_quality_audit_failures`: the records that failed a run and
 *   the rules they failed, read a page at a time (ADR-009).
 *
 * Idempotent: every table is created only while it is missing.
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
 * @spec openspec/specs/data-quality-scoring/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Create the three quality audit tables.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */
class Version1Date20261114130000 extends TargetedMigrationStep {
	/**
	 * The JSON file beside this migration that holds the audit, run and failure tables, in creation order: each
	 * with its columns (name => [type, options]) and its indexes (name => [columns, unique]). Every table's
	 * primary key is `id`.
	 */
	private const TABLES_FILE = __DIR__ . '/quality-audit-tables.json';

	/**
	 * Create each quality audit table that is missing, in the file's order, and say so once when any was created.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();

		$tables  = (new MigrationData())->read(file: self::TABLES_FILE)['tables'];
		$missing = array_filter(array_keys($tables), static fn (string $name): bool => $schema->hasTable($name) === false);
		foreach ($missing as $tableName) {
			(new TableBlueprint(columns: $tables[$tableName]['columns'], indexes: $tables[$tableName]['indexes']))
				->createIn(schema: $schema, tableName: $tableName);
		}

		if ($missing !== []) {
			$output->info('Created the quality audit tables');
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
