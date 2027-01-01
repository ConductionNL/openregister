<?php

/**
 * Moves the processing activities table to an English name.
 *
 * `openregister_verwerkingsactiviteiten` becomes `openregister_processing_activities`:
 * the table is created with the same columns and keys, the rows are copied with their
 * ids, and the old table is dropped once every row is in the new one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;

/**
 * Renames the processing activities table by copy, because a schema diff reads a new name as drop plus create.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
class Version1Date20261228120000 extends TargetedMigrationStep {

	/**
	 * The Dutch table name the table has until this step.
	 */
	public const OLD_TABLE = 'openregister_verwerkingsactiviteiten';

	/**
	 * The English table name.
	 */
	public const NEW_TABLE = 'openregister_processing_activities';

	/**
	 * Old index name => new index name.
	 */
	private const INDEX_NAMES = [
		'idx_vrw_uuid'         => 'idx_pa_uuid',
		'idx_vrw_code'         => 'idx_pa_code',
		'idx_vrw_organisation' => 'idx_pa_organisation',
		'idx_vrw_status'       => 'idx_pa_status',
	];

	/**
	 * Hold the connection used to copy the rows.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(private readonly IDBConnection $db) {
	}//end __construct()

	/**
	 * Create the English-named table with the old table's columns, primary key and indexes.
	 *
	 * @param IOutput              $output        Migration output.
	 * @param Closure              $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed when the table was created.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable(self::OLD_TABLE) === false || $schema->hasTable(self::NEW_TABLE) === true) {
			return $schema;
		}

		$old = $schema->getTable(self::OLD_TABLE);
		$new = $schema->createTable(self::NEW_TABLE);

		$this->copyColumns(old: $old, new: $new);

		if ($old->getPrimaryKey() !== null) {
			$new->setPrimaryKey($old->getPrimaryKey()->getColumns());
		}

		$this->copyIndexes(old: $old, new: $new);

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add the old table's columns, with their options and comments, to the new table.
	 *
	 * @param \Doctrine\DBAL\Schema\Table $old The old table.
	 * @param \Doctrine\DBAL\Schema\Table $new The new table.
	 *
	 * @return void
	 */
	private function copyColumns(object $old, object $new): void {
		foreach ($old->getColumns() as $column) {
			$copy = $new->addColumn(
				$column->getName(),
				$column->getType()->getName(),
				[
					'notnull'       => $column->getNotnull(),
					'length'        => $column->getLength(),
					'default'       => $column->getDefault(),
					'autoincrement' => $column->getAutoincrement(),
					'unsigned'      => $column->getUnsigned(),
					'precision'     => $column->getPrecision(),
					'scale'         => $column->getScale(),
				]
			);
			if ($column->getComment() !== null && $column->getComment() !== '') {
				$copy->setComment($column->getComment());
			}
		}
	}//end copyColumns()

	/**
	 * Recreate the old table's indexes on the new table under their English names.
	 *
	 * @param \Doctrine\DBAL\Schema\Table $old The old table.
	 * @param \Doctrine\DBAL\Schema\Table $new The new table.
	 *
	 * @return void
	 */
	private function copyIndexes(object $old, object $new): void {
		foreach (self::INDEX_NAMES as $oldName => $newName) {
			if ($old->hasIndex($oldName) === false) {
				continue;
			}

			$index = $old->getIndex($oldName);
			if ($index->isUnique() === true) {
				$new->addUniqueIndex($index->getColumns(), $newName);
				continue;
			}

			$new->addIndex($index->getColumns(), $newName);
		}
	}//end copyIndexes()

	/**
	 * Copy the rows, keep the id sequence in step on PostgreSQL, then drop the old table.
	 *
	 * Idempotent: nothing happens when the old table is gone, and the old table is dropped
	 * only when the new one holds as many rows.
	 *
	 * @param IOutput              $output        Migration output.
	 * @param Closure              $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options       Migration options.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	#[\Override]
	protected function afterTargetedSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::OLD_TABLE) === false || $schema->hasTable(self::NEW_TABLE) === false) {
			return;
		}

		// The table lists Column objects (a list, not a map keyed by name): ask each for its name.
		$columns = array_map(
			static fn (object $column): string => '`'.$column->getName().'`',
			array_values($schema->getTable(self::OLD_TABLE)->getColumns())
		);
		$list    = implode(', ', $columns);

		if ($this->count(table: self::NEW_TABLE) === 0) {
			$this->db->executeStatement(
				'INSERT INTO `*PREFIX*'.self::NEW_TABLE.'` ('.$list.') SELECT '.$list.' FROM `*PREFIX*'.self::OLD_TABLE.'`'
			);
		}

		$this->resetSequence();

		if ($this->count(table: self::NEW_TABLE) < $this->count(table: self::OLD_TABLE)) {
			$output->warning('Not every processing activity reached '.self::NEW_TABLE.'; '.self::OLD_TABLE.' is kept.');
			return;
		}

		$this->db->executeStatement('DROP TABLE `*PREFIX*'.self::OLD_TABLE.'`');
	}//end afterTargetedSchemaChange()

	/**
	 * Count the rows of a table.
	 *
	 * @param string $table The table, without prefix.
	 *
	 * @return int The number of rows.
	 */
	private function count(string $table): int {
		return (int) $this->db->executeQuery('SELECT COUNT(*) FROM `*PREFIX*'.$table.'`')->fetchOne();
	}//end count()

	/**
	 * Move the PostgreSQL id sequence past the copied ids.
	 *
	 * @return void
	 */
	private function resetSequence(): void {
		if ($this->db->getDatabasePlatform() instanceof PostgreSQLPlatform === false) {
			return;
		}

		$table = $this->db->getQueryBuilder()->getTableName(self::NEW_TABLE);
		$this->db->executeStatement(
			"SELECT setval(pg_get_serial_sequence('".$table."', 'id'), COALESCE((SELECT MAX(id) FROM ".$table."), 1))"
		);
	}//end resetSequence()
}//end class
