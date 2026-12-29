<?php

/**
 * Migration mapping pack store migration.
 *
 * Creates `openregister_migration_packs` — infrastructure DB state for the
 * migration-mapping-packs feature. Each row is a reusable, declarative
 * source-format-to-schema import mapping definition:
 *
 *  - id (bigint, PK, autoincrement)
 *  - pack_slug (string 128, not null, unique) — the pack document's own `id` field
 *  - name (string 255, not null)
 *  - source_format (string 16, not null) — csv|json|excel
 *  - version (string 32, not null) — semver
 *  - definition (text/clob, not null) — full pack document as JSON
 *  - builtin (boolean, not null) — default false; true for seeded reference packs
 *  - owner (string 64, nullable) — creating admin uid, null for built-in packs
 *  - created_at (datetime, not null)
 *  - updated_at (datetime, not null)
 *
 * Indexes:
 *  - (pack_slug) unique — lookup key used by the import endpoint's `packId` param
 *
 * This is explicitly NOT an OpenRegister object/register (ADR-001): the rows
 * are mapping config with no business meaning. Idempotent: creates the table
 * only when absent.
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
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create the openregister_migration_packs table.
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */
class Version1Date20260714100000 extends SimpleMigrationStep {
	/**
	 * The openregister_migration_packs table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/migration-packs-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_migration_packs') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_migration_packs');

		$output->info('Created openregister_migration_packs table');

		return $schema;
	}//end changeSchema()
}//end class
