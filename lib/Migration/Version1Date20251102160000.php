<?php

/**
 * OpenRegister Agents Table Migration
 *
 * This migration creates the agents table for storing AI agent configurations
 * and settings.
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
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to create agents table
 *
 * Creates table for AI agents with support for:
 * - Multiple LLM providers (OpenAI, Ollama, Fireworks, Azure)
 * - RAG (Retrieval-Augmented Generation) configuration
 * - Agent types (chat, automation, analysis, assistant)
 * - Organisation and user ownership
 */
class Version1Date20251102160000 extends SimpleMigrationStep {
	/**
	 * The lines written once the agents table is created.
	 *
	 * @var list<string>
	 */
	private const CREATED_LINES = [
		'   ✓ Created agents table structure',
		'   ✓ Added indexes for uuid, organisation, and owner',
		'✅ Agents table created successfully',
		'🎯 Agents table supports:',
		'   • Multiple LLM providers (OpenAI, Ollama, Fireworks, Azure)',
		'   • RAG (Retrieval-Augmented Generation) configuration',
		'   • Agent types (chat, automation, analysis, assistant)',
		'   • Organisation and user ownership',
	];

	/**
	 * The columns of openregister_agents: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const AGENT_COLUMNS = [
		'id'                  => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'                => [Types::STRING, ['notnull' => true, 'length' => 255, 'comment' => 'Unique identifier for the agent']],
		'name'                => [Types::STRING, ['notnull' => true, 'length' => 255, 'comment' => 'Agent name']],
		'description'         => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'Agent description']],
		'type' => [
			Types::STRING,
			[
				'notnull' => false,
				'length' => 50,
				'default' => 'chat',
				'comment' => 'Agent type: chat, automation, analysis, assistant',
			],
		],
		'provider' => [
			Types::STRING,
			[
				'notnull' => false,
				'length' => 50,
				'default' => null,
				'comment' => 'LLM provider: openai, ollama, fireworks, azure',
			],
		],
		'model' => [
			Types::STRING,
			[
				'notnull' => false,
				'length' => 255,
				'default' => null,
				'comment' => 'Model identifier (e.g., gpt-4o-mini, llama3)',
			],
		],
		'prompt'              => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'System prompt for the agent']],
		'temperature'         => [Types::FLOAT, ['notnull' => false, 'default' => 0.7, 'comment' => 'Temperature setting (0.0-2.0)']],
		'max_tokens'          => [Types::INTEGER, ['notnull' => false, 'default' => null, 'comment' => 'Maximum tokens to generate']],
		'configuration'       => [Types::JSON, ['notnull' => false, 'default' => null, 'comment' => 'Additional configuration settings']],
		'organisation' => [
			Types::BIGINT,
			[
				'notnull' => false,
				'default' => null,
				'unsigned' => true,
				'comment' => 'Organisation ID that owns this agent',
			],
		],
		'owner'               => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null, 'comment' => 'Owner user ID']],
		'active'              => [Types::BOOLEAN, ['notnull' => true, 'default' => true, 'comment' => 'Whether the agent is active']],
		'enable_rag'          => [Types::BOOLEAN, ['notnull' => true, 'default' => false, 'comment' => 'Enable Retrieval-Augmented Generation']],
		'rag_search_mode' => [
			Types::STRING,
			[
				'notnull' => false,
				'length' => 20,
				'default' => 'hybrid',
				'comment' => 'RAG search mode: hybrid, semantic, keyword',
			],
		],
		'rag_num_sources'     => [Types::INTEGER, ['notnull' => false, 'default' => 5, 'comment' => 'Number of sources to retrieve for RAG']],
		'rag_include_files'   => [Types::BOOLEAN, ['notnull' => true, 'default' => false, 'comment' => 'Include files in RAG search']],
		'rag_include_objects' => [Types::BOOLEAN, ['notnull' => true, 'default' => false, 'comment' => 'Include objects in RAG search']],
		'request_quota'       => [Types::INTEGER, ['notnull' => false, 'default' => null, 'comment' => 'API request quota per day (0 = unlimited)']],
		'token_quota'         => [Types::INTEGER, ['notnull' => false, 'default' => null, 'comment' => 'Token quota per request (0 = unlimited)']],
		'groups'              => [Types::JSON, ['notnull' => false, 'default' => null, 'comment' => 'Nextcloud group IDs with access to this agent']],
		'created'             => [Types::DATETIME, ['notnull' => true, 'comment' => 'Creation timestamp']],
		'updated'             => [Types::DATETIME, ['notnull' => true, 'comment' => 'Last update timestamp']],
	];

	/**
	 * The indexes of openregister_agents: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const AGENT_INDEXES = [
		'agents_uuid_index'         => [['uuid'], true],
		'agents_organisation_index' => [['organisation'], false],
		'agents_owner_index'        => [['owner'], false],
	];

	/**
	 * Create agents table for AI agent configurations.
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		$output->info(message: '🤖 Creating agents table...');

		if ($schema->hasTable('openregister_agents') === false) {
			(new TableBlueprint(columns: self::AGENT_COLUMNS, indexes: self::AGENT_INDEXES))
				->createIn(schema: $schema, tableName: 'openregister_agents');

			$this->reportCreated(output: $output);

			return $schema;
		}//end if

		$output->info(message: '⚠️  Agents table already exists!');

		return $schema;
	}//end changeSchema()

	/**
	 * Report the created agents table and what it supports.
	 *
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 */
	private function reportCreated(IOutput $output): void {
		foreach (self::CREATED_LINES as $line) {
			$output->info(message: $line);
		}
	}//end reportCreated()
}//end class
