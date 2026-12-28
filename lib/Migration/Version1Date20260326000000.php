<?php

/**
 * Consolidated database migration for 7 new tables.
 *
 * Creates the following tables in a single idempotent migration:
 * - openregister_actions
 * - openregister_action_logs
 * - openregister_email_links
 * - openregister_contact_links
 * - openregister_deck_links
 * - openregister_selection_lists
 * - openregister_destruction_lists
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
 * Creates 7 tables: actions, action_logs, email_links, contact_links,
 * deck_links, selection_lists, destruction_lists.
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260326000000 extends SimpleMigrationStep {
	/**
	 * The JSON file beside this migration that holds the tables this migration creates, in creation order: each
	 * with its columns (name => [type, options]) and its indexes (name => [columns, unique]). Every table's
	 * primary key is `id`.
	 */
	private const TABLES_FILE = __DIR__ . '/action-tables.json';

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
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Each step creates its table only when it is missing.
		foreach (array_keys((new MigrationData())->read(file: self::TABLES_FILE)['tables']) as $tableName) {
			$this->createTable(output: $output, target: ['schema' => $schema, 'table' => $tableName]);
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Create one of the tables in TABLES_FILE when it is missing: its columns, the `id` primary key, then its indexes.
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $target The schema wrapper (`schema`) and the table (`table`), a key of the file's `tables`
	 *
	 * @psalm-param array{schema: ISchemaWrapper, table: string} $target
	 *
	 * @return bool True if table was created
	 */
	private function createTable(IOutput $output, array $target): bool {
		[$schema, $tableName] = [$target['schema'], $target['table']];
		if ($schema->hasTable($tableName) === true) {
			return false;
		}

		$definition = (new MigrationData())->read(file: self::TABLES_FILE)['tables'][$tableName];
		$table      = $schema->createTable($tableName);
		foreach ($definition['columns'] as $column => [$type, $options]) {
			$table->addColumn($column, $type, $options);
		}

		$table->setPrimaryKey(['id']);
		$this->addIndexes(table: $table, indexes: $definition['indexes']);

		$output->info('Created ' . $tableName . ' table');

		return true;
	}//end createTable()

	/**
	 * Add each index to the table, unique or not, in the order given.
	 *
	 * @param object                                         $table   The table being created (ITable or Doctrine Table)
	 * @param array<string, array{0: list<string>, 1: bool}> $indexes Index name => [columns, unique]
	 *
	 * @return void
	 */
	private function addIndexes(object $table, array $indexes): void {
		foreach ($indexes as $name => [$columns, $unique]) {
			if ($unique === true) {
				$table->addUniqueIndex($columns, $name);
				continue;
			}

			$table->addIndex($columns, $name);
		}
	}//end addIndexes()
}//end class
