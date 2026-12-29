<?php

/**
 * OpenRegister Migration - Add Tools and User Columns to Agents Table
 *
 * This migration adds support for LLphant function tools that agents can use
 * to interact with OpenRegister data (registers, schemas, objects).
 * Also adds a user column for cron/background job scenarios.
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
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Add tools and user columns to agents table
 *
 * Columns added:
 * - tools: JSON array of enabled tool names (e.g., ['register', 'schema', 'objects'])
 * - user: User ID for cron/background scenarios when no session exists
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20251107180000 extends SimpleMigrationStep {
	/**
	 * The column options of agents.tools.
	 */
	private const TOOLS_OPTIONS = [
		'notnull' => false,
		'default' => null,
		'comment' => 'JSON array of enabled tool names for agent function calling',
	];

	/**
	 * The column options of agents.user.
	 */
	private const USER_OPTIONS = [
		'notnull' => false,
		'length'  => 255,
		'default' => null,
		'comment' => 'User ID for running agent in cron/background scenarios',
	];

	/**
	 * Modify the database schema
	 *
	 * @param IOutput $output Output handler
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Options
	 *
	 * @return ISchemaWrapper|null The modified schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_agents') === false) {
			$output->warning(message: '⚠️  openregister_agents table does not exist');
			return $schema;
		}

		$table = $schema->getTable('openregister_agents');
		$this->addToolsColumn(table: $table, output: $output);
		$this->addUserColumn(table: $table, output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the tools column (JSON array of enabled tool names), or report that it exists.
	 *
	 * @param ITable|Table $table  The agents table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param IOutput      $output Output interface.
	 *
	 * @return void
	 */
	private function addToolsColumn($table, IOutput $output): void {
		if ($table->hasColumn('tools') === true) {
			$output->info(message: 'ℹ️  tools column already exists in agents table');
			return;
		}

		$table->addColumn('tools', Types::TEXT, self::TOOLS_OPTIONS);
		$output->info(message: '✅ Added tools column to agents table');
	}//end addToolsColumn()

	/**
	 * Add the user column (for cron/background job scenarios).
	 *
	 * The existence check runs again after the add, as it always has, so a fresh add also reports the column as existing.
	 *
	 * @param ITable|Table $table  The agents table (see addToolsColumn() for the missing type hint).
	 * @param IOutput      $output Output interface.
	 *
	 * @return void
	 */
	private function addUserColumn($table, IOutput $output): void {
		if ($table->hasColumn('user') === false) {
			$table->addColumn('user', Types::STRING, self::USER_OPTIONS);
			$output->info(message: '✅ Added user column to agents table');
		}

		if ($table->hasColumn('user') === true) {
			$output->info(message: 'ℹ️  user column already exists in agents table');
		}
	}//end addUserColumn()

	/**
	 * Post-schema change hook
	 *
	 * @param IOutput $output Output handler
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '✅ Migration complete - Agents can now use LLphant function tools');
		$output->info('   Available tools: RegisterTool, SchemaTool, ObjectsTool');
		$output->info(message: '   Tools can be enabled per agent via the Edit Agent modal');
	}//end postSchemaChange()
}//end class
