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
	 * The JSON file beside this migration that holds the sync columns, in the order they are added (name => [type, options]).
	 */
	private const COLUMNS_FILE = __DIR__ . '/configuration-sync-columns.json';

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
		foreach (array_keys((new MigrationData())->read(file: self::COLUMNS_FILE)['columns']) as $name) {
			$this->ensureColumn(output: $output, column: ['table' => $table, 'name' => (string)$name]);
		}

		array_map(static fn (string $line) => $output->info(message: $line), self::CLOSING);

		return $schema;
	}//end changeSchema()

	/**
	 * Add a column when the table lacks it, and report it when the table has it.
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $column The configurations table (`table`, the server's own table type) and the
	 *                                     column name (`name`, a key of the `columns` in COLUMNS_FILE that holds its type and options)
	 *
	 * @psalm-param array{table: object, name: string} $column
	 *
	 * @return void
	 */
	private function ensureColumn(IOutput $output, array $column): void {
		[$table, $name] = [$column['table'], $column['name']];
		if ($table->hasColumn($name) === false) {
			[$type, $options] = (new MigrationData())->read(file: self::COLUMNS_FILE)['columns'][$name];
			$table->addColumn($name, $type, $options);
			$output->info(message: '   ✓ Added '.$name.' column to configurations table');
		}

		if ($table->hasColumn($name) === true) {
			$output->info(message: '   ⚠️  '.$name.' column already exists');
		}
	}//end ensureColumn()
}//end class
