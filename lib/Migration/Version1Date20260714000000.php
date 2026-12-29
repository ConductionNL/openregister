<?php

/**
 * Scheduled report email-delivery migration.
 *
 * Adds two nullable/defaulted columns to the already-shipped
 * `openregister_scheduled_reports` table (see `Version1Date20260713000000`)
 * so a scheduled report can be delivered by email in addition to (or
 * instead of) Nextcloud Files:
 *
 *  - delivery_mode (string 16, not null, default 'files') — files|email|both.
 *    Defaulting to 'files' means every row created before this migration
 *    keeps its exact prior (Files-only) behaviour with no data migration.
 *  - recipients (text, nullable) — opaque JSON array of recipient email
 *    addresses. Null/empty means "the owner's own Nextcloud email address,
 *    resolved at run time" (see `ScheduledReportService::resolveRecipients()`).
 *
 * This is deliberately a separate migration file, not an edit to the
 * already-shipped `Version1Date20260713000000` — per the repo's migration
 * convention, a shipped migration is never edited after merge. Idempotent:
 * adds each column only when absent, and is a no-op entirely if the base
 * table doesn't exist yet (fresh installs get both columns from whichever
 * migration runs first via `hasColumn()` checks).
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
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Add `delivery_mode`/`recipients` columns to `openregister_scheduled_reports`.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
class Version1Date20260714000000 extends SimpleMigrationStep {

	/**
	 * The delivery columns, in order: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const DELIVERY_COLUMNS = [
		'delivery_mode' => [Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'files']],
		'recipients'    => [Types::TEXT, ['notnull' => false]],
	];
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

		if ($schema->hasTable(tableName: 'openregister_scheduled_reports') === false) {
			return $schema;
		}

		$changed = $this->addMissingColumns(table: $schema->getTable(tableName: 'openregister_scheduled_reports'));

		if ($changed === false) {
			return $schema;
		}

		$output->info('Added delivery_mode/recipients to openregister_scheduled_reports');

		return $schema;
	}//end changeSchema()

	/**
	 * Add the delivery columns the table lacks.
	 *
	 * @param mixed $table The scheduled reports table.
	 *
	 * @return bool Whether any column was added.
	 */
	private function addMissingColumns(mixed $table): bool {
		$changed = false;
		foreach (self::DELIVERY_COLUMNS as $name => [$typeName, $columnOptions]) {
			if ($table->hasColumn(name: $name) === false) {
				$table->addColumn(name: $name, typeName: $typeName, options: $columnOptions);
				$changed = true;
			}
		}

		return $changed;
	}//end addMissingColumns()
}//end class
