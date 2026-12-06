<?php

/**
 * The per-object unified search index (unified-search-index-table 1.1).
 *
 * One row per indexed object: its uuid, register and schema, and the text a
 * free-text search can match in it. Unified search reads it to learn which
 * searchable schemas can hold a hit, so it no longer opens every searchable
 * table per keystroke. The PostgreSQL trigram and full-text indexes over the
 * text are created by the sync job, because a fresh install runs migrations
 * schema-only and pg_trgm may not exist yet when this runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Create `openregister_search_index`.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class Version1Date20261205140000 extends TargetedMigrationStep {

	/**
	 * Create the table when it does not exist yet.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not.
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_search_index') === true) {
			return $schema;
		}

		$table = $schema->createTable('openregister_search_index');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('object_uuid', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('register_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('search_text', Types::TEXT, ['notnull' => false]);
		$table->addColumn('indexed_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['object_uuid'], 'uniq_or_search_index_uuid');
		$table->addIndex(['register_id', 'schema_id'], 'idx_or_search_index_table');
		$output->info('Created openregister_search_index table');

		return $schema;
	}//end changeTargetedSchema()
}//end class
