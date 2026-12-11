<?php

/**
 * OpenRegister Version1Date20261208230000
 *
 * Creates openregister_audit_tombstones: the hash-chained ledger of audit-trail
 * tombstones (#2328). A retention or destruction purge appends one entry per row
 * it tombstones, so a `purged_at` stamp written straight into the table, with no
 * ledger entry, reads as a break in verifyChain().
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Creates the tombstone ledger table.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */
class Version1Date20261208230000 extends TargetedMigrationStep {

	/**
	 * Create the table when it is not there yet.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_audit_tombstones') === true) {
			return $schema;
		}

		$table = $schema->createTable('openregister_audit_tombstones');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('audit_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('audit_hash', Types::STRING, ['notnull' => true, 'length' => 128]);
		$table->addColumn('reason', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('purged_at', Types::DATETIME, ['notnull' => true]);
		$table->addColumn('keyed', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		$table->addColumn('previous_hash', Types::STRING, ['notnull' => true, 'length' => 128]);
		$table->addColumn('hash', Types::STRING, ['notnull' => true, 'length' => 128]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['audit_id'], 'or_audtomb_audit_uniq');

		$output->info('Created openregister_audit_tombstones');

		return $schema;
	}//end changeTargetedSchema()
}//end class
