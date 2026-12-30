<?php

/**
 * Tier-2 polls integration migration.
 *
 * Ensures the `openregister_poll_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null)
 *  - register_id (bigint unsigned, not null)
 *  - schema_id (bigint unsigned, nullable)
 *  - poll_id (bigint unsigned, not null)
 *  - poll_title (string 255, nullable)
 *  - poll_type (string 64, nullable)
 *  - deadline (datetime, nullable)
 *  - voter_count (bigint unsigned, nullable — cached tally)
 *  - option_count (bigint unsigned, nullable — cached tally)
 *  - closed (boolean, default false)
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any
 * missing Tier-2 columns.  Companion to the Tier-2 deck/forms/email
 * link tables; the wrapping `PollLinkService` replaces the title-marker
 * convention from the original PollsProvider with a proper persistence
 * layer so links survive title edits + don't pollute Polls' UX.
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
 * Tier-2 poll-links table — create-or-extend.
 */
class Version1Date20260525130000 extends SimpleMigrationStep {
	/**
	 * The table this step creates or extends.
	 */
	private const TABLE_NAME = 'openregister_poll_links';

	/**
	 * The Tier-2 poll columns after schema_id, in the order they are added.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const POLL_COLUMNS = [
		'poll_title'   => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'poll_type'    => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
		'deadline'     => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'voter_count'  => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'option_count' => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'closed'       => [Types::BOOLEAN, ['notnull' => true, 'default' => false]],
	];

	/**
	 * The columns of a freshly created table, in the order they are created.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const CREATE_COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'object_uuid'  => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register_id'  => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'    => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'poll_id'      => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'poll_title'   => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'poll_type'    => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
		'deadline'     => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'voter_count'  => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'option_count' => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'closed'       => [Types::BOOLEAN, ['notnull' => true, 'default' => false]],
		'linked_by'    => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'linked_at'    => [Types::DATETIME, ['notnull' => true]],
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
		if ($schema->hasTable('openregister_poll_links') === false) {
			$this->createPollLinksTable(schema: $schema, output: $output);
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable('openregister_poll_links') === true) {
			$this->extendPollLinksTable(schema: $schema, output: $output);
		}

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the openregister_poll_links table at the Tier-2 shape.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createPollLinksTable(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->createTable('openregister_poll_links');
		foreach (self::CREATE_COLUMNS as $name => [$type, $columnOptions]) {
			$table->addColumn($name, $type, $columnOptions);
		}

		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['object_uuid', 'poll_id'], 'idx_poll_object_poll');
		$table->addIndex(['object_uuid'], 'idx_poll_object');
		$table->addIndex(['poll_id'], 'idx_poll_poll');
		$table->addIndex(['schema_id'], 'idx_poll_schema');

		$output->info('Created openregister_poll_links table (Tier-2 schema)');
	}//end createPollLinksTable()

	/**
	 * Add any missing Tier-2 columns to an existing poll_links table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when a column was added.
	 */
	private function extendPollLinksTable(ISchemaWrapper $schema, IOutput $output): bool {
		$table   = $schema->getTable(self::TABLE_NAME);
		$changed = $this->addSchemaId(table: $table, output: $output);
		return ($this->addMissingColumns(output: $output, missing: ['table' => $table, 'columns' => self::POLL_COLUMNS]) || $changed);
	}//end extendPollLinksTable()

	/**
	 * Add the schema_id column with its index when the column is missing.
	 *
	 * @param object  $table  The poll links table (an ITable or a Doctrine Table).
	 * @param IOutput $output Migration output.
	 *
	 * @return bool True when the column was added.
	 */
	private function addSchemaId(object $table, IOutput $output): bool {
		if ($table->hasColumn('schema_id') === true) {
			return false;
		}

		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]);
		$table->addIndex(['schema_id'], 'idx_poll_schema');
		$output->info('Added schema_id column to openregister_poll_links');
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
