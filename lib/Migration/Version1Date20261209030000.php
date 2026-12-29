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
use OCP\Migration\IOutput;

/**
 * Adds `openregister_import_provenance`: one row per migrated record, keyed by the
 * destination register and schema and the record's provider and source identifier.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
 */
class Version1Date20261209030000 extends TargetedMigrationStep {

	/**
	 * The JSON file beside this migration that holds the table it creates: its columns (name => [type, options])
	 * and its indexes (name => [columns, unique]). The primary key is `id`.
	 */
	private const TABLE_FILE = __DIR__ . '/import-provenance-table.json';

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

		$definition = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint  = new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_import_provenance');
		$output->info('Created openregister_import_provenance');

		return $schema;
	}//end changeTargetedSchema()
}//end class
