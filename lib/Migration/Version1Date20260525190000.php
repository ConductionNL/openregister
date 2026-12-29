<?php

/**
 * Tier-2 maps (NC Maps / Location) integration migration.
 *
 * Ensures the `openregister_map_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null, indexed)
 *  - register_id (bigint unsigned, not null, indexed)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - favorite_id (integer, not null) — `maps_favorites` row id
 *  - name (string 255, not null) — cached POI name
 *  - category (string 255, nullable) — cached POI category
 *  - lat (double, not null) — cached latitude
 *  - lng (double, not null) — cached longitude
 *  - comment (text, nullable) — cached POI comment
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any missing
 * Tier-2 columns. Companion to the Tier-2 photos/talk/polls/email/forms/
 * deck/flow link tables; the wrapping `MapLinkService` replaces the
 * `[or:{uuid}]` favorite-name marker convention used by the wave-1
 * `MapsProvider` with a proper persistence layer so links survive POI
 * renames.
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
 * Tier-2 map-links table — create-or-extend.
 */
class Version1Date20260525190000 extends SimpleMigrationStep {
	/**
	 * The columns of a newly created table, in order: name => [type, options].
	 */
	private const CREATE_COLUMNS = [
		'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'   => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'favorite_id' => [Types::INTEGER, ['notnull' => true]],
		'name'        => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'category'    => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'lat'         => [Types::FLOAT, ['notnull' => true]],
		'lng'         => [Types::FLOAT, ['notnull' => true]],
		'comment'     => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'linked_by'   => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'linked_at'   => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The Tier-2 columns an older map_links table may lack, after schema_id: name => [type, options].
	 */
	private const TIER_TWO_COLUMNS = [
		'category' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'comment'  => [Types::TEXT, ['notnull' => false, 'default' => null]],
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
		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_map_links') === false) {
			$this->createMapLinksTable(schema: $schema, output: $output);
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable('openregister_map_links') === true) {
			$this->extendMapLinksTable(schema: $schema, output: $output);
		}

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the openregister_map_links table at the Tier-2 shape.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createMapLinksTable(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->createTable('openregister_map_links');

		foreach (self::CREATE_COLUMNS as $name => [$type, $options]) {
			$table->addColumn($name, $type, $options);
		}

		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['object_uuid', 'favorite_id'], 'idx_map_object_fav');
		$table->addIndex(['object_uuid'], 'idx_map_object');
		$table->addIndex(['register_id'], 'idx_map_register');
		$table->addIndex(['schema_id'], 'idx_map_schema');

		$output->info('Created openregister_map_links table (Tier-2 schema)');
	}//end createMapLinksTable()

	/**
	 * Add any missing Tier-2 columns to an existing map_links table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when a column was added.
	 */
	private function extendMapLinksTable(ISchemaWrapper $schema, IOutput $output): bool {
		$table   = $schema->getTable('openregister_map_links');
		$changed = $this->addSchemaId(table: $table, output: $output);
		foreach (self::TIER_TWO_COLUMNS as $name => [$type, $options]) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, $type, $options);
				$output->info("Added $name column to openregister_map_links");
				$changed = true;
			}
		}

		return $changed;
	}//end extendMapLinksTable()

	/**
	 * Add the schema_id column with its index when the column is missing.
	 *
	 * @param object  $table  The map links table (an ITable or a Doctrine Table).
	 * @param IOutput $output Migration output.
	 *
	 * @return bool True when the column was added.
	 */
	private function addSchemaId(object $table, IOutput $output): bool {
		if ($table->hasColumn('schema_id') === true) {
			return false;
		}

		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]);
		$table->addIndex(['schema_id'], 'idx_map_schema');
		$output->info('Added schema_id column to openregister_map_links');
		return true;
	}//end addSchemaId()
}//end class
