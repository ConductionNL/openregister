<?php

/**
 * OpenRegister Migration Version1Date20251105150000
 *
 * Create Conversations and Messages Tables.
 *
 * This migration creates the conversations and messages tables for AI chat functionality,
 * and adds new columns to the agents table for view-based filtering and access control.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to create conversations and messages tables
 *
 * Creates tables for:
 * - Conversations (with org, user, agent, soft delete)
 * - Messages (with role, content, sources)
 * - Updates agents table with view-based filtering and sharing
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20251105150000 extends SimpleMigrationStep {
	/**
	 * The JSON file beside this migration that holds the conversations and messages tables (name => {columns, indexes})
	 * and the agent columns it adds (name => [type, options]).
	 */
	private const TABLES_FILE = __DIR__ . '/conversation-tables.json';

	/**
	 * Create conversations and messages tables, update agents table
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		$this->createConversationsTable(schema: $schema, output: $output);
		$this->createMessagesTable(schema: $schema, output: $output);
		$this->extendAgentsTable(schema: $schema, output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Create the conversations table when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 * @param IOutput        $output Migration output.
	 *
	 * @return void
	 */
	private function createConversationsTable(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_conversations') === true) {
			return;
		}

		$output->info(message: '💬 Creating conversations table...');

		$definition = (new MigrationData())->read(file: self::TABLES_FILE)['tables']['openregister_conversations'];
		(new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']))
			->createIn(schema: $schema, tableName: 'openregister_conversations');

		$output->info(message: '✅ Conversations table created');
	}//end createConversationsTable()

	/**
	 * Create the messages table when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 * @param IOutput        $output Migration output.
	 *
	 * @return void
	 */
	private function createMessagesTable(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_messages') === true) {
			return;
		}

		$output->info(message: '💬 Creating messages table...');

		$definition = (new MigrationData())->read(file: self::TABLES_FILE)['tables']['openregister_messages'];
		$table      = (new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']))
			->createIn(schema: $schema, tableName: 'openregister_messages');
		$this->addConversationForeignKey(schema: $schema, table: $table);

		$output->info(message: '✅ Messages table created');
	}//end createMessagesTable()

	/**
	 * Point the messages table's conversation_id at the conversations table, deleting messages with it.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 * @param object         $table  The messages table (ITable or Doctrine Table).
	 *
	 * @return void
	 */
	private function addConversationForeignKey(ISchemaWrapper $schema, object $table): void {
		$table->addForeignKeyConstraint(
			$schema->getTable('openregister_conversations'),
			['conversation_id'],
			['id'],
			['onDelete' => 'CASCADE'],
			'messages_conversation_fk'
		);
	}//end addConversationForeignKey()

	/**
	 * Add the agent columns the agents table is missing, when that table exists.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper.
	 * @param IOutput        $output Migration output.
	 *
	 * @return void
	 */
	private function extendAgentsTable(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_agents') === false) {
			return;
		}

		$output->info(message: '🤖 Updating agents table with new columns...');

		$table = $schema->getTable('openregister_agents');

		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['agent_columns'] as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$output->info(message: '  ✅ Added '.$name.' column');
		}

		$output->info(message: '✅ Agents table updated');
	}//end extendAgentsTable()
}//end class
