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
use OCP\DB\Types;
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
	 * The columns of openregister_conversations: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const CONVERSATION_COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'         => [Types::STRING, ['notnull' => true, 'length' => 36, 'comment' => 'Unique identifier for the conversation']],
		'title'        => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null, 'comment' => 'Conversation title (auto-generated)']],
		'user_id'      => [Types::STRING, ['notnull' => true, 'length' => 64, 'comment' => 'User ID who owns the conversation']],
		'organisation' => [Types::STRING, ['notnull' => false, 'length' => 36, 'default' => null, 'comment' => 'Organisation UUID']],
		'agent_id'     => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null, 'comment' => 'Agent ID used in this conversation']],
		'metadata'     => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'JSON metadata (summary, token_count, etc.)']],
		'deleted_at'   => [Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => 'Soft delete timestamp']],
		'created'      => [Types::DATETIME, ['notnull' => true, 'comment' => 'Creation timestamp']],
		'updated'      => [Types::DATETIME, ['notnull' => true, 'comment' => 'Last update timestamp']],
	];

	/**
	 * The indexes of openregister_conversations: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const CONVERSATION_INDEXES = [
		'conversations_uuid_index'             => [['uuid'], true],
		'conversations_user_id_index'          => [['user_id'], false],
		'conversations_organisation_index'     => [['organisation'], false],
		'conversations_agent_id_index'         => [['agent_id'], false],
		'conversations_deleted_at_index'       => [['deleted_at'], false],
		'conversations_created_index'          => [['created'], false],
		'conversations_user_org_deleted_index' => [['user_id', 'organisation', 'deleted_at'], false],
	];

	/**
	 * The columns of openregister_messages: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const MESSAGE_COLUMNS = [
		'id'              => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'            => [Types::STRING, ['notnull' => true, 'length' => 36, 'comment' => 'Unique identifier for the message']],
		'conversation_id' => [Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'comment' => 'Conversation ID']],
		'role'            => [Types::STRING, ['notnull' => true, 'length' => 20, 'comment' => 'Message role: user or assistant']],
		'content'         => [Types::TEXT, ['notnull' => true, 'comment' => 'Message content']],
		'sources'         => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'JSON array of RAG sources used']],
		'created'         => [Types::DATETIME, ['notnull' => true, 'comment' => 'Creation timestamp']],
	];

	/**
	 * The indexes of openregister_messages: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const MESSAGE_INDEXES = [
		'messages_uuid_index'                 => [['uuid'], true],
		'messages_conversation_id_index'      => [['conversation_id'], false],
		'messages_conversation_created_index' => [['conversation_id', 'created'], false],
		'messages_role_index'                 => [['role'], false],
	];

	/**
	 * The columns added to the agents table, in the order they are added.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const AGENT_COLUMNS = [
		'views'          => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'JSON array of view UUIDs for data scope']],
		'search_files'   => [Types::BOOLEAN, ['notnull' => false, 'default' => true, 'comment' => 'Whether agent searches in files']],
		'search_objects' => [Types::BOOLEAN, ['notnull' => false, 'default' => true, 'comment' => 'Whether agent searches in objects']],
		'is_private'     => [Types::BOOLEAN, ['notnull' => false, 'default' => true, 'comment' => 'Whether agent is private (not shared with org)']],
		'invited_users'  => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'JSON array of user IDs with access to private agent']],
	];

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

		(new TableBlueprint(columns: self::CONVERSATION_COLUMNS, indexes: self::CONVERSATION_INDEXES))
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

		$table = (new TableBlueprint(columns: self::MESSAGE_COLUMNS, indexes: self::MESSAGE_INDEXES))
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

		foreach (self::AGENT_COLUMNS as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$output->info(message: '  ✅ Added '.$name.' column');
		}

		$output->info(message: '✅ Agents table updated');
	}//end extendAgentsTable()
}//end class
