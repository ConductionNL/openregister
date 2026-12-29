<?php

/**
 * Tier-2 analytics (NC Analytics) integration migration.
 *
 * Ensures the `openregister_analytics_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null, indexed)
 *  - register_id (bigint unsigned, not null, indexed)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - report_id (integer, not null) — `analytics_report` row id
 *  - report_title (string 255, not null) — cached report name
 *  - report_type (string 64, nullable) — cached report type/datasource
 *  - subheader (string 255, nullable) — cached report subheader
 *  - created_at (datetime, nullable) — cached report created timestamp
 *  - modified_at (datetime, nullable) — cached report modified timestamp
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any missing
 * Tier-2 columns. Companion to the Tier-2 talk/polls/email/forms/deck/flow/
 * photos link tables; the wrapping `AnalyticsLinkService` replaces the
 * `[or:{uuid}]` report-name marker convention used by the Tier-1
 * `AnalyticsProvider` with a proper persistence layer so links survive
 * report renames.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Tier-2 analytics-links table — create-or-extend.
 */
class Version1Date20260525180000 extends SimpleMigrationStep {
	/**
	 * The columns of a newly created table: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const CREATE_COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'object_uuid'  => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register_id'  => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'    => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'report_id'    => [Types::INTEGER, ['notnull' => true]],
		'report_title' => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'report_type'  => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
		'subheader'    => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'created_at'   => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'modified_at'  => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'linked_by'    => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'linked_at'    => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The columns an older openregister_analytics_links table may lack, in the order they are added:
	 * type, options and, for a column that gets one, the name of its index.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>, 2?: string}>
	 */
	private const ADDED_COLUMNS = [
		'schema_id' => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null], 'idx_analytics_schema'],
		'report_type' => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
		'subheader' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'created_at' => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'modified_at' => [Types::DATETIME, ['notnull' => false, 'default' => null]],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_analytics_links') === false) {
			$this->createAnalyticsLinksTable(schema: $schema, output: $output);
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable('openregister_analytics_links') === true) {
			$this->extendAnalyticsLinksTable(schema: $schema, output: $output);
		}

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the openregister_analytics_links table at the Tier-2 shape.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createAnalyticsLinksTable(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->createTable('openregister_analytics_links');

		foreach (self::CREATE_COLUMNS as $column => [$type, $options]) {
			$table->addColumn($column, $type, $options);
		}


		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['object_uuid', 'report_id'], 'idx_analytics_object_report');
		$table->addIndex(['object_uuid'], 'idx_analytics_object');
		$table->addIndex(['register_id'], 'idx_analytics_register');
		$table->addIndex(['schema_id'], 'idx_analytics_schema');

		$output->info('Created openregister_analytics_links table (Tier-2 schema)');
	}//end createAnalyticsLinksTable()

	/**
	 * Add any missing Tier-2 columns to an existing analytics_links table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when a column was added.
	 */
	private function extendAnalyticsLinksTable(ISchemaWrapper $schema, IOutput $output): bool {
		$table   = $schema->getTable('openregister_analytics_links');
		$missing = self::missingColumns(table: $table);

		foreach ($missing as $column => $spec) {
			$table->addColumn($column, $spec[0], $spec[1]);
			if (isset($spec[2]) === true) {
				$table->addIndex([$column], $spec[2]);
			}

			$output->info('Added ' . $column . ' column to openregister_analytics_links');
		}

		return ($missing !== []);
	}//end extendAnalyticsLinksTable()

	/**
	 * The Tier-2 columns the table does not have yet, with their specs.
	 *
	 * @param object $table The analytics links table (an ITable or a Doctrine Table).
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private static function missingColumns(object $table): array {
		return array_filter(
			self::ADDED_COLUMNS,
			fn (string $column): bool => $table->hasColumn($column) === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end missingColumns()
}//end class
