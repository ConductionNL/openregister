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
use Doctrine\DBAL\Schema\Table;
use OCP\DB\Schema\ITable;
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
 *
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 */
class Version1Date20260313130000 extends SimpleMigrationStep {

	/**
	 * The published-related indexes of the objects table.
	 *
	 * @var list<string>
	 */
	private const OBJECTS_PUBLISHED_INDEXES = [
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
		$schema  = $schemaClosure();
		$changed = $this->dropFromMagicTables(schema: $schema);
		$changed = $this->dropFromObjectsTable(schema: $schema) || $changed;

		if ($changed === false) {
			$output->info('No tables with published/depublished columns found');
			return $schema;
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Drop `_published`, `_depublished` and their index from every magic table (`or_{register}_{schema}`).
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return bool Whether any column was dropped.
	 */
	private function dropFromMagicTables(ISchemaWrapper $schema): bool {
		$changed = false;
		foreach ($schema->getTableNames() as $tableName) {
			// Magic tables start with 'or_' prefix (after oc_ is stripped by Nextcloud).
			if (str_starts_with($tableName, 'or_') === false) {
				continue;
			}

			$table   = $schema->getTable($tableName);
			$changed = $this->dropColumns(table: $table, tableName: $tableName, columns: ['_published', '_depublished']) || $changed;
			$this->dropIndex(table: $table, index: 'idx__published', message: "Dropped idx__published from {$tableName}");
		}

		return $changed;
	}//end dropFromMagicTables()

	/**
	 * Drop `published`, `depublished` and the published-related indexes from the objects table.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return bool Whether any column was dropped.
	 */
	private function dropFromObjectsTable(ISchemaWrapper $schema): bool {
		$objectsTable = 'openregister_objects';
		if ($schema->hasTable($objectsTable) === false) {
			return false;
		}

		$table   = $schema->getTable($objectsTable);
		$changed = $this->dropColumns(table: $table, tableName: $objectsTable, columns: ['published', 'depublished']);
		foreach (self::OBJECTS_PUBLISHED_INDEXES as $indexName) {
			$this->dropIndex(table: $table, index: $indexName, message: "Dropped index {$indexName}");
		}

		return $changed;
	}//end dropFromObjectsTable()

	/**
	 * Drop each of these columns the table has, logging every drop.
	 *
	 * @param ITable|Table $table     The table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param string       $tableName Its name, for the log.
	 * @param list<string> $columns   The columns to drop.
	 *
	 * @return bool Whether any column was dropped.
	 */
	private function dropColumns($table, string $tableName, array $columns): bool {
		$dropped = false;
		foreach ($columns as $column) {
			if ($table->hasColumn($column) === true) {
				$table->dropColumn($column);
				$dropped = true;
				$this->logger->info(
					message: "[PublishedColumnDrop] Dropped {$column} from {$tableName}",
					context: ['file' => __FILE__, 'line' => __LINE__]
				);
			}
		}

		return $dropped;
	}//end dropColumns()

	/**
	 * Drop an index when the table has it, logging the drop.
	 *
	 * @param ITable|Table $table   The table (see dropColumns() for the missing type hint).
	 * @param string       $index   The index name.
	 * @param string       $message What the log line says after its prefix.
	 *
	 * @return void
	 */
	private function dropIndex($table, string $index, string $message): void {
		if ($table->hasIndex($index) === false) {
			return;
		}

		$table->dropIndex($index);
		$this->logger->info(
			message: "[PublishedColumnDrop] {$message}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end dropIndex()
}//end class
