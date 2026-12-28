<?php

/**
 * Consolidated database migration for 7 new tables.
 *
 * Creates the following tables in a single idempotent migration:
 * - openregister_actions
 * - openregister_action_logs
 * - openregister_email_links
 * - openregister_contact_links
 * - openregister_deck_links
 * - openregister_selection_lists
 * - openregister_destruction_lists
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * Creates 7 tables: actions, action_logs, email_links, contact_links,
 * deck_links, selection_lists, destruction_lists.
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260326000000 extends SimpleMigrationStep {
	/**
	 * Each table this migration creates, in creation order: its columns (name => [type, options]) and its
	 * indexes (name => [columns, unique]), each in the order they are added. Every table's primary key is `id`.
	 *
	 * @var array<string, array{columns: array<string, array{0: string, 1: array}>, indexes: array<string, array{0: list<string>, 1: bool}>}>
	 */
	private const TABLES = [
		'openregister_actions' => [
			'columns' => [
				'id'               => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]],
				'uuid'             => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'name'             => [Types::STRING, ['notnull' => true, 'length' => 255]],
				'slug'             => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'description'      => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'version'          => [Types::STRING, ['notnull' => false, 'length' => 20, 'default' => '1.0.0']],
				'status'           => [Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'draft']],
				'event_type'       => [Types::TEXT, ['notnull' => true]],
				'engine'           => [Types::STRING, ['notnull' => true, 'length' => 50]],
				'workflow_id'      => [Types::STRING, ['notnull' => true, 'length' => 255]],
				'mode'             => [Types::STRING, ['notnull' => true, 'length' => 10, 'default' => 'sync']],
				'execution_order'  => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
				'timeout'          => [Types::INTEGER, ['notnull' => true, 'default' => 30]],
				'on_failure'       => [Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'reject']],
				'on_timeout'       => [Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'reject']],
				'on_engine_down'   => [Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'allow']],
				'filter_condition' => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'configuration'    => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'mapping'          => [Types::INTEGER, ['notnull' => false, 'default' => null]],
				'schemas'          => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'registers'        => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'schedule'         => [Types::STRING, ['notnull' => false, 'length' => 100, 'default' => null]],
				'max_retries'      => [Types::INTEGER, ['notnull' => true, 'default' => 3]],
				'retry_policy'     => [Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'exponential']],
				'enabled'          => [Types::BOOLEAN, ['notnull' => true, 'default' => true]],
				'owner'            => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
				'application'      => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
				'organisation'     => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
				'last_executed_at' => [Types::DATETIME, ['notnull' => false, 'default' => null]],
				'execution_count'  => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
				'success_count'    => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
				'failure_count'    => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
				'created'          => [Types::DATETIME, ['notnull' => true]],
				'updated'          => [Types::DATETIME, ['notnull' => true]],
				'deleted'          => [Types::DATETIME, ['notnull' => false, 'default' => null]],
			],
			'indexes' => [
				'or_actions_uuid_idx'     => [['uuid'], true],
				'or_actions_slug_idx'     => [['slug'], true],
				'or_actions_status_idx'   => [['status'], false],
				'or_actions_enabled_idx'  => [['enabled'], false],
				'or_actions_schedule_idx' => [['schedule'], false],
				'or_actions_deleted_idx'  => [['deleted'], false],
			],
		],
		'openregister_action_logs' => [
			'columns' => [
				'id'               => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]],
				'action_id'        => [Types::BIGINT, ['notnull' => true, 'length' => 20]],
				'action_uuid'      => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'event_type'       => [Types::STRING, ['notnull' => true, 'length' => 255]],
				'object_uuid'      => [Types::STRING, ['notnull' => false, 'length' => 36, 'default' => null]],
				'schema_id'        => [Types::INTEGER, ['notnull' => false, 'default' => null]],
				'register_id'      => [Types::INTEGER, ['notnull' => false, 'default' => null]],
				'engine'           => [Types::STRING, ['notnull' => true, 'length' => 50]],
				'workflow_id'      => [Types::STRING, ['notnull' => true, 'length' => 255]],
				'status'           => [Types::STRING, ['notnull' => true, 'length' => 20]],
				'duration_ms'      => [Types::INTEGER, ['notnull' => false, 'default' => null]],
				'request_payload'  => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'response_payload' => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'error_message'    => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'attempt'          => [Types::INTEGER, ['notnull' => true, 'default' => 1]],
				'created'          => [Types::DATETIME, ['notnull' => true]],
			],
			'indexes' => [
				'or_actlog_action_id_idx'   => [['action_id'], false],
				'or_actlog_action_uuid_idx' => [['action_uuid'], false],
				'or_actlog_object_uuid_idx' => [['object_uuid'], false],
				'or_actlog_status_idx'      => [['status'], false],
			],
		],
		'openregister_email_links' => [
			'columns' => [
				'id'               => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]],
				'mail_account_id'  => [Types::INTEGER, ['notnull' => true]],
				'mail_message_id'  => [Types::INTEGER, ['notnull' => true]],
				'mail_message_uid' => [Types::STRING, ['notnull' => false, 'length' => 255]],
				'subject'          => [Types::STRING, ['notnull' => false, 'length' => 512]],
				'sender'           => [Types::STRING, ['notnull' => false, 'length' => 255]],
				'mail_date'        => [Types::STRING, ['notnull' => false, 'length' => 64]],
				'object_uuid'      => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register_id'      => [Types::INTEGER, ['notnull' => true]],
				'schema_id'        => [Types::INTEGER, ['notnull' => false]],
				'linked_by'        => [Types::STRING, ['notnull' => false, 'length' => 64]],
				'linked_at'        => [Types::DATETIME, ['notnull' => false]],
			],
			'indexes' => [
				'email_links_msg_idx'    => [['mail_account_id', 'mail_message_id'], false],
				'email_links_sender_idx' => [['sender'], false],
				'email_links_obj_idx'    => [['object_uuid'], false],
				'email_links_unique_idx' => [['mail_account_id', 'mail_message_id', 'object_uuid'], true],
			],
		],
		'openregister_contact_links' => [
			'columns' => [
				'id'             => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'object_uuid'    => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register_id'    => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'contact_uid'    => [Types::STRING, ['notnull' => true, 'length' => 255]],
				'addressbook_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'contact_uri'    => [Types::STRING, ['notnull' => true, 'length' => 512]],
				'display_name'   => [Types::STRING, ['notnull' => false, 'length' => 255]],
				'email'          => [Types::STRING, ['notnull' => false, 'length' => 255]],
				'role'           => [Types::STRING, ['notnull' => false, 'length' => 64]],
				'linked_by'      => [Types::STRING, ['notnull' => true, 'length' => 64]],
				'linked_at'      => [Types::DATETIME, ['notnull' => true]],
			],
			'indexes' => [
				'idx_contact_object' => [['object_uuid'], false],
				'idx_contact_uid'    => [['contact_uid'], false],
				'idx_contact_role'   => [['role'], false],
			],
		],
		'openregister_deck_links' => [
			'columns' => [
				'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'board_id'    => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'stack_id'    => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'card_id'     => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
				'card_title'  => [Types::STRING, ['notnull' => false, 'length' => 255]],
				'linked_by'   => [Types::STRING, ['notnull' => true, 'length' => 64]],
				'linked_at'   => [Types::DATETIME, ['notnull' => true]],
			],
			'indexes' => [
				'idx_deck_object_card' => [['object_uuid', 'card_id'], true],
				'idx_deck_object'      => [['object_uuid'], false],
				'idx_deck_board'       => [['board_id'], false],
			],
		],
		'openregister_selection_lists' => [
			'columns' => [
				'id'               => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
				'uuid'             => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'category'         => [Types::STRING, ['notnull' => true, 'length' => 255]],
				'retention_years'  => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
				'action'           => [Types::STRING, ['notnull' => true, 'length' => 50, 'default' => 'vernietigen']],
				'description'      => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'schema_overrides' => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'JSON map of schema UUID to override retention years']],
				'organisation'     => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'created'          => [Types::DATETIME, ['notnull' => false, 'default' => null]],
				'updated'          => [Types::DATETIME, ['notnull' => false, 'default' => null]],
			],
			'indexes' => [
				'sl_uuid_idx'         => [['uuid'], true],
				'sl_category_idx'     => [['category'], false],
				'sl_organisation_idx' => [['organisation'], false],
			],
		],
		'openregister_destruction_lists' => [
			'columns' => [
				'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
				'uuid'         => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'name'         => [Types::STRING, ['notnull' => true, 'length' => 255]],
				'status'       => [Types::STRING, ['notnull' => true, 'length' => 50, 'default' => 'pending_review']],
				'objects'      => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'JSON array of object UUIDs']],
				'approved_by'  => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'approved_at'  => [Types::DATETIME, ['notnull' => false, 'default' => null]],
				'notes'        => [Types::TEXT, ['notnull' => false, 'default' => null]],
				'organisation' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				'created'      => [Types::DATETIME, ['notnull' => false, 'default' => null]],
				'updated'      => [Types::DATETIME, ['notnull' => false, 'default' => null]],
			],
			'indexes' => [
				'dl_uuid_idx'         => [['uuid'], true],
				'dl_status_idx'       => [['status'], false],
				'dl_organisation_idx' => [['organisation'], false],
			],
		],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null The updated schema or null if no changes
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Each step creates its table only when it is missing.
		foreach (array_keys(self::TABLES) as $tableName) {
			$this->createTable(schema: $schema, output: $output, tableName: $tableName);
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Create one of the TABLES when it is missing: its columns, the `id` primary key, then its indexes.
	 *
	 * @param ISchemaWrapper $schema    The schema wrapper
	 * @param IOutput        $output    Migration output
	 * @param string         $tableName The table, a key of TABLES
	 *
	 * @return bool True if table was created
	 */
	private function createTable(ISchemaWrapper $schema, IOutput $output, string $tableName): bool {
		if ($schema->hasTable($tableName) === true) {
			return false;
		}

		$table = $schema->createTable($tableName);
		foreach (self::TABLES[$tableName]['columns'] as $column => [$type, $options]) {
			$table->addColumn($column, $type, $options);
		}

		$table->setPrimaryKey(['id']);
		$this->addIndexes(table: $table, indexes: self::TABLES[$tableName]['indexes']);

		$output->info('Created ' . $tableName . ' table');

		return true;
	}//end createTable()

	/**
	 * Add each index to the table, unique or not, in the order given.
	 *
	 * @param object                                         $table   The table being created (ITable or Doctrine Table)
	 * @param array<string, array{0: list<string>, 1: bool}> $indexes Index name => [columns, unique]
	 *
	 * @return void
	 */
	private function addIndexes(object $table, array $indexes): void {
		foreach ($indexes as $name => [$columns, $unique]) {
			if ($unique === true) {
				$table->addUniqueIndex($columns, $name);
				continue;
			}

			$table->addIndex($columns, $name);
		}
	}//end addIndexes()
}//end class
