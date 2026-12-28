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
	 * The JSON file beside this migration that holds openregister_agents: its columns (name => [type, options])
	 * and its indexes (name => [columns, unique]).
	 */
	private const TABLE_FILE = __DIR__ . '/agents-table.json';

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
			$definition = (new MigrationData())->read(file: self::TABLE_FILE);
			(new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']))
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
