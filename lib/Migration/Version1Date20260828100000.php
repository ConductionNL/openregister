<?php

/**
 * Migration consolidating the leaf apps' Organisation onto OpenRegister's.
 *
 * OpenRegister already owns a first-class tenant `Organisation`
 * (ADR-002: the organisation UUID is the ONLY tenant key). What it did not own
 * was the rest of what an organisation IS, so every leaf app grew its own copy:
 * OpenCatalogi a `organization` publisher record (oin/tooi/rsin/pki/image) and
 * Stackiq a vendor/provider record (registrationStatus, merges, participations).
 * Per ADR-022 §3 — "If OR already defines a `contact` or `case` or
 * `organisation` model, an app using those concepts MUST reuse the OR schema" —
 * those copies are the defect, and this migration gives OR the columns that make
 * reuse possible.
 *
 * ## Two live defects repaired here, both silent
 *
 * 1. `groups` HAS NO COLUMN. `Version1Date20250102000000` adds it, guarded by
 *    `hasTable('openregister_organisations') === true` — but that class sorts
 *    FIVE MONTHS BEFORE `Version1Date20250622212509`, which CREATES the table.
 *    Nextcloud runs migrations in class-name order, so the guard is false, the
 *    step succeeds, and the column is never added. On any instance, ever.
 *    Verified against a live database: `UPDATE oc_openregister_organisations
 *    SET groups='[]'` -> `ERROR: column "groups" ... does not exist`.
 *
 * 2. `storage_quota` / `bandwidth_quota` / `request_quota` HAVE NO COLUMN
 *    ANYWHERE. The entity declares all three and `__construct()` calls
 *    `addType()` on them, but the only migration creating those columns
 *    (`Version1Date20251101120000`) targets `openregister_applications`. They
 *    were copy-pasted from `Db/Application`.
 *
 * Both are reachable, not theoretical. `QBMapper::update()` builds its SET list
 * from `getUpdatedFields()`, so a marked field with no column is an SQL error at
 * write time, not a no-op:
 *   - `TenantLifecycleService::provision()` calls `setGroups([...])` — so
 *     provisioning a tenant could never have succeeded.
 *   - `PUT /api/organisations/{uuid}` whitelists `storageQuota`,
 *     `bandwidthQuota`, `requestQuota` and `groups` in
 *     `OrganisationController::applySimpleFieldUpdates()` /
 *     `applyArrayFieldUpdates()` — each a guaranteed 500.
 *
 * Adding the columns is a prerequisite for the consolidation regardless: the
 * consolidated organisation carries groups and quotas as part of its tenant
 * facet.
 *
 * ## Additive only
 *
 * Every column is nullable (or defaulted) and no existing row is rewritten.
 *
 * This migration adds the columns ONLY. It does NOT backfill the leaf apps'
 * records: that needs a ruling on what happens when the same legal entity
 * exists in both OpenCatalogi and Stackiq under different UUIDs, and
 * identifiers already written into stored data are FROZEN, so any backfill
 * must preserve the existing uuid/slug rather than mint new ones. It will land
 * as its own repair step so it can be inspected and re-run independently --
 * see openspec/changes/consolidate-organisation-on-or/tasks.md task 5.1.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Gives the tenant organisation its identity and relationship facets.
 *
 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md
 */
class Version1Date20260828100000 extends SimpleMigrationStep {

	/**
	 * The table extended here.
	 *
	 * @var string
	 */
	private const TABLE = 'openregister_organisations';

	/**
	 * The file that holds the columns and indexes this migration adds, in the order they are applied.
	 *
	 * Kept as data rather than as a run of `if (hasColumn)` blocks: the list is
	 * pure description. The columns come in three facets, because that is how
	 * the consolidation is reasoned about (see the class docblock):
	 *  - tenancy: `groups` and the three quotas, declared by the entity but never
	 *    created by any migration; repairs, not new features;
	 *  - identity: what OpenCatalogi's publisher record carried. These answer the
	 *    same question `uuid` answers ("which legal entity is this"), which is why
	 *    they live on the organisation row rather than in a second store;
	 *  - relationship: what Stackiq's vendor record carried. `merged_into` is core
	 *    rather than app-specific because a merge changes WHICH UUID IS
	 *    AUTHORITATIVE: an organisation that has been merged away must stop
	 *    resolving as a tenant, or every query scoped to it is a cross-tenant read
	 *    of the survivor's data.
	 *
	 * The indexes: `oin` is how a publication resolves its publisher;
	 * `merged_into` is walked on every tenant resolution to follow a merge chain
	 * to the survivor.
	 *
	 * @var string
	 */
	private const COLUMNS_FILE = __DIR__ . '/organisation-consolidation-columns.json';

	/**
	 * Add the identity, relationship and repaired tenancy columns.
	 *
	 * @param IOutput $output The migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The altered schema, or null when nothing changed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $options is part of the base signature.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/* @var ISchemaWrapper $schema The schema wrapper. */
		$schema = $schemaClosure();

		// Unlike Version1Date20250102000000, this class sorts AFTER the one that
		// creates the table, so the guard below is the ordinary "already ran"
		// check rather than a permanent skip.
		if ($schema->hasTable(self::TABLE) === false) {
			$output->warning(message: 'openregister_organisations is absent; skipping organisation consolidation columns');
			return $schema;
		}

		$added = array_merge($this->addMissingColumns(schema: $schema), $this->addMissingIndexes(schema: $schema));

		if ($added === []) {
			return $schema;
		}

		$output->info(message: 'Organisation consolidation added: ' . implode(', ', $added));

		return $schema;
	}//end changeSchema()

	/**
	 * Add the consolidation columns the organisations table does not have yet.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return list<string> The names of the columns added, in order.
	 */
	private function addMissingColumns(ISchemaWrapper $schema): array {
		$table = $schema->getTable(self::TABLE);
		$added = [];
		foreach ((new MigrationData())->read(file: self::COLUMNS_FILE)['columns'] as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$added[] = $name;
		}

		return $added;
	}//end addMissingColumns()

	/**
	 * Add the consolidation indexes the organisations table does not have yet.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return list<string> `index:<columns>` for each index added, in order.
	 */
	private function addMissingIndexes(ISchemaWrapper $schema): array {
		$table = $schema->getTable(self::TABLE);
		$added = [];
		foreach ((new MigrationData())->read(file: self::COLUMNS_FILE)['indexes'] as $indexName => $indexColumns) {
			if ($table->hasIndex($indexName) === true) {
				continue;
			}

			$table->addIndex($indexColumns, $indexName);
			$added[] = 'index:' . implode(',', $indexColumns);
		}

		return $added;
	}//end addMissingIndexes()
}//end class
