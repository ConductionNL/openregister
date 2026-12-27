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
use OCP\DB\Types;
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
	 * The file action columns, in order: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const FILE_ACTION_COLUMNS = [
		'description' => [Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'File description for metadata enrichment']],
		'category' => [
			Types::STRING,
			['notnull' => false, 'length' => 255, 'default' => null, 'comment' => 'File category for classification and filtering'],
		],
		'locked_by' => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null, 'comment' => 'User ID who locked the file']],
		'locked_at' => [Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => 'Timestamp when the file lock was acquired']],
		'lock_expires' => [Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => 'Timestamp when the file lock expires (TTL)']],
		'download_count' => [Types::INTEGER, ['notnull' => true, 'default' => 0, 'comment' => 'Cached download count for audit and analytics']],
	];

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

		$table   = $schema->getTable($tableName);
		$changed = false;
		foreach (self::FILE_ACTION_COLUMNS as $name => [$type, $spec]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $spec);
			$output->info("Added '{$name}' column to {$tableName}");
			$changed = true;
		}

		if ($changed === false) {
			$output->info("All file action columns already exist on {$tableName}, skipping");
		}

		return $schema;
	}//end changeSchema()
}//end class
