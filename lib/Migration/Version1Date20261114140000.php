<?php

/**
 * OpenRegister Migration Version1Date20261114140000
 *
 * Harvest columns for apps (app-harvest-fetchers-and-flow-node): the owning app, fetcher config,
 * acting identity, schedule, harvest flow and item rules on openregister_sources; the conflict reason,
 * tombstone, last applied time and resolution history on openregister_sync_records. Every column is
 * nullable, so an existing source behaves as before.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Adds the harvest-for-apps columns.
 */
class Version1Date20261114140000 extends TargetedMigrationStep {

	/**
	 * The JSON file beside this migration that holds the columns it adds, per table, as [name, type, options].
	 */
	private const DATA_FILE = __DIR__ . '/source-sync-columns.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process
	 * @param Closure                 $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options       Migration options
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();

		foreach (array_keys((new MigrationData())->read(file: self::DATA_FILE)['columns']) as $tableName) {
			if ($schema->hasTable($tableName) === false) {
				continue;
			}

			$this->addMissingColumns(schema: $schema, tableName: $tableName);

			$output->info('Harvest-for-apps columns present on ' . $tableName);
		}

		$this->addIndexes(schema: $schema);

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add the columns of one table that it lacks, in order.
	 *
	 * @param ISchemaWrapper $schema    The schema, with the table.
	 * @param string         $tableName The table, a key of the `columns` in DATA_FILE.
	 *
	 * @return void
	 */
	private function addMissingColumns(ISchemaWrapper $schema, string $tableName): void {
		$table = $schema->getTable($tableName);
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['columns'][$tableName] as [$columnName, $columnType, $columnOptions]) {
			if ($table->hasColumn($columnName) === false) {
				$table->addColumn($columnName, $columnType, $columnOptions);
			}
		}
	}//end addMissingColumns()

	/**
	 * Index the flow id (the job skips sources that have one) and the tombstone flag.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function addIndexes(ISchemaWrapper $schema): void {
		if ($schema->hasTable('openregister_sources') === true) {
			$table = $schema->getTable('openregister_sources');
			if ($table->hasIndex('sources_flow_id_idx') === false) {
				$table->addIndex(['flow_id'], 'sources_flow_id_idx');
			}
		}

		if ($schema->hasTable('openregister_sync_records') === true) {
			$table = $schema->getTable('openregister_sync_records');
			if ($table->hasIndex('sync_rec_tombstoned_idx') === false) {
				$table->addIndex(['source_id', 'tombstoned'], 'sync_rec_tombstoned_idx');
			}
		}
	}//end addIndexes()
}//end class
