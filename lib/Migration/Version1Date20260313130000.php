<?php

/**
 * Database migration to drop _published and _depublished columns from magic tables.
 *
 * The published/depublished metadata system has been replaced by RBAC conditional
 * rules with the $now dynamic variable. This migration cleans up the legacy columns
 * from all dynamically-created magic tables.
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
use Psr\Log\LoggerInterface;

/**
 * Drops _published and _depublished columns from all magic tables.
 *
 * Magic tables follow the naming pattern: oc_or_{register}_{schema}
 * This migration iterates all such tables and removes the deprecated columns.
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260313130000 extends SimpleMigrationStep {
	/**
	 * The published-related indexes on the objects table.
	 *
	 * @var list<string>
	 */
	private const PUBLISHED_INDEXES = [
		'objects_published_idx',
		'objects_depublished_idx',
		'objects_published_depublished_idx',
		'objects_register_schema_published_idx',
		'objects_register_published_idx',
		'objects_schema_published_idx',
		'objects_org_published_idx',
		'objects_created_published_idx',
		'objects_updated_published_idx',
	];

	/**
	 * Constructor
	 *
	 * @param LoggerInterface $logger Logger for migration progress
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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

		$changed = $this->dropFromMagicTables(schema: $schema);
		// Also drop published/depublished from main objects table.
		if ($this->dropFromObjectsTable(schema: $schema) === true) {
			$changed = true;
		}

		if ($changed === false) {
			$output->info('No tables with published/depublished columns found');
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Drop _published, _depublished and their index from every magic table (pattern: or_{register}_{schema}).
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return bool Whether a column was dropped.
	 */
	private function dropFromMagicTables(ISchemaWrapper $schema): bool {
		$changed = false;
		foreach ($schema->getTableNames() as $tableName) {
			// Magic tables start with 'or_' prefix (after oc_ is stripped by Nextcloud).
			if (str_starts_with($tableName, 'or_') === false) {
				continue;
			}

			$table = $schema->getTable($tableName);
			if ($this->dropColumnsIfPresent(table: $table, columns: ['_published', '_depublished'], tableName: $tableName) === true) {
				$changed = true;
			}

			$this->dropIndexIfPresent(table: $table, index: 'idx__published', logged: "idx__published from {$tableName}");
		}

		return $changed;
	}//end dropFromMagicTables()

	/**
	 * Drop published, depublished and the published-related indexes from the objects table, when it exists.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return bool Whether a column was dropped.
	 */
	private function dropFromObjectsTable(ISchemaWrapper $schema): bool {
		$objectsTable = 'openregister_objects';
		if ($schema->hasTable($objectsTable) === false) {
			return false;
		}

		$table   = $schema->getTable($objectsTable);
		$changed = $this->dropColumnsIfPresent(table: $table, columns: ['published', 'depublished'], tableName: $objectsTable);

		foreach (self::PUBLISHED_INDEXES as $indexName) {
			$this->dropIndexIfPresent(table: $table, index: $indexName, logged: "index {$indexName}");
		}

		return $changed;
	}//end dropFromObjectsTable()

	/**
	 * Drop each of these columns the table has.
	 *
	 * @param object       $table     The table.
	 * @param list<string> $columns   The columns.
	 * @param string       $tableName The table's name, for the log.
	 *
	 * @return bool Whether a column was dropped.
	 */
	private function dropColumnsIfPresent(object $table, array $columns, string $tableName): bool {
		$changed = false;
		foreach ($columns as $column) {
			if ($this->dropColumnIfPresent(table: $table, column: $column, tableName: $tableName) === true) {
				$changed = true;
			}
		}

		return $changed;
	}//end dropColumnsIfPresent()

	/**
	 * Drop one column when the table has it, and log it.
	 *
	 * @param object $table     The table.
	 * @param string $column    The column.
	 * @param string $tableName The table's name, for the log.
	 *
	 * @return bool Whether the column was dropped.
	 */
	private function dropColumnIfPresent(object $table, string $column, string $tableName): bool {
		if ($table->hasColumn($column) === false) {
			return false;
		}

		$table->dropColumn($column);
		$this->logger->info(
			message: "[PublishedColumnDrop] Dropped {$column} from {$tableName}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return true;
	}//end dropColumnIfPresent()

	/**
	 * Drop one index when the table has it, and log it.
	 *
	 * @param object $table  The table.
	 * @param string $index  The index.
	 * @param string $logged What the log line names after "Dropped".
	 *
	 * @return void
	 */
	private function dropIndexIfPresent(object $table, string $index, string $logged): void {
		if ($table->hasIndex($index) === false) {
			return;
		}

		$table->dropIndex($index);
		$this->logger->info(
			message: "[PublishedColumnDrop] Dropped {$logged}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end dropIndexIfPresent()
}//end class
