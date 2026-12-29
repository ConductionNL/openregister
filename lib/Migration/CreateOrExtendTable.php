<?php

/**
 * Create a table from its definition, or add the columns an older version of it lacks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Brings one table to its current shape, whether it is missing or was created by an older migration.
 *
 * The definition is the decoded JSON of a table file:
 *  - `table`: the table name;
 *  - `columns` and `indexes`: the table as it is created now, in TableBlueprint's form;
 *  - `added`: the columns a table created earlier may lack, as column name => [type, options, index
 *    name or null]. Each missing one is added, with a single-column index when it names one.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
 */
final class CreateOrExtendTable {
	/**
	 * Hold the table definition.
	 *
	 * @param array<string, mixed> $definition The table definition, as the class docblock describes it.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
	 */
	public function __construct(
		private readonly array $definition
	) {
	}//end __construct()

	/**
	 * Create the table when it is missing, then add any column it lacks.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 * @param IOutput        $output Migration output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
	 */
	public function apply(ISchemaWrapper $schema, IOutput $output): void {
		$tableName = $this->definition['table'];
		if ($schema->hasTable($tableName) === false) {
			$blueprint = new TableBlueprint(columns: $this->definition['columns'], indexes: $this->definition['indexes']);
			$blueprint->createIn(schema: $schema, tableName: $tableName);
			$output->info('Created ' . $tableName . ' table (Tier-2 schema)');
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable($tableName) === true) {
			$this->addMissingColumns(table: $schema->getTable($tableName), output: $output);
		}
	}//end apply()

	/**
	 * Add each later column the table does not have yet, with its index when it names one.
	 *
	 * @param object  $table  The table.
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
	 */
	private function addMissingColumns(object $table, IOutput $output): void {
		foreach ($this->definition['added'] as $column => [$type, $options, $index]) {
			if ($table->hasColumn($column) === true) {
				continue;
			}

			$table->addColumn($column, $type, $options);
			if ($index !== null) {
				$table->addIndex([$column], $index);
			}

			$output->info('Added ' . $column . ' column to ' . $this->definition['table']);
		}
	}//end addMissingColumns()
}//end class
