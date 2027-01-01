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
use OCP\Migration\IOutput;

/**
 * Creates the tombstone ledger table.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */
class Version1Date20261208230000 extends TargetedMigrationStep {

	/**
	 * The JSON file beside this migration that holds the table it creates: its columns (name => [type, options])
	 * and its indexes (name => [columns, unique]). The primary key is `id`.
	 */
	private const TABLE_FILE = __DIR__ . '/audit-tombstones-table.json';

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

		$definition = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint  = new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_audit_tombstones');
		$output->info('Created openregister_audit_tombstones');

		return $schema;
	}//end changeTargetedSchema()
}//end class
