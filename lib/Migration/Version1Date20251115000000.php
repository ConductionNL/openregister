<?php

/**
 * OpenRegister Configuration Management Migration
 *
 * This migration adds columns to the configurations table to support:
 * - Local vs External configuration tracking (isLocal)
 * - Automatic synchronization settings (syncEnabled, syncInterval)
 * - Synchronization status tracking (lastSyncDate, syncStatus)
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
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
 * Migration to add configuration management columns
 *
 * Adds support for:
 * - Distinguishing between local (owned) and external (imported) configurations
 * - Automatic synchronization from external sources
 * - Tracking synchronization status and last sync time
 */
class Version1Date20251115000000 extends SimpleMigrationStep {
	/**
	 * The sync columns, in the order they are added, with their type and options.
	 */
	private const COLUMNS = [
		'is_local'       => [
			Types::BOOLEAN,
			[
				'notnull' => true,
				'default' => true,
				'comment' => 'Whether this configuration is maintained locally (true) or imported from external source (false)',
			],
		],
		'sync_enabled'   => [
			Types::BOOLEAN,
			['notnull' => true, 'default' => false, 'comment' => 'Whether automatic synchronization is enabled for this configuration'],
		],
		'sync_interval'  => [Types::INTEGER, ['notnull' => true, 'default' => 24, 'comment' => 'Synchronization interval in hours']],
		'last_sync_date' => [
			Types::DATETIME,
			['notnull' => false, 'default' => null, 'comment' => 'Last time the configuration was synchronized with its source'],
		],
		'sync_status'    => [
			Types::STRING,
			[
				'notnull' => true,
				'length'  => 20,
				'default' => 'never',
				'comment' => 'Status of the last synchronization attempt: success, failed, pending, never',
			],
		],
		'openregister'   => [
			Types::STRING,
			[
				'notnull' => false,
				'length'  => 100,
				'default' => null,
				'comment' => 'Required OpenRegister version using Composer notation (e.g., ^v8.14.0, ~1.2.0, >=1.0.0 <2.0.0)',
			],
		],
	];

	/**
	 * The lines printed once the columns are in place.
	 */
	private const CLOSING = [
		'✅ Configuration management columns added successfully',
		'🎯 Features enabled:',
		'   • Local vs External configuration tracking',
		'   • Automatic synchronization from external sources',
		'   • Synchronization status and history tracking',
		'   • Configurable sync intervals per configuration',
	];

	/**
	 * Add configuration management columns to configurations table
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		$output->info(message: '🔧 Adding configuration management columns...');

		if ($schema->hasTable('openregister_configurations') === false) {
			$output->info(message: '⚠️  Configurations table does not exist!');
			return $schema;
		}

		$table = $schema->getTable('openregister_configurations');
		foreach (self::COLUMNS as $name => $definition) {
			$this->ensureColumn(table: $table, output: $output, name: $name, definition: $definition);
		}

		array_map(static fn (string $line) => $output->info(message: $line), self::CLOSING);

		return $schema;
	}//end changeSchema()

	/**
	 * Add a column when the table lacks it, and report it when the table has it.
	 *
	 * @param object                               $table      The configurations table (the server's own table type)
	 * @param IOutput                              $output     Migration output
	 * @param string                               $name       The column name
	 * @param array{0: string, 1: array<string, mixed>} $definition The column's type and options
	 *
	 * @return void
	 */
	private function ensureColumn(object $table, IOutput $output, string $name, array $definition): void {
		if ($table->hasColumn($name) === false) {
			$table->addColumn($name, $definition[0], $definition[1]);
			$output->info(message: '   ✓ Added '.$name.' column to configurations table');
		}

		if ($table->hasColumn($name) === true) {
			$output->info(message: '   ⚠️  '.$name.' column already exists');
		}
	}//end ensureColumn()
}//end class
