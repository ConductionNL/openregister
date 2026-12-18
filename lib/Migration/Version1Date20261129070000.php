<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A covering index for the audit trail totals per register and schema.
 *
 * The dashboard (GET /api/dashboard) and the registers list with stats read
 * COUNT(id) and SUM(size) of `openregister_audit_trails` grouped by register
 * and schema. The existing (register, schema, created) index cannot answer
 * SUM(size), so every such read visits every row of the table. With
 * (register, schema, size) the read is index-only: on a fleet install with
 * 27,000 audit rows (MariaDB, 29 Nov 2026) 31 ms -> 5 ms, and the gap grows
 * with the trail.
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
 * @spec openspec/changes/archive/2026-11-30-audit-totals-read-from-a-covering-index/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Adds the (register, schema, size) index to the audit trail.
 *
 * @spec openspec/changes/archive/2026-11-30-audit-totals-read-from-a-covering-index/tasks.md#task-1
 */
class Version1Date20261129070000 extends TargetedMigrationStep {

	/**
	 * The audit trail table.
	 */
	private const TABLE = 'openregister_audit_trails';

	/**
	 * The index this migration adds.
	 */
	private const INDEX = 'or_audit_reg_schema_size';

	/**
	 * The indexed columns: the two grouped columns, then the summed one.
	 */
	private const COLUMNS = ['register', 'schema', 'size'];

	/**
	 * Add the index unless it is already there.
	 *
	 * @param IOutput              $output        Migration output.
	 * @param Closure              $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/changes/archive/2026-11-30-audit-totals-read-from-a-covering-index/tasks.md#task-1
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === false) {
			return $schema;
		}

		$table = $schema->getTable(self::TABLE);
		if ($table->hasIndex(self::INDEX) === true) {
			return $schema;
		}

		foreach (self::COLUMNS as $column) {
			if ($table->hasColumn($column) === false) {
				return $schema;
			}
		}

		$table->addIndex(self::COLUMNS, self::INDEX);
		$output->info('Added index '.self::INDEX.' on '.self::TABLE.' (register, schema, size)');

		return $schema;
	}//end changeTargetedSchema()
}//end class
