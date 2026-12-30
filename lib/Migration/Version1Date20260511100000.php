<?php

/**
 * Migration creating `openregister_tenant_keys`.
 *
 * Stores per-tenant HMAC signing keys for the audit-trail hash-chain
 * (ADR-022 "audit-hash-chain" row).  Each row holds:
 *
 *  - tenant_id     — opaque tenant identifier (e.g. organisation UUID)
 *  - encrypted_key — ciphertext produced by OCP\Security\ICrypto (AES-CBC with an HMAC-SHA512)
 *  - status        — 'active' | 'retired'  (one active row per tenant)
 *  - created_at    — ISO-8601 issuance / rotation timestamp (VARCHAR to
 *                    avoid timezone drift across DB engines)
 *
 * Retired rows are kept so verifiers can re-check older evidence records
 * that were signed under the previous key.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the openregister_tenant_keys table.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-per-tenant-active-hmac-key-must-be-a-single-most-recent-row
 */
class Version1Date20260511100000 extends SimpleMigrationStep {
	/**
	 * The file that describes the tenant keys table: its columns in order and its tenant and tenant-status indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/tenant-keys-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-per-tenant-active-hmac-key-must-be-a-single-most-recent-row
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_tenant_keys') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_tenant_keys'
		);

		return $schema;
	}//end changeSchema()
}//end class
