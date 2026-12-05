<?php

/**
 * The object index: which register+schema table holds each object.
 *
 * Creates `openregister_object_index` (uuid, slug, uri, register_id,
 * schema_id, deleted_at). A lookup by uuid that knows neither register nor
 * schema reads one row here instead of a UNION ALL over every magic table.
 * Writes keep it current; the repair step BackfillObjectIndex fills it for
 * the rows that existed before, and until it finishes readers fall back to
 * the scan for any uuid the index does not hold.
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
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectIndex;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Create the object index table.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class Version1Date20261205120000 extends TargetedMigrationStep {

	/**
	 * Create `openregister_object_index`: one row per object per table that holds it.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null The schema.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(MagicObjectIndex::TABLE) === true) {
			return $schema;
		}

		$table = $schema->createTable(MagicObjectIndex::TABLE);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('slug', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('uri', Types::TEXT, ['notnull' => false]);
		$table->addColumn('register_id', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('deleted_at', Types::DATETIME, ['notnull' => false]);

		$table->setPrimaryKey(['id']);
		// The upsert key: one row per object per table. An object found in two
		// tables (a move half done) keeps both, as the scan would return both.
		$table->addUniqueIndex(['uuid', 'register_id', 'schema_id'], 'or_obj_idx_uuid_table');
		// Removing or stamping a whole table's rows (bulk delete, table move).
		$table->addIndex(['register_id', 'schema_id'], 'or_obj_idx_table');

		$output->info('Created ' . MagicObjectIndex::TABLE . ' table');

		return $schema;
	}//end changeTargetedSchema()
}//end class
