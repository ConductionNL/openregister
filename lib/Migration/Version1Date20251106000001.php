<?php

/**
 * Add missing columns to agents table
 *
 * This migration adds request_quota, token_quota, and groups columns
 * that were missing from the original agents table creation.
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
 * Migration to add missing columns to agents table
 *
 * Adds columns that were in the original migration but not added
 * because the table already existed.
 */
class Version1Date20251106000001 extends SimpleMigrationStep {

	/**
	 * The agents columns, in order: name => [type, comment]. Each is nullable with a null default.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const AGENT_COLUMNS = [
		'request_quota' => [Types::INTEGER, 'API request quota per day (0 = unlimited)'],
		'token_quota'   => [Types::INTEGER, 'Token quota per request (0 = unlimited)'],
		'groups'        => [Types::JSON, 'Nextcloud group IDs with access to this agent'],
	];

	/**
	 * Add missing columns to agents table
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

		$output->info(message: '🔧 Adding missing columns to agents table...');

		if ($schema->hasTable('openregister_agents') === false) {
			return $schema;
		}

		if ($this->addMissingColumns(table: $schema->getTable('openregister_agents'), output: $output) === false) {
			$output->info(message: 'ℹ️  All columns already exist');
			return $schema;
		}

		$output->info(message: '✅ Missing columns added successfully to agents table');
		return $schema;
	}//end changeSchema()

	/**
	 * Add each agents column the table lacks, writing a line for each one added.
	 *
	 * @param mixed   $table  The agents table.
	 * @param IOutput $output Migration output.
	 *
	 * @return bool Whether any column was added.
	 */
	private function addMissingColumns(mixed $table, IOutput $output): bool {
		$added = false;
		foreach (self::AGENT_COLUMNS as $name => [$type, $comment]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, ['notnull' => false, 'default' => null, 'comment' => $comment]);
			$output->info(message: '   ✓ Added ' . $name . ' column');
			$added = true;
		}

		return $added;
	}//end addMissingColumns()
}//end class
