<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Storage for the approval consolidation (flow-approval-consolidation):
 *
 * - `openregister_task_sequences`: the ordered approval cycle. One row per
 *   attempt at a gated transition, holding the frozen template snapshot and
 *   the resolved tier, so a schema edit or an amount edit cannot re-shape an
 *   approval that is already running (design D-3).
 * - `openregister_tasks` gains `sequence_uuid`, `sequence_position` and
 *   `legacy_step_id`. The unique index on (sequence_uuid, sequence_position)
 *   enforces ordinal stability at the database, because two writers
 *   provisioning the same gated write is the concurrent case.
 * - `openregister_approval_steps` gains `migrated_task_uuid`: the
 *   reconciliation column the data migration writes, so migrated steps and
 *   the tasks they became reconcile by identity rather than by count. The
 *   legacy tables are NOT dropped.
 * - `openregister_flow_runs` gains an indexed `correlation_key`, populated
 *   when an await-signal step suspends, so a signal addressed by business key
 *   resolves through an index instead of a JSON scan (design D-7).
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
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the task-sequence table and the reconciliation and correlation columns.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 */
class Version1Date20260901180000 extends SimpleMigrationStep {

	/**
	 * The sequence table.
	 */
	private const TABLE_SEQUENCES = 'openregister_task_sequences';

	/**
	 * The file that describes the task sequences table: its columns in order, the unique uuid index and the
	 * anchor and status indexes.
	 *
	 * @var string
	 */
	private const SEQUENCES_FILE = __DIR__ . '/task-sequences-table.json';

	/**
	 * The task table.
	 */
	private const TABLE_TASKS = 'openregister_tasks';

	/**
	 * The legacy step table. Kept, not dropped: the reconciliation column
	 * lands on it and the rollback path reads it.
	 */
	private const TABLE_STEPS = 'openregister_approval_steps';

	/**
	 * The flow-run table.
	 */
	private const TABLE_RUNS = 'openregister_flow_runs';

	/**
	 * The sequence columns added to tasks, in order: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const TASK_COLUMNS = [
		'sequence_uuid'     => [Types::STRING, ['notnull' => false, 'length' => 36]],
		'sequence_position' => [Types::INTEGER, ['notnull' => false]],
		'legacy_step_id'    => [Types::BIGINT, ['notnull' => false]],
	];

	/**
	 * Apply the schema changes.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure(): ISchemaWrapper $schemaClosure The schema closure.
	 * @param array<string, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		$this->createSequenceTable(schema: $schema);
		$this->extendTaskTable(schema: $schema);
		$this->extendStepTable(schema: $schema);
		$this->extendRunTable(schema: $schema);

		return $schema;
	}//end changeSchema()

	/**
	 * Create `openregister_task_sequences`.
	 *
	 * @param ISchemaWrapper $schema The schema to change.
	 *
	 * @return void
	 */
	private function createSequenceTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable(tableName: self::TABLE_SEQUENCES) === true) {
			return;
		}

		$table = (new MigrationData())->read(file: self::SEQUENCES_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: self::TABLE_SEQUENCES
		);
	}//end createSequenceTable()

	/**
	 * Add the sequence and reconciliation columns to `openregister_tasks`.
	 *
	 * @param ISchemaWrapper $schema The schema to change.
	 *
	 * @return void
	 */
	private function extendTaskTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable(tableName: self::TABLE_TASKS) === false) {
			return;
		}

		$table = $schema->getTable(tableName: self::TABLE_TASKS);
		foreach (self::TASK_COLUMNS as $name => [$type, $columnOptions]) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, $type, $columnOptions);
			}
		}

		if ($table->hasIndex('or_tasks_sequence') === false) {
			// UNIQUE: two positions must not share an ordinal within one
			// sequence. Rows with a null sequence_uuid stay unconstrained.
			$table->addUniqueIndex(['sequence_uuid', 'sequence_position'], 'or_tasks_sequence');
		}
	}//end extendTaskTable()

	/**
	 * Add `migrated_task_uuid` to the kept legacy step table.
	 *
	 * @param ISchemaWrapper $schema The schema to change.
	 *
	 * @return void
	 */
	private function extendStepTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable(tableName: self::TABLE_STEPS) === false) {
			return;
		}

		$table = $schema->getTable(tableName: self::TABLE_STEPS);
		if ($table->hasColumn('migrated_task_uuid') === false) {
			$table->addColumn('migrated_task_uuid', Types::STRING, ['notnull' => false, 'length' => 36]);
		}
	}//end extendStepTable()

	/**
	 * Add the indexed `correlation_key` to `openregister_flow_runs`.
	 *
	 * @param ISchemaWrapper $schema The schema to change.
	 *
	 * @return void
	 */
	private function extendRunTable(ISchemaWrapper $schema): void {
		if ($schema->hasTable(tableName: self::TABLE_RUNS) === false) {
			return;
		}

		$table = $schema->getTable(tableName: self::TABLE_RUNS);
		if ($table->hasColumn('correlation_key') === false) {
			$table->addColumn('correlation_key', Types::STRING, ['notnull' => false, 'length' => 255]);
		}

		if ($table->hasIndex('or_flow_runs_correlation') === false) {
			$table->addIndex(['status', 'correlation_key'], 'or_flow_runs_correlation');
		}
	}//end extendRunTable()
}//end class
