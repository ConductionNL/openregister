<?php

/**
 * Tier-2 time-tracker (NC TimeManager) integration migration.
 *
 * Ensures the `openregister_timetracker_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null, indexed)
 *  - register_id (bigint unsigned, not null, indexed)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - entry_type (string 16, not null) — `client` | `task` | `time`
 *  - client_id (string 64, nullable) — NC TimeManager client uuid
 *  - task_id (string 64, nullable) — NC TimeManager task uuid
 *  - time_id (string 64, nullable) — NC TimeManager time-entry uuid
 *  - name (string 255, not null) — cached entry name
 *  - duration (integer, nullable) — cached duration in seconds
 *  - billable (boolean, nullable) — cached billable flag
 *  - started_at (datetime, nullable) — cached entry start timestamp
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Composite unique `(object_uuid, entry_type, client_id, task_id, time_id)`
 * so the same client/task/time entry can only be linked to an object once.
 *
 * Idempotent: creates the table if missing, otherwise adds any missing
 * Tier-2 columns. Companion to the Tier-2 collectives/analytics/talk/
 * polls/email/forms/deck/flow/photos link tables; the wrapping
 * `TimeTrackerLinkService` replaces the `[or:{uuid}]` note/name marker
 * convention used by the Tier-1 `TimeProvider` with a proper persistence
 * layer so links survive entity renames.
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
 * Tier-2 time-tracker-links table — create-or-extend.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
 */
class Version1Date20260525220000 extends SimpleMigrationStep {

	/**
	 * The file that describes the openregister_timetracker_links table: as it is created now, and the columns an older
	 * table may lack, in the order they are added.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/timetracker-links-table.json';

	/**
	 * Create the openregister_timetracker_links table, or add the columns an older one lacks.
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
