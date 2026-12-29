<?php

/**
 * Add the mandate columns to the task and task-audit tables.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * tasks-delegation-and-substitution 1.1: `required_mandate` and
 * `mandate_evidence` on `openregister_tasks`, and `mandate_evidence` on
 * `openregister_task_audit`. All nullable, so existing rows are unaffected.
 */
class Version1Date20261114103700 extends TargetedMigrationStep {

	public const TASKS = 'openregister_tasks';

	public const AUDIT = 'openregister_task_audit';

	/**
	 * The JSON file beside this migration that holds the columns it adds, per table.
	 */
	private const DATA_FILE = __DIR__ . '/task-mandate-columns.json';

	/**
	 * Add the nullable columns when their tables and columns are not already there.
	 *
	 * @param IOutput  $output        The migration output.
	 * @param Closure  $schemaClosure The schema accessor.
	 * @param array    $options       The migration options.
	 *
	 * @return ISchemaWrapper The schema, handed back so the shared snapshot is kept.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper {
		$schema = $schemaClosure();
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['added_columns'] as $tableName => $columns) {
			if ($schema->hasTable($tableName) === false) {
				continue;
			}

			$table = $schema->getTable($tableName);
			foreach ($columns as $column => [$type, $columnOptions]) {
				if ($table->hasColumn($column) === false) {
					$table->addColumn($column, $type, $columnOptions);
				}
			}
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
