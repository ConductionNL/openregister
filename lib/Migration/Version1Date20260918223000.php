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
use OCP\DB\Types;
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
	 * The timer columns, in order: name => [type, options, the line written when added].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>, 2?: string}>
	 */
	private const TIMER_COLUMNS = [
		'roll_to_working_day' => [Types::STRING, ['notnull' => false, 'length' => 16], 'Added roll_to_working_day to openregister_flow_timers'],
		'unrolled_at' => [Types::DATETIME, ['notnull' => false]],
		'rolled_by' => [Types::STRING, ['notnull' => false, 'length' => 255]],
	];

	/**
	 * The timer event columns, in order: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>, 2?: string}>
	 */
	private const EVENT_COLUMNS = [
		'unrolled_at' => [Types::DATETIME, ['notnull' => false]],
		'rolled_by' => [Types::STRING, ['notnull' => false, 'length' => 255]],
	];

	/**
	 * Each table's columns, in the order the tables are changed.
	 *
	 * @var array<string, array<string, array{0: string, 1: array<string, mixed>, 2?: string}>>
	 */
	private const COLUMNS_BY_TABLE = [
		self::TABLE_TIMERS => self::TIMER_COLUMNS,
		self::TABLE_EVENTS => self::EVENT_COLUMNS,
	];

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

		foreach (array_keys(self::COLUMNS_BY_TABLE) as $tableName) {
			$this->addMissingColumns(schema: $schema, tableName: $tableName, output: $output);
		}

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add each of these columns the table lacks, when the table exists, writing the column's line when it has one.
	 *
	 * @param ISchemaWrapper $schema    The schema being changed.
	 * @param string         $tableName The table, a key of COLUMNS_BY_TABLE that holds its columns: name => [type, options, line].
	 * @param IOutput        $output    Migration output.
	 *
	 * @return void
	 */
	private function addMissingColumns(ISchemaWrapper $schema, string $tableName, IOutput $output): void {
		if ($schema->hasTable(tableName: $tableName) === false) {
			return;
		}

		$table = $schema->getTable($tableName);
		foreach (self::COLUMNS_BY_TABLE[$tableName] as $name => $column) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $column[0], $column[1]);
			if (isset($column[2]) === true) {
				$output->info($column[2]);
			}
		}
	}//end addMissingColumns()
}//end class
