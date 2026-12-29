<?php

/**
 * Database migration creating the federated-shares table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * `openregister_federated_shares` backs cross-instance OpenRegister federation
 * (OCM): one row per outgoing/incoming share of a register, schema, object or
 * query with an organisation on another Nextcloud instance. The scoped
 * `share_token` authorises the federation serving endpoint; `remote_instance_url`
 * is the peer a FederatedObjectSourceProvider proxies live reads against.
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

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the `openregister_federated_shares` table (idempotent).
 *
 * @package OCA\OpenRegister\Migration
 *
 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
 */
class Version1Date20260710000000 extends SimpleMigrationStep {
	/**
	 * The file that describes the federated shares table: its columns in order, the unique share token index, and
	 * the organisation-direction and register-schema indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/federated-shares-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null if no changes.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_federated_shares') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_federated_shares'
		);

		$output->info('   ✓ Created openregister_federated_shares table');

		return $schema;
	}//end changeSchema()
}//end class
