<?php

/**
 * Document store moves: the mapping from each moved node to its copy.
 *
 * One row per file, folder or earlier version copied by
 * `occ openregister:document-store:move`: the old node id, the new one, the
 * SHA-256 both were checked against, and how far the row got (copied,
 * verified, switched or refused, with the reason). A rerun continues from these
 * rows, and `--purge-source` deletes only files whose row is switched.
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
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Create the document store move table.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class Version1Date20261114100018 extends TargetedMigrationStep {

	/**
	 * The table's columns, in order: name => [type, options].
	 */
	private const COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'register_id'  => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'old_id'       => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'new_id'       => [Types::BIGINT, ['notnull' => false, 'unsigned' => true]],
		'kind'         => [Types::STRING, ['notnull' => true, 'length' => 16]],
		'version_time' => [Types::BIGINT, ['notnull' => false]],
		'sha256'       => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'state'        => [Types::STRING, ['notnull' => true, 'length' => 16]],
		'reason'       => [Types::STRING, ['notnull' => false, 'length' => 1024]],
		'moved_at'     => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The table's indexes, in order: name => [columns, unique].
	 */
	private const INDEXES = [
		'idx_or_docmove_reg_state' => [['register_id', 'state'], false],
		'idx_or_docmove_old'       => [['old_id'], false],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_document_moves') === true) {
			return $schema;
		}

		(new TableBlueprint(columns: self::COLUMNS, indexes: self::INDEXES))->createIn(schema: $schema, tableName: 'openregister_document_moves');

		$output->info('Created openregister_document_moves table');

		return $schema;

	}//end changeTargetedSchema()
}//end class
