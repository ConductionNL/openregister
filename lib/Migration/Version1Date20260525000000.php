<?php

/**
 * Tier-2 deck integration migration.
 *
 * Ensures the `openregister_deck_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null)
 *  - register_id (bigint unsigned, not null)
 *  - schema_id (bigint unsigned, nullable)
 *  - board_id (bigint unsigned, not null)
 *  - stack_id (bigint unsigned, not null)
 *  - card_id (bigint unsigned, not null)
 *  - card_title (string 255, nullable)
 *  - due_date (datetime, nullable)
 *  - labels (text JSON, nullable)
 *  - assignees (text JSON, nullable)
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any
 * missing Tier-2 columns. Runs after Version1Date20260326100001
 * (which drops the Tier-1 table to honour the unfinished
 * linked-entity-types refactor); this migration re-creates the
 * table at the full Tier-2 shape so the Tier-2 deck-link service
 * has a stable home until that refactor lands.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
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
 * Tier-2 deck-links table — create-or-extend.
 */
class Version1Date20260525000000 extends SimpleMigrationStep {
	/**
	 * The columns of a newly created table, in order: name => [type, options].
	 */
	private const CREATE_COLUMNS = [
		'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'   => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'board_id'    => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'stack_id'    => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'card_id'     => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'card_title'  => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'due_date'    => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'labels'      => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'assignees'   => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'linked_by'   => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'linked_at'   => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The Tier-2 columns an older deck_links table may lack, after schema_id: name => [type, options].
	 */
	private const TIER_TWO_COLUMNS = [
		'due_date'  => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'labels'    => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'assignees' => [Types::TEXT, ['notnull' => false, 'default' => null]],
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
		if ($schema->hasTable('openregister_deck_links') === false) {
			$this->createDeckLinksTable(schema: $schema, output: $output);
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable('openregister_deck_links') === true) {
			$this->extendDeckLinksTable(schema: $schema, output: $output);
		}

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the openregister_deck_links table at the Tier-2 shape.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createDeckLinksTable(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->createTable('openregister_deck_links');

		foreach (self::CREATE_COLUMNS as $name => [$type, $options]) {
			$table->addColumn($name, $type, $options);
		}

		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['object_uuid', 'card_id'], 'idx_deck_object_card');
		$table->addIndex(['object_uuid'], 'idx_deck_object');
		$table->addIndex(['board_id'], 'idx_deck_board');
		$table->addIndex(['schema_id'], 'idx_deck_schema');

		$output->info('Created openregister_deck_links table (Tier-2 schema)');
	}//end createDeckLinksTable()

	/**
	 * Add any missing Tier-2 columns to an existing deck_links table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when a column was added.
	 */
	private function extendDeckLinksTable(ISchemaWrapper $schema, IOutput $output): bool {
		$table   = $schema->getTable('openregister_deck_links');
		$changed = $this->addSchemaId(table: $table, output: $output);
		foreach (self::TIER_TWO_COLUMNS as $name => [$type, $options]) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, $type, $options);
				$output->info("Added $name column to openregister_deck_links");
				$changed = true;
			}
		}

		return $changed;
	}//end extendDeckLinksTable()

	/**
	 * Add the schema_id column with its index when the column is missing.
	 *
	 * @param object  $table  The deck links table (an ITable or a Doctrine Table).
	 * @param IOutput $output Migration output.
	 *
	 * @return bool True when the column was added.
	 */
	private function addSchemaId(object $table, IOutput $output): bool {
		if ($table->hasColumn('schema_id') === true) {
			return false;
		}

		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]);
		$table->addIndex(['schema_id'], 'idx_deck_schema');
		$output->info('Added schema_id column to openregister_deck_links');
		return true;
	}//end addSchemaId()
}//end class
