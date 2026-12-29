<?php

/**
 * Tier-2 collectives (NC Collectives / Knowledge) integration migration.
 *
 * Ensures the `openregister_collective_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null, indexed)
 *  - register_id (bigint unsigned, not null, indexed)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - page_id (integer, not null) — `collectives_pages` row id
 *  - collective_id (integer, not null) — owning collective id
 *  - collective_name (string 255, not null) — cached collective title
 *  - page_title (string 255, not null) — cached page title
 *  - slug (string 255, nullable) — cached page slug
 *  - emoji (string 16, nullable) — cached page emoji
 *  - last_modified (datetime, nullable) — cached page timestamp
 *  - url (string 512, nullable) — cached deep link to the page
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any missing
 * Tier-2 columns. Companion to the Tier-2 talk/polls/email/forms/deck/
 * flow/photos link tables; the wrapping `CollectiveLinkService` replaces
 * the `[or:{uuid}]` slug marker convention used by the Tier-1
 * `CollectivesProvider` with a proper persistence layer so links survive
 * page renames + moves.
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
 * Tier-2 collective-links table — create-or-extend.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
 */
class Version1Date20260525200000 extends SimpleMigrationStep {

	/**
	 * The file that describes the openregister_collective_links table: as it is created now, and the columns an older
	 * table may lack, in the order they are added.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/collective-links-table.json';

	/**
	 * Create the openregister_collective_links table, or add the columns an older one lacks.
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
