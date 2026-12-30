<?php

/**
 * Tier-2 cospend (NC Cospend / Costs) integration migration.
 *
 * Ensures the `oc_openregister_cospend_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null, indexed)
 *  - register_id (bigint unsigned, not null, indexed)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - entry_type (string 16, not null) — `project` or `bill`
 *  - project_id (string 64, not null) — `cospend_projects` row id
 *  - bill_id (integer, nullable) — `cospend_bills` row id (bills only)
 *  - name (string 255, not null) — cached project / bill label
 *  - amount (double, nullable) — cached bill amount
 *  - currency (string 16, nullable) — cached project currency
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Composite unique on (object_uuid, entry_type, project_id, bill_id) so a
 * project and its bills can co-exist for the same object without clashing.
 *
 * Idempotent: creates the table if missing, otherwise adds any missing
 * Tier-2 columns. Companion to the Tier-2 talk/polls/email/forms/deck/
 * flow/photos/collectives link tables; the wrapping `CospendLinkService`
 * replaces the `[or:{uuid}]` marker-in-name convention used by the Tier-1
 * `CospendProvider` with a proper persistence layer so links survive
 * project renames + bill edits.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * Tier-2 cospend-links table — create-or-extend.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
 */
class Version1Date20260525210000 extends SimpleMigrationStep {

	/**
	 * The file that describes the openregister_cospend_links table: as it is created now, and the columns an older
	 * table may lack, in the order they are added.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/cospend-links-table.json';

	/**
	 * Create the openregister_cospend_links table, or add the columns an older one lacks.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		$definition = (new MigrationData())->read(file: self::TABLE_FILE);
		(new CreateOrExtendTable(definition: $definition))->apply(schema: $schema, output: $output);

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()
}//end class
