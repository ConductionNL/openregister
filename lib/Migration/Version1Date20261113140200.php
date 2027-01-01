<?php

/**
 * Named draft versions of an object — the draft store.
 *
 * `openregister_object_drafts` holds one row per named draft of an object: the
 * object's uuid, register and schema, the draft key (unique per object, never
 * `main`), a name, its creator, the object version it was taken against, and the
 * DELTA of changed fields as json. The live object in its magic table is not
 * touched until a draft is promoted, and because drafts live in their own table
 * no list, count, facet, search or relation query over objects can return one.
 *
 * The key column is `draft_key`, not `key`, and the object's register and schema
 * are `object_register` and `object_schema`: `KEY` and `SCHEMA` are reserved words
 * on some of the supported databases.
 *
 * Idempotent: the table is created only when absent.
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
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Create the object draft store.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions/design.md
 */
class Version1Date20261113140200 extends TargetedMigrationStep {

	/**
	 * The JSON file beside this migration that holds the table it creates: its columns (name => [type, options])
	 * and its indexes (name => [columns, unique]). The primary key is `id`.
	 */
	private const TABLE_FILE = __DIR__ . '/object-drafts-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions/design.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_object_drafts') === true) {
			return $schema;
		}

		$definition = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint  = new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_object_drafts');
		$output->info('Created openregister_object_drafts table');

		return $schema;
	}//end changeTargetedSchema()
}//end class
