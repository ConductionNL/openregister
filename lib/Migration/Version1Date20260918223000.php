<?php

/**
 * A term can say what happens when it ends on a day nobody works.
 *
 * Adds `roll_to_working_day` to the timer, and the two columns that say what a
 * roll DID: `unrolled_at`, where the budget put the deadline, and `rolled_by`,
 * the name of the rule that moved it. Both go on the timer and on its event
 * ledger, because a handler reading a term that ends on Tuesday needs to see
 * that Monday was Tweede Paasdag, and an auditor reading the ledger a year
 * later needs the same sentence.
 *
 * 🔴 NULL MEANS `none`, AND `none` IS THE DEFAULT. Every timer already armed
 * keeps the deadline it has. A migration that rolled existing terms would move
 * deadlines with legal effect, retroactively, without anybody deciding to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-budget-may-roll-its-end-date-to-a-working-day
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Add the roll and its explanation to timers and their events.
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-budget-may-roll-its-end-date-to-a-working-day
 */
class Version1Date20260918223000 extends TargetedMigrationStep {

	/**
	 * The timer table.
	 *
	 * @var string
	 */
	private const TABLE_TIMERS = 'openregister_flow_timers';

	/**
	 * The timer event ledger.
	 *
	 * @var string
	 */
	private const TABLE_EVENTS = 'openregister_flow_timer_events';

	/**
	 * The JSON file beside this migration that holds the timer and event columns it adds, per table (name => [type, options, line]).
	 */
	private const DATA_FILE = __DIR__ . '/flow-timer-event-columns.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output The migration output.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper The changed schema.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-budget-may-roll-its-end-date-to-a-working-day
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		foreach (array_keys((new MigrationData())->read(file: self::DATA_FILE)['columns_by_table']) as $tableName) {
			$this->addMissingColumns(output: $output, target: ['schema' => $schema, 'table' => $tableName]);
		}

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add each of these columns the table lacks, when the table exists, writing the column's line when it has one.
	 *
	 * @param IOutput              $output Migration output.
	 * @param array<string, mixed> $target The schema being changed (`schema`) and the table (`table`), a key of the
	 *                                     `columns_by_table` in DATA_FILE that holds its columns: name => [type, options, line].
	 *
	 * @psalm-param array{schema: ISchemaWrapper, table: string} $target
	 *
	 * @return void
	 */
	private function addMissingColumns(IOutput $output, array $target): void {
		[$schema, $tableName] = [$target['schema'], $target['table']];
		if ($schema->hasTable(tableName: $tableName) === false) {
			return;
		}

		$table = $schema->getTable($tableName);
		foreach (self::missingColumns(table: $table, tableName: $tableName) as $name => $column) {
			$table->addColumn($name, $column[0], $column[1]);
			if (isset($column[2]) === true) {
				$output->info($column[2]);
			}
		}
	}//end addMissingColumns()

	/**
	 * The data file's columns for one table that the table does not have yet.
	 *
	 * @param object $table     The table (an ITable or a Doctrine Table).
	 * @param string $tableName Its name, the key in the data file.
	 *
	 * @return array<string, array<int, mixed>> Column name => [type, options, optional output line].
	 */
	private static function missingColumns(object $table, string $tableName): array {
		return array_filter(
			(new MigrationData())->read(file: self::DATA_FILE)['columns_by_table'][$tableName],
			fn (string $name): bool => $table->hasColumn($name) === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end missingColumns()
}//end class
