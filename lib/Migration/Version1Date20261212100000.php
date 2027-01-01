<?php

/**
 * Drops the audit trail indexes no query uses, so each audit row costs fewer index writes.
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
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Drops three indexes of the audit trail that no query is served by.
 *
 * Every audit row, a read row included, is written into every index of the
 * table. These three serve nothing:
 * - `or_audit_consumer_idx`: no query filters, sorts or groups on `consumer`;
 * - `or_audit_purpose_idx`: `purpose` is only grouped over the whole table,
 *   which reads every row anyway;
 * - `openregister_logs_user_index`: `or_audit_user_read_hist` leads with
 *   `user` and serves every query that filters on it.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
 */
class Version1Date20261212100000 extends TargetedMigrationStep {

	/**
	 * The audit trail table.
	 */
	private const TABLE = 'openregister_audit_trails';

	/**
	 * The indexes this migration drops.
	 */
	public const INDEXES = ['or_audit_consumer_idx', 'or_audit_purpose_idx', 'openregister_logs_user_index'];

	/**
	 * Drop each index that is still there.
	 *
	 * @param IOutput              $output        Migration output.
	 * @param Closure              $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === false) {
			return $schema;
		}

		$table = $schema->getTable(self::TABLE);
		foreach (self::INDEXES as $index) {
			if ($table->hasIndex($index) === true) {
				$table->dropIndex($index);
				$output->info('Dropped index '.$index.' on '.self::TABLE);
			}
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
