<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The original moment of an imported history entry, on the audit trail.
 *
 * One nullable column, `occurred_at`: when a historic register import carries a
 * row's own past changes, each becomes an audit entry whose `created` stays the
 * write moment (so the hash chain order and the retention clock are untouched)
 * and whose `occurred_at` holds the moment the change originally happened. No
 * existing row is rewritten and no chain is re-sealed: a null value stays out of
 * the sealed form (openregister ADR-003). The index serves the object history,
 * which orders by COALESCE(occurred_at, created) per object.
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
 * @spec openspec/changes/historic-audit-trail-import/specs/audit-trail-immutable/spec.md#requirement-an-audit-row-records-when-the-change-happened-apart-from-when-it-was-written
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Adds `occurred_at` and its per-object index to the audit trail.
 *
 * @spec openspec/changes/historic-audit-trail-import/specs/audit-trail-immutable/spec.md#requirement-an-audit-row-records-when-the-change-happened-apart-from-when-it-was-written
 */
class Version1Date20261222063000 extends TargetedMigrationStep {

	/**
	 * The audit trail table.
	 */
	private const TABLE = 'openregister_audit_trails';

	/**
	 * The index over an object's entries by original moment.
	 */
	private const INDEX = 'or_audit_obj_occurred';

	/**
	 * Add the column and the index unless they are already there.
	 *
	 * @param IOutput              $output        Migration output.
	 * @param Closure              $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/audit-trail-immutable/spec.md#requirement-an-audit-row-records-when-the-change-happened-apart-from-when-it-was-written
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === false) {
			return $schema;
		}

		$table = $schema->getTable(self::TABLE);
		if ($table->hasColumn('occurred_at') === false) {
			$table->addColumn('occurred_at', Types::DATETIME, ['notnull' => false, 'default' => null]);
			$output->info('Added column occurred_at to '.self::TABLE);
		}

		if ($table->hasIndex(self::INDEX) === false) {
			$table->addIndex(['object_uuid', 'occurred_at'], self::INDEX);
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
