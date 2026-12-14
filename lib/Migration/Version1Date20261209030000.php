<?php

/**
 * Creates the ledger that remembers which object a migrated record became (#4167).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Adds `openregister_import_provenance`: one row per migrated record, keyed by the
 * destination register and schema and the record's provider and source identifier.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */
class Version1Date20261209030000 extends TargetedMigrationStep {

	/**
	 * Create the ledger table when it is absent.
	 *
	 * @param IOutput $output        The migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array   $options       The migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_import_provenance') === true) {
			return $schema;
		}

		$table = $schema->createTable('openregister_import_provenance');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('register_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('schema_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('provider', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('source_identifier', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('object_uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('created', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['register_id', 'schema_id', 'provider', 'source_identifier'], 'or_impprov_src_uniq');
		$table->addIndex(['object_uuid'], 'or_impprov_obj_idx');

		$output->info('Created openregister_import_provenance');

		return $schema;
	}//end changeTargetedSchema()
}//end class
