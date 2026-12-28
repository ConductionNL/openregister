<?php

/**
 * AVG / GDPR per-access processing-log (verwerkingenlogging) migration.
 *
 * Adds `openregister_processing_log` — an append-only record of every
 * READ / EXPORT of an object whose schema (or register) opts in via the
 * `x-openregister-processing` annotation (`logReads: true`). Writes are
 * NOT duplicated here: the hash-chained `openregister_audit_trail`
 * already stamps `processing_activity_id` on every mutation, and the
 * per-subject extract joins the two. This table closes the AVG Art 5(2)
 * / Art 30 accountability gap for raadplegen (reads), which the audit
 * trail never covered (VNG Logging Verwerkingen standard).
 *
 *  - id (bigint, PK, autoincrement)
 *  - uuid (string 36, not null) — VNG resource identity
 *  - activity_id (string 36, not null) — Verwerkingsactiviteit uuid
 *  - action (string 16, not null) — `read` | `export`
 *  - actor (string 191, not null) — NC user id or API-client identifier
 *  - channel (string 16, not null) — ui | api | graphql | mcp | public | background
 *  - register_id (string 36) — scoping slice
 *  - schema_id (string 36) — scoping slice
 *  - object_uuid (string 36) — read object (null for collapsed lists)
 *  - subject_id_type (string 64) — e.g. `BSN`
 *  - subject_id_value (string 191) — e.g. `123456789`
 *  - object_count (int) — bulk/list entries (default 1)
 *  - confidential (bool) — denormalised from the activity at write time
 *  - organisation_id (string 36) — tenant slice
 *  - created (datetime, not null) — period queries + retention prune
 *
 * Indexes (aggregate-friendly, no JSON in the hot filters):
 *  - (subject_id_type, subject_id_value) — per-betrokkene inzage
 *  - (register_id, activity_id, created)  — Art 30 / app slices
 *  - (created) — period queries + retention prune
 *  - (actor) — actor filter
 *
 * Append-only by surface: no update/delete-single mapper API, no
 * write routes. Idempotent: creates the table only when absent.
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
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create the openregister_processing_log table.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
class Version1Date20260614000000 extends SimpleMigrationStep {
	/**
	 * The openregister_processing_log table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/processing-log-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_processing_log') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_processing_log');

		$output->info('Created openregister_processing_log table');

		return $schema;
	}//end changeSchema()
}//end class
