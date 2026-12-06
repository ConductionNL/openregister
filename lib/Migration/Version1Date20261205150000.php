<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * The object index: where each object lives, so a bare identifier is one probe.
 *
 * Created empty. ObjectIndexBackfill fills it (the post-migration repair step
 * starts, the background job finishes); until it is complete, reads keep
 * scanning the magic tables.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class Version1Date20261205150000 extends TargetedMigrationStep {

	/**
	 * Create `openregister_object_index`.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null The schema.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(ObjectIndexMapper::TABLE) === true) {
			return $schema;
		}

		$table = $schema->createTable(ObjectIndexMapper::TABLE);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		// As wide as the magic tables' own `_uuid` and `_slug`; `_uri` is unbounded text there too.
		$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 40]);
		$table->addColumn('slug', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('uri', Types::TEXT, ['notnull' => false]);
		$table->addColumn('register_id', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('deleted_at', Types::DATETIME, ['notnull' => false]);

		$table->setPrimaryKey(['id']);
		// Not unique: a uuid that two tables hold (a half-finished move) must not fail the backfill.
		$table->addIndex(['uuid'], 'or_objidx_uuid');
		$table->addIndex(['slug'], 'or_objidx_slug');
		$table->addIndex(['register_id', 'schema_id'], 'or_objidx_table');

		$output->info('Created ' . ObjectIndexMapper::TABLE . ' table');

		return $schema;
	}//end changeTargetedSchema()
}//end class
