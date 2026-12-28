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
	 * The JSON file beside this migration that holds the published-state indexes it drops from the objects table.
	 */
	private const DATA_FILE = __DIR__ . '/objects-published-indexes.json';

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
			$changed = $this->dropColumns(target: ['table' => $table, 'name' => $tableName], columns: ['_published', '_depublished']) || $changed;
			$this->dropIndex(table: $table, index: ['name' => 'idx__published', 'message' => "Dropped idx__published from {$tableName}"]);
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
		$changed = $this->dropColumns(target: ['table' => $table, 'name' => $objectsTable], columns: ['published', 'depublished']);
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['objects_published_indexes'] as $indexName) {
			$this->dropIndex(table: $table, index: ['name' => $indexName, 'message' => "Dropped index {$indexName}"]);
		}

		return $changed;
	}//end dropFromObjectsTable()

	/**
	 * Drop each of these columns the table has, logging every drop.
	 *
	 * @param array<string, mixed> $target  The table (`table`: Doctrine's Table before Nextcloud 35, ITable from 35 on, so
	 *                                      it carries no type hint) and its name, for the log (`name`).
	 * @param list<string>         $columns The columns to drop.
	 *
	 * @psalm-param array{table: ITable|Table, name: string} $target
	 *
	 * @return bool Whether any column was dropped.
	 */
	private function dropColumns(array $target, array $columns): bool {
		[$table, $tableName] = [$target['table'], $target['name']];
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
	 * @param ITable|Table          $table The table (see dropColumns() for the missing type hint).
	 * @param array<string, string> $index The index name (`name`) and what the log line says after its prefix (`message`).
	 *
	 * @psalm-param array{name: string, message: string} $index
	 *
	 * @return void
	 */
	private function dropIndex($table, array $index): void {
		if ($table->hasIndex($index['name']) === false) {
			return;
		}

		$table->dropIndex($index['name']);
		$this->logger->info(
			message: "[PublishedColumnDrop] {$index['message']}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end dropIndex()
}//end class
