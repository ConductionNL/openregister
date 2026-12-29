<?php

/**
 * Rename views table to view (singular)
 *
 * This migration renames the openregister_views table to openregister_view
 * to follow naming conventions where entity names are singular.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.openregister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Rename views table to view (singular)
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20251103120000 extends SimpleMigrationStep {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $connection Database connection
	 */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}//end __construct()

	/**
	 * Rename the table from openregister_views to openregister_view
	 *
	 * @param IOutput $output The migration output handler
	 * @param Closure $schemaClosure The closure to get the schema
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper The updated schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		// Only when the old table exists and the new one does not.
		if ($schema->hasTable('openregister_views') === false || $schema->hasTable('openregister_view') === true) {
			return $schema;
		}

		$oldTable = $schema->getTable('openregister_views');

		// Create new table with same structure.
		$newTable = $schema->createTable('openregister_view');
		$this->copyColumns(oldTable: $oldTable, newTable: $newTable);

		// Copy primary key.
		if ($oldTable->hasPrimaryKey() === true) {
			$newTable->setPrimaryKey($oldTable->getPrimaryKey()->getColumns());
		}

		$this->copyIndexes(oldTable: $oldTable, newTable: $newTable);

		$output->info(message: 'Created new table openregister_view');

		return $schema;
	}//end changeSchema()

	/**
	 * Copy every column, with its options and comment, from the old table to the new one.
	 *
	 * @param ITable|Table $oldTable The old table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param ITable|Table $newTable The new table.
	 *
	 * @return void
	 */
	private function copyColumns($oldTable, $newTable): void {
		foreach ($oldTable->getColumns() as $column) {
			$newColumn = $newTable->addColumn($column->getName(), $column->getType()->getName(), $this->columnOptions(column: $column));

			if ($column->getComment() !== null) {
				$newColumn->setComment($column->getComment());
			}
		}//end foreach
	}//end copyColumns()

	/**
	 * The options a copied column is created with.
	 *
	 * @param mixed $column The old column: Doctrine's Column before Nextcloud 35, IColumn from 35 on, so it carries no type hint.
	 *
	 * @return array<string, mixed> Its notnull, length, default, autoincrement and unsigned options.
	 */
	private function columnOptions($column): array {
		return [
			'notnull'       => $column->getNotnull(),
			'length'        => $column->getLength(),
			'default'       => $column->getDefault(),
			'autoincrement' => $column->getAutoincrement(),
			'unsigned'      => $column->getUnsigned(),
		];
	}//end columnOptions()

	/**
	 * Copy every non-primary index, renaming views_* to view_* to reflect the singular table name and avoid collisions.
	 *
	 * @param ITable|Table $oldTable The old table (see copyColumns() for the missing type hint).
	 * @param ITable|Table $newTable The new table.
	 *
	 * @return void
	 */
	private function copyIndexes($oldTable, $newTable): void {
		foreach ($oldTable->getIndexes() as $index) {
			if ($index->isPrimary() === true) {
				continue;
			}

			$newTable->addIndex(
				$index->getColumns(),
				str_replace('views_', 'view_', $index->getName()),
				$index->getFlags(),
				$this->indexOptions(index: $index)
			);
		}//end foreach
	}//end copyIndexes()

	/**
	 * The options a copied index is created with: only the ones the old index has.
	 *
	 * @param mixed $index The old index: Doctrine's Index before Nextcloud 35, IIndex from 35 on, so it carries no type hint.
	 *
	 * @return array<string, mixed> Its lengths option when it has one, else nothing.
	 */
	private function indexOptions($index): array {
		if ($index->hasOption('lengths') === true) {
			return ['lengths' => $index->getOption('lengths')];
		}

		return [];
	}//end indexOptions()

	/**
	 * Copy data from old table to new table and drop old table
	 *
	 * @param IOutput $output The migration output handler
	 * @param Closure $schemaClosure The closure to get the schema
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_views') === true && $schema->hasTable('openregister_view') === true) {
			// Copy data.
			$this->connection->executeQuery(
				'INSERT INTO `*PREFIX*openregister_view` SELECT * FROM `*PREFIX*openregister_views`'
			);

			$output->info(message: 'Copied data from openregister_views to openregister_view');

			// Drop old table.
			$schema->dropTable('openregister_views');

			$output->info(message: 'Dropped old table openregister_views');
		}//end if
	}//end postSchemaChange()
}//end class
