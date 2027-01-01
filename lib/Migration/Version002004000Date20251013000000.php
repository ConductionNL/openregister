<?php

/**
 * OpenRegister Chat Conversation History Table Migration
 *
 * This migration creates the openregister_conversations table to store
 * AI chat conversation history.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * Create the chat history table.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
class Version002004000Date20251013000000 extends SimpleMigrationStep {
	/**
	 * The file that describes the chat history table: the user who sent a message, the message, the AI
	 * response, the context sources used for it (a JSON array), the user's feedback (positive, negative
	 * or none) and the time.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/chat-history-table.json';

	/**
	 * Create conversations table for AI chat history.
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper Modified schema or null
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_chat_history') === false) {
			$table = (new MigrationData())->read(file: self::TABLE_FILE);
			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: 'openregister_chat_history');
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Rollback migration.
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return null Modified schema or null
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		return null;
	}//end postSchemaChange()
}//end class
