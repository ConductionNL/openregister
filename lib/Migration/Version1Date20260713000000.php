<?php

/**
 * Scheduled report store migration.
 *
 * Creates `openregister_scheduled_reports` — infrastructure DB state for the
 * scheduled-report-jobs feature. Each row is a recurring `ExportService`
 * export configuration owned by one user:
 *
 *  - id (bigint, PK, autoincrement)
 *  - owner (string 64, not null) — owning Nextcloud uid
 *  - name (string 255, not null) — user-facing label
 *  - register_id (bigint, not null) — target register
 *  - schema_id (bigint, nullable) — target schema (required for csv format)
 *  - filters (text, nullable) — opaque JSON `@self.*` filter map
 *  - format (string 16, not null) — csv|excel|pdf
 *  - schedule_type (string 16, not null) — daily|weekly|monthly
 *  - schedule_hour (smallint, not null) — 0-23
 *  - schedule_day_of_week (smallint, nullable) — 0-6, required when weekly
 *  - schedule_day_of_month (smallint, nullable) — 1-28, required when monthly
 *  - delivery_folder (string 512, not null) — default 'Reports/'
 *  - enabled (boolean, not null) — default true
 *  - last_run_at (datetime, nullable)
 *  - last_status (string 16, nullable) — success|failed
 *  - last_error (text, nullable)
 *  - created_at (datetime, not null)
 *  - updated_at (datetime, not null)
 *
 * Indexes:
 *  - (owner) — owner-scoped listing
 *  - (enabled) — ScheduledReportJob's candidate scan
 *
 * This is explicitly NOT an OpenRegister object/register (ADR-001): the rows
 * are scheduling config with no business meaning. Idempotent: creates the
 * table only when absent.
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
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create the openregister_scheduled_reports table.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
class Version1Date20260713000000 extends SimpleMigrationStep {
	/**
	 * The openregister_scheduled_reports table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/scheduled-reports-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_scheduled_reports') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_scheduled_reports');

		$output->info('Created openregister_scheduled_reports table');

		return $schema;
	}//end changeSchema()
}//end class
