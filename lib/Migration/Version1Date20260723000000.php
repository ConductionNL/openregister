<?php

/**
 * Widen the register/schema slug-uniqueness key from (organisation, slug)
 * to (organisation, application, slug) so each app can own its own schema
 * (or register) with a shared, generic slug.
 *
 * The old `schemas_organisation_slug_unique` / `registers_organisation_slug_unique`
 * indexes (added Version1Date20250829120000) made a slug unique per ORGANISATION,
 * not per app. On a shared OpenRegister instance where ~20 apps live in one
 * database that turned a generic slug shipped by app B — `conversation`, `order`,
 * `task`, `notification`, `contact`, … — into a hard collision with app A's
 * schema of the same slug: the DB physically refused app B its own schema, so the
 * importer silently BOUND app B to (or OVERWROTE) app A's schema. App B's objects
 * then landed in the wrong schema/table and A's schema could be corrupted. The
 * collision was invisible in single-app tests (a clean instance has no competitor
 * for the slug) and environment-dependent (first-app-wins).
 *
 * Adding `application` to the unique key lets every app own a schema/register with
 * the same slug, while resolution is scoped by app (import) and by register
 * (runtime) in the accompanying code change so a slug still resolves
 * deterministically. The new key is STRICTLY MORE PERMISSIVE than the old one —
 * every row unique under (organisation, slug) is unique under
 * (organisation, application, slug) — so no data dedup is required and the change
 * cannot fail on existing rows. Idempotent: swaps each index only when the old one
 * is present, the new one is absent, and the `application` column exists.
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
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Widen slug-uniqueness to (organisation, application, slug) for registers and schemas.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class Version1Date20260723000000 extends SimpleMigrationStep {

	/**
	 * Per table, the (organisation, slug) index to drop and the
	 * (organisation, application, slug) index that replaces it.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const SLUG_INDEXES = [
		'openregister_registers' => ['registers_organisation_slug_unique', 'registers_org_app_slug_unique'],
		'openregister_schemas'   => ['schemas_organisation_slug_unique', 'schemas_org_app_slug_unique'],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Registers and schemas: (organisation, slug) -> (organisation, application, slug).
		foreach (array_keys(self::SLUG_INDEXES) as $tableName) {
			$this->widenSlugUniqueIndex(output: $output, target: ['schema' => $schema, 'table' => $tableName]);
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Swap a (organisation, slug) unique index for a (organisation, application, slug) one.
	 *
	 * Idempotent and self-guarding: does nothing unless the table and the three
	 * columns exist. Drops the old index only when present, and adds the new one
	 * only when absent, so re-runs and partially-applied states converge safely.
	 *
	 * @param IOutput              $output Migration output.
	 * @param array<string, mixed> $target The schema wrapper (`schema`) and the table to alter (`table`); SLUG_INDEXES
	 *                                     names its old and new index.
	 *
	 * @psalm-param array{schema: ISchemaWrapper, table: string} $target
	 *
	 * @return void
	 */
	private function widenSlugUniqueIndex(IOutput $output, array $target): void {
		[$schema, $tableName] = [$target['schema'], $target['table']];
		if ($schema->hasTable($tableName) === false) {
			return;
		}

		$table = $schema->getTable($tableName);
		// Need all three columns to build the wider key.
		if ($this->hasSlugKeyColumns(table: $table) === false) {
			$output->warning("Cannot widen slug-uniqueness on {$tableName}: organisation, application or slug column missing");
			return;
		}

		$this->swapSlugIndex(output: $output, target: ['table' => $table, 'name' => $tableName]);
	}//end widenSlugUniqueIndex()

	/**
	 * Drop the narrow (organisation, slug) index when present and add the wider one when absent.
	 *
	 * @param IOutput              $output Migration output.
	 * @param array<string, mixed> $target The table to alter (`table`) and its name (`name`); SLUG_INDEXES names its
	 *                                     old and new index.
	 *
	 * @return void
	 */
	private function swapSlugIndex(IOutput $output, array $target): void {
		[$table, $tableName]           = [$target['table'], $target['name']];
		[$oldIndexName, $newIndexName] = self::SLUG_INDEXES[$tableName];
		if ($table->hasIndex($oldIndexName) === true) {
			$table->dropIndex($oldIndexName);
			$output->info("Dropped narrow unique index {$oldIndexName} on {$tableName}");
		}

		// Add the wider (organisation, application, slug) index if not already there.
		if ($table->hasIndex($newIndexName) === false) {
			$table->addUniqueIndex(['organisation', 'application', 'slug'], $newIndexName);
			$output->info("Added unique index {$newIndexName} on (organisation, application, slug) for {$tableName}");
		}
	}//end swapSlugIndex()

	/**
	 * Whether the table has organisation, application and slug, the columns of the wider key.
	 *
	 * Untyped on purpose: Nextcloud 35 hands an ITable, Nextcloud 32-34 a Doctrine Table.
	 *
	 * @param object $table The table (ITable or Doctrine Table).
	 *
	 * @return bool True when all three columns are there.
	 */
	private function hasSlugKeyColumns(object $table): bool {
		foreach (['organisation', 'application', 'slug'] as $column) {
			if ($table->hasColumn($column) === false) {
				return false;
			}
		}

		return true;
	}//end hasSlugKeyColumns()
}//end class
