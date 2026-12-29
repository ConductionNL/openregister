<?php

/**
 * Tier-2 bookmarks integration migration.
 *
 * Ensures the `openregister_bookmark_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null)
 *  - register_id (bigint unsigned, not null)
 *  - schema_id (bigint unsigned, nullable)
 *  - bookmark_id (bigint unsigned, not null)
 *  - title (string 512, nullable)
 *  - url (text, nullable)
 *  - description (text, nullable)
 *  - tags (json, nullable)
 *  - added_at (datetime, nullable)
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Composite unique on (object_uuid, bookmark_id). Idempotent: creates the
 * table if missing, otherwise adds any missing Tier-2 columns. Companion
 * to the Tier-2 deck/forms/poll link tables; the wrapping
 * `BookmarkLinkService` replaces the `or:{uuid}` tag-marker convention
 * from the original BookmarksProvider with a proper persistence layer so
 * links survive Bookmarks tag edits and don't pollute Bookmarks' UX.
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
 * Tier-2 bookmark-links table — create-or-extend.
 */
class Version1Date20260525140000 extends SimpleMigrationStep {
	/**
	 * The columns of a newly created table, in order: name => [type, options].
	 */
	private const CREATE_COLUMNS = [
		'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'   => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'bookmark_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'title'       => [Types::STRING, ['notnull' => false, 'length' => 512, 'default' => null]],
		'url'         => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'description' => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'tags'        => [Types::JSON, ['notnull' => false, 'default' => null]],
		'added_at'    => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'linked_by'   => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'linked_at'   => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The table this step creates or extends.
	 */
	private const TABLE_NAME = 'openregister_bookmark_links';

	/**
	 * The Tier-2 bookmark columns after schema_id, in the order they are added.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const BOOKMARK_COLUMNS = [
		'title'       => [Types::STRING, ['notnull' => false, 'length' => 512, 'default' => null]],
		'url'         => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'description' => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'tags'        => [Types::JSON, ['notnull' => false, 'default' => null]],
		'added_at'    => [Types::DATETIME, ['notnull' => false, 'default' => null]],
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
		if ($schema->hasTable('openregister_bookmark_links') === false) {
			$this->createBookmarkLinksTable(schema: $schema, output: $output);
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable('openregister_bookmark_links') === true) {
			$this->extendBookmarkLinksTable(schema: $schema, output: $output);
		}

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the openregister_bookmark_links table at the Tier-2 shape.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createBookmarkLinksTable(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->createTable('openregister_bookmark_links');

		foreach (self::CREATE_COLUMNS as $name => [$type, $options]) {
			$table->addColumn($name, $type, $options);
		}

		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['object_uuid', 'bookmark_id'], 'idx_bm_object_bm');
		$table->addIndex(['object_uuid'], 'idx_bm_object');
		$table->addIndex(['register_id'], 'idx_bm_register');
		$table->addIndex(['schema_id'], 'idx_bm_schema');
		$table->addIndex(['bookmark_id'], 'idx_bm_bookmark');

		$output->info('Created openregister_bookmark_links table (Tier-2 schema)');
	}//end createBookmarkLinksTable()

	/**
	 * Add any missing Tier-2 columns to an existing bookmark_links table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when a column was added.
	 */
	private function extendBookmarkLinksTable(ISchemaWrapper $schema, IOutput $output): bool {
		$table   = $schema->getTable(self::TABLE_NAME);
		$changed = $this->addSchemaId(table: $table, output: $output);

		// The other Tier-2 columns are added whether or not schema_id was.
		return $this->addMissingColumns(output: $output, missing: ['table' => $table, 'columns' => self::BOOKMARK_COLUMNS]) === true || $changed;
	}//end extendBookmarkLinksTable()

	/**
	 * Add the schema_id column with its index when the column is missing.
	 *
	 * @param object  $table  The bookmark links table (an ITable or a Doctrine Table).
	 * @param IOutput $output Migration output.
	 *
	 * @return bool True when the column was added.
	 */
	private function addSchemaId(object $table, IOutput $output): bool {
		if ($table->hasColumn('schema_id') === true) {
			return false;
		}

		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]);
		$table->addIndex(['schema_id'], 'idx_bm_schema');
		$output->info('Added schema_id column to openregister_bookmark_links');
		return true;
	}//end addSchemaId()

	/**
	 * Add every column of the list that the table does not have yet, in list order.
	 *
	 * Untyped on purpose: Nextcloud 35 hands an ITable, Nextcloud 32-34 a Doctrine
	 * Table. Both answer hasColumn() and addColumn().
	 *
	 * @param IOutput              $output  Migration output.
	 * @param array<string, mixed> $missing The table (`table`, an ITable or Doctrine Table) and its columns
	 *                                      (`columns`, column name to type and options).
	 *
	 * @psalm-param array{table: object, columns: array<string, array{0: string, 1: array<string, mixed>}>} $missing
	 *
	 * @return bool True when a column was added.
	 */
	private function addMissingColumns(IOutput $output, array $missing): bool {
		$table   = $missing['table'];
		$changed = false;
		foreach ($missing['columns'] as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$output->info('Added '.$name.' column to '.self::TABLE_NAME);
			$changed = true;
		}

		return $changed;
	}//end addMissingColumns()
}//end class
