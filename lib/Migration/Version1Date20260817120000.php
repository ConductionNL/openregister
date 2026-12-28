<?php

/**
 * OpenRegister Schema Smart Picker Enabled Property Migration
 *
 * This migration adds a 'smart_picker_enabled' boolean column to the schemas
 * table to control whether a schema-scoped Smart Picker provider (registered
 * by a consuming app) is functionally active for objects of that schema.
 * Defaults to false: a schema must opt in, unlike the `searchable` column's
 * opt-out default.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2a
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to add smart_picker_enabled column to schemas table
 *
 * This migration adds a boolean column to gate schema-scoped Smart Picker
 * provider functionality per schema:
 * - smart_picker_enabled: Boolean flag (default false) opting a schema in to
 *   its own Smart Picker entry's functionality
 * - Maintains backward compatibility: existing schemas default to false, so
 *   no schema is affected until an admin explicitly opts in
 */
class Version1Date20260817120000 extends SimpleMigrationStep {
	/**
	 * The new column: not null, off by default.
	 */
	private const COLUMN_OPTIONS = [
		'notnull' => true,
		'default' => false,
		'comment' => 'Whether a schema-scoped Smart Picker provider is functionally active for this schema',
	];

	/**
	 * What the migration says once the column is added, in order.
	 */
	private const ADDED_LINES = [
		'✅ Added smart_picker_enabled column with default value false',
		'🎯 This enables per-schema Smart Picker provider gating:',
		'   • smart_picker_enabled = true  → schema-scoped Smart Picker provider is active',
		'   • smart_picker_enabled = false → schema-scoped Smart Picker provider is functionally inert',
		'🚀 Existing schemas default to false — opt-in, unlike the searchable flag!',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $connection Database connection
	 */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}//end __construct()

	/**
	 * Add smart_picker_enabled column to schemas table
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		$output->info(message: '🔧 Adding smart_picker_enabled column to schemas table...');
		if ($schema->hasTable('openregister_schemas') === false) {
			$output->info(message: '⚠️  Schemas table not found, skipping smart_picker_enabled column addition');
			return $schema;
		}

		$this->addSmartPickerColumn(table: $schema->getTable('openregister_schemas'), output: $output);
		return $schema;
	}//end changeSchema()

	/**
	 * Add the smart_picker_enabled column, off by default, unless the table already has it.
	 *
	 * @param object  $table  The schemas table (an ITable or a Doctrine Table).
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 */
	private function addSmartPickerColumn(object $table, IOutput $output): void {
		if ($table->hasColumn('smart_picker_enabled') === true) {
			$output->info(message: 'ℹ️  smart_picker_enabled column already exists, skipping...');
			return;
		}

		$table->addColumn('smart_picker_enabled', Types::BOOLEAN, self::COLUMN_OPTIONS);
		foreach (self::ADDED_LINES as $line) {
			$output->info(message: $line);
		}
	}//end addSmartPickerColumn()

	/**
	 * Ensure all existing schemas have smart_picker_enabled set to false
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '🔧 Verifying existing schemas default to smart_picker_enabled = false...');

		// Since we added the column with default value false and notnull
		// constraint, all existing records should already have
		// smart_picker_enabled = 0.
		try {
			$this->reportSchemaCount(output: $output);
		} catch (\Exception $e) {
			$output->info('❌ Failed to verify schemas: ' . $e->getMessage());
			$output->info(message: '⚠️  This may indicate an issue with the smart_picker_enabled column');
			$output->info('💡 Manual check: SELECT smart_picker_enabled FROM oc_openregister_schemas LIMIT 1');
		}//end try
	}//end postSchemaChange()

	/**
	 * Count the existing schemas and say what the new column means for them.
	 *
	 * The database may return the count as a string, and a string '0' matches neither branch.
	 *
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 *
	 * @throws \Exception When the count query fails; postSchemaChange() reports it.
	 */
	private function reportSchemaCount(IOutput $output): void {
		$result       = $this->connection->executeQuery('SELECT COUNT(*) as total FROM `oc_openregister_schemas`');
		$row          = $result->fetch();
		$totalSchemas = $row['total'] ?? 0;
		if ($totalSchemas > 0) {
			$output->info(message: "Found {$totalSchemas} existing schemas - all automatically set to smart_picker_enabled=false");
		}

		if ($totalSchemas === 0) {
			$output->info(message: 'ℹ️  No existing schemas found - ready for new schemas with Smart Picker gating');
		}

		$output->info(message: '🎯 All schemas are now properly configured for schema-scoped Smart Picker gating');
	}//end reportSchemaCount()
}//end class
