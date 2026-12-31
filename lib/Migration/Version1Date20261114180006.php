<?php

/**
 * Create `openregister_upload_sessions` for uploads in parts.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * The upload sessions table: one row per upload in parts (REQ-LFH-002).
 *
 * Idempotent: created only when absent.
 *
 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-1
 */
class Version1Date20261114180006 extends TargetedMigrationStep {

	/**
	 * The JSON file beside this migration that holds the table it creates: its columns (name => [type, options])
	 * and its indexes (name => [columns, unique]). The primary key is `id`.
	 */
	private const TABLE_FILE = __DIR__ . '/upload-sessions-table.json';

	/**
	 * The table.
	 */
	public const TABLE = 'openregister_upload_sessions';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-1
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(self::TABLE) === true) {
			return $schema;
		}

		$definition = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint  = new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']);
		$blueprint->createIn(schema: $schema, tableName: self::TABLE);
		$output->info('Created ' . self::TABLE . ' for uploads in parts.');

		return $schema;
	}//end changeTargetedSchema()
}//end class
