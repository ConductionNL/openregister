<?php

/**
 * Tier-2 OpenProject (external / OpenConnector-routed) integration migration.
 *
 * Ensures the `openregister_openproject_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null, indexed)
 *  - register_id (bigint unsigned, not null, indexed)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - work_package_id (integer, not null) — OpenProject work-package id
 *  - subject (string 512, not null) — cached work-package subject
 *  - type (string 64, nullable) — cached work-package type label
 *  - status (string 64, nullable) — cached status label
 *  - priority (string 64, nullable) — cached priority label
 *  - assignee (string 255, nullable) — cached assignee label
 *  - project (string 255, nullable) — cached project label
 *  - url (string 512, nullable) — cached deep link
 *  - cached_at (datetime, nullable) — when the cache columns were refreshed
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any missing
 * Tier-2 columns. Companion to the Tier-2 talk/polls/email/forms/deck/
 * flow/photos/collectives link tables. Unlike the NC-native link tables
 * the picker source for OpenProject is the external OpenProject instance
 * reached through OpenConnector (AD-4 / AD-22); the link row caches the
 * work-package metadata so the sidebar tab renders without a per-row
 * upstream roundtrip and historical references survive an OpenConnector
 * outage.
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
 * Tier-2 openproject-links table — create-or-extend.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
 */
class Version1Date20260525240000 extends SimpleMigrationStep {

	/**
	 * The file that describes the openregister_openproject_links table: as it is created now, and the columns an older
	 * table may lack, in the order they are added.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/openproject-links-table.json';

	/**
	 * Create the openregister_openproject_links table, or add the columns an older one lacks.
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
