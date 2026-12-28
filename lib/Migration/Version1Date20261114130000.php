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
	 * The JSON file beside this migration that holds its three tables, in creation order (audits, runs,
	 * failures): each with its columns (name => [type, options]) and its indexes (name => [columns, unique]).
	 * Every table's primary key is `id`.
	 */
	private const TABLES_FILE = __DIR__ . '/quality-audit-tables.json';

	/**
	 * Create the tables.
	 *
	 * @param IOutput              $output        Migration output.
	 * @param Closure              $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper The schema, changed or not: a null return drops the shared snapshot.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema  = $schemaClosure();
		$created = false;

		// In file order, so the tables are created in the order they always were.
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === true) {
				continue;
			}

			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			$created = true;
		}

		if ($created === true) {
			$output->info('Created the quality audit tables');
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
