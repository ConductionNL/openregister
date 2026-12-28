<?php

/**
 * Database migration to add file action columns to the openregister_files table.
 *
 * Adds columns for file description, category, locking, and download tracking
 * to support the file-actions feature set.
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
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds file action columns to the openregister_files table.
 *
 * New columns:
 * - description (TEXT) - File description for metadata enrichment
 * - category (VARCHAR 255) - File category for filtering
 * - locked_by (VARCHAR 64) - User ID who locked the file
 * - locked_at (DATETIME) - When the lock was acquired
 * - lock_expires (DATETIME) - When the lock expires (TTL)
 * - download_count (INT) - Cached download count for audit
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260325120000 extends SimpleMigrationStep {

	/**
	 * The JSON file beside this migration that holds the file action columns it adds (name => [type, options]).
	 */
	private const DATA_FILE = __DIR__ . '/file-action-columns.json';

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
		$schema = $schemaClosure();
		$tableName = 'openregister_files';

		if ($schema->hasTable($tableName) === false) {
			$output->info("Table {$tableName} does not exist, skipping migration");
			return $schema;
		}

		if ($this->addMissingColumns(table: $schema->getTable($tableName), tableName: $tableName, output: $output) === false) {
			$output->info("All file action columns already exist on {$tableName}, skipping");
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add each file action column the table lacks.
	 *
	 * @param mixed   $table     The files table.
	 * @param string  $tableName The table name, for the output.
	 * @param IOutput $output    Migration output
	 *
	 * @return bool True when at least one column was added.
	 */
	private function addMissingColumns($table, string $tableName, IOutput $output): bool {
		$changed = false;
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['file_action_columns'] as $name => [$type, $spec]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $spec);
			$output->info("Added '{$name}' column to {$tableName}");
			$changed = true;
		}

		return $changed;
	}//end addMissingColumns()
}//end class
