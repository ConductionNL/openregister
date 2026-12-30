<?php

/**
 * Tier-2 email integration migration.
 *
 * Ensures the `openregister_email_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null)
 *  - register_id (bigint unsigned, not null)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - mail_account_id (int, not null)
 *  - mail_message_id (int, not null)
 *  - mail_message_uid (string 255, nullable)
 *  - subject (string 512, nullable)
 *  - sender (string 255, nullable)
 *  - mail_date (datetime, nullable)
 *  - metadata (text JSON, nullable)
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any
 * missing Tier-2 columns. Runs after Version1Date20260326100001
 * (which drops the Tier-1 table to honour the unfinished
 * linked-entity-types refactor); this migration re-creates the
 * table at the full Tier-2 shape so the Tier-2 email-link service
 * has a stable home until that refactor lands.
 *
 * Adds a composite unique index on
 * `(object_uuid, mail_account_id, mail_message_id, mail_message_uid)`
 * so the picker's "link existing" upsert is idempotent and the same
 * message is never linked twice to the same object — even across
 * differing UID values for the same account/message id (Mail re-syncs).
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
 * Tier-2 email-links table — create-or-extend.
 */
class Version1Date20260525100000 extends SimpleMigrationStep {
	/**
	 * The table this step creates or extends.
	 */
	private const TABLE_NAME = 'openregister_email_links';

	/**
	 * The Tier-2 email columns added after schema_id and its index, in the order they are added.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const EMAIL_COLUMNS = [
		'register_id' => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'mail_date'   => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'metadata'    => [Types::TEXT, ['notnull' => false, 'default' => null]],
	];

	/**
	 * The columns of a freshly created table, in the order they are created.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const CREATE_COLUMNS = [
		'id'               => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'object_uuid'      => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register_id'      => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'        => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'mail_account_id'  => [Types::INTEGER, ['notnull' => true]],
		'mail_message_id'  => [Types::INTEGER, ['notnull' => true]],
		'mail_message_uid' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'subject'          => [Types::STRING, ['notnull' => false, 'length' => 512, 'default' => null]],
		'sender'           => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'mail_date'        => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'metadata'         => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'linked_by'        => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'linked_at'        => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The plain indexes of a freshly created table, name to columns, in the order they are created.
	 *
	 * @var array<string, list<string>>
	 */
	private const CREATE_INDEXES = [
		'idx_email_object'          => ['object_uuid'],
		'idx_email_account_message' => ['mail_account_id', 'mail_message_id'],
		'idx_email_sender'          => ['sender'],
		'idx_email_schema'          => ['schema_id'],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_email_links') === false) {
			$this->createEmailLinksTable(schema: $schema, output: $output);
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable('openregister_email_links') === true) {
			$this->extendEmailLinksTable(schema: $schema, output: $output);
		}

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the openregister_email_links table at the Tier-2 shape.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 */
	private function createEmailLinksTable(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->createTable('openregister_email_links');
		foreach (self::CREATE_COLUMNS as $name => [$type, $columnOptions]) {
			$table->addColumn($name, $type, $columnOptions);
		}

		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(
			['object_uuid', 'mail_account_id', 'mail_message_id', 'mail_message_uid'],
			'idx_email_object_message'
		);
		foreach (self::CREATE_INDEXES as $indexName => $columns) {
			$table->addIndex($columns, $indexName);
		}

		$output->info('Created openregister_email_links table (Tier-2 schema)');
	}//end createEmailLinksTable()

	/**
	 * Add any missing Tier-2 columns/indexes to an existing email_links table.
	 *
	 * Each column is checked individually before being added so the
	 * migration is fully idempotent across deployments that retained
	 * the Tier-1 table (Version1Date20260326000000) without ever running
	 * the drop (Version1Date20260326100001).
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 * @param IOutput $output Migration output.
	 *
	 * @return bool True when a column or index was added.
	 */
	private function extendEmailLinksTable(ISchemaWrapper $schema, IOutput $output): bool {
		$table   = $schema->getTable(self::TABLE_NAME);
		$changed = $this->addSchemaId(table: $table, output: $output);
		$changed = ($this->addMissingColumns(output: $output, missing: ['table' => $table, 'columns' => self::EMAIL_COLUMNS]) || $changed);
		return ($this->addMessageIndex(table: $table, output: $output) || $changed);
	}//end extendEmailLinksTable()

	/**
	 * Add the schema_id column and its index, each when missing.
	 *
	 * @param object  $table  The email links table (an ITable or a Doctrine Table).
	 * @param IOutput $output Migration output.
	 *
	 * @return bool True when the column or the index was added.
	 */
	private function addSchemaId(object $table, IOutput $output): bool {
		$changed = false;
		if ($table->hasColumn('schema_id') === false) {
			$table->addColumn('schema_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]);
			$output->info('Added schema_id column to openregister_email_links');
			$changed = true;
		}

		if ($table->hasIndex('idx_email_schema') === false) {
			$table->addIndex(['schema_id'], 'idx_email_schema');
			$output->info('Added idx_email_schema index to openregister_email_links');
			$changed = true;
		}

		return $changed;
	}//end addSchemaId()

	/**
	 * Add the unique (object, account, message id, message uid) index when missing.
	 *
	 * @param object  $table  The email links table (an ITable or a Doctrine Table).
	 * @param IOutput $output Migration output.
	 *
	 * @return bool True when the index was added.
	 */
	private function addMessageIndex(object $table, IOutput $output): bool {
		if ($table->hasIndex('idx_email_object_message') === true) {
			return false;
		}

		$table->addUniqueIndex(['object_uuid', 'mail_account_id', 'mail_message_id', 'mail_message_uid'], 'idx_email_object_message');
		$output->info('Added idx_email_object_message unique index to openregister_email_links');
		return true;
	}//end addMessageIndex()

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
