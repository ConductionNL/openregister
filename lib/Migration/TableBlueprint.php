<?php

/**
 * TableBlueprint: a table a migration creates, written as data.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use OCP\DB\ISchemaWrapper;

/**
 * The columns and indexes of one table, and how to create it in a schema.
 *
 * A migration that creates a table lists its columns (name => [type, options]) and its indexes
 * (name => [columns, unique]) as constants and hands them to this class, instead of writing one
 * addColumn call per column. The table gets its columns in the order given, `id` as primary key,
 * then its indexes in the order given.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class TableBlueprint {

	/**
	 * Describe a table.
	 *
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns Column name => [type, options].
	 * @param array<string, array{0: list<string>, 1: bool}>          $indexes Index name => [columns, unique].
	 */
	public function __construct(
		private readonly array $columns,
		private readonly array $indexes=[]
	) {
	}//end __construct()

	/**
	 * Create the table in the schema: its columns, the `id` primary key, then its indexes.
	 *
	 * @param ISchemaWrapper $schema    The schema being changed.
	 * @param string         $tableName The table to create.
	 *
	 * @return object The created table (ITable or Doctrine Table), for what a blueprint does not hold, such as a foreign key.
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	public function createIn(ISchemaWrapper $schema, string $tableName): object {
		$table = $schema->createTable($tableName);
		foreach ($this->columns as $column => [$type, $options]) {
			$table->addColumn($column, $type, $options);
		}

		$table->setPrimaryKey(['id']);
		$this->addIndexes(table: $table);

		return $table;
	}//end createIn()

	/**
	 * Add the indexes to the table, unique or not, in the order given.
	 *
	 * @param object $table The table being created (ITable or Doctrine Table).
	 *
	 * @return void
	 */
	private function addIndexes(object $table): void {
		foreach ($this->indexes as $name => [$columns, $unique]) {
			if ($unique === true) {
				$table->addUniqueIndex($columns, $name);
				continue;
			}

			$table->addIndex($columns, $name);
		}
	}//end addIndexes()
}//end class
