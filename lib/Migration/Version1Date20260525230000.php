<?php

/**
 * Tier-2 xWiki (external, OpenConnector-routed) integration migration.
 *
 * Ensures the `openregister_xwiki_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null, indexed)
 *  - register_id (bigint unsigned, not null, indexed)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - page_reference (string 512, not null) — canonical xWiki page ref
 *  - space (string 255, nullable) — cached owning space
 *  - title (string 255, not null) — cached page title
 *  - url (string 512, nullable) — cached deep link to the page
 *  - cached_at (datetime, nullable) — when the cached metadata was last refreshed
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any missing
 * Tier-2 columns. Companion to the other Tier-2 link tables; the wrapping
 * `XwikiLinkService` tracks WHICH remote xWiki pages are bound to an OR
 * object while the pages themselves stay in the remote xWiki instance,
 * reached via OpenConnector (AD-4 / ADR-019). The cached columns let the
 * sidebar tab + picker hydrate without a per-row roundtrip when the
 * upstream is slow or unconfigured.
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
 * Tier-2 xwiki-links table — create-or-extend.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-remote-entity-link-service-contract
 */
class Version1Date20260525230000 extends SimpleMigrationStep {

	/**
	 * The file that describes the openregister_xwiki_links table: as it is created now, and the columns an older
	 * table may lack, in the order they are added.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/xwiki-links-table.json';

	/**
	 * Create the openregister_xwiki_links table, or add the columns an older one lacks.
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
