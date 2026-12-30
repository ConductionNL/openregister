<?php

/**
 * Data sync / harvesting — per-record tracking table.
 *
 * Creates `openregister_sync_records`, one row per source record across a
 * harvest execution, tracking it through the gather -> fetch -> import
 * stages with a status, content hash (change detection), raw fetched data,
 * error detail and attempt count (retry/backoff). Enables resume-after-
 * failure and detailed execution reporting per the data-sync-harvesting spec.
 *
 *  - id (bigint, PK, autoincrement)
 *  - uuid (string 36, not null)
 *  - source_id (bigint, not null) — owning source
 *  - execution_id (string 36, not null) — groups one sync run
 *  - external_id (string 255) — source record identifier
 *  - status (string 32, not null, default 'pending')
 *  - object_uuid (string 36) — local object created/updated
 *  - content_hash (string 64) — change detection
 *  - raw_data (text/json) — raw fetched payload
 *  - error_message (text) — failure detail
 *  - attempts (int, default 0) — retry counter
 *  - organisation (string 36) — tenant slice
 *  - created / updated (datetime, not null)
 *
 * Idempotent: creates the table only when absent.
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
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create the openregister_sync_records table.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
class Version1Date20260614110000 extends SimpleMigrationStep {

	/**
	 * The table's columns, in order: name => [type, options].
	 */
	private const COLUMNS = [
		'id'            => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'          => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'source_id'     => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'execution_id'  => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'external_id'   => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'status'        => [Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'pending']],
		'object_uuid'   => [Types::STRING, ['notnull' => false, 'length' => 36]],
		'content_hash'  => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'raw_data'      => [Types::TEXT, ['notnull' => false]],
		'error_message' => [Types::TEXT, ['notnull' => false]],
		'attempts'      => [Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]],
		'organisation'  => [Types::STRING, ['notnull' => false, 'length' => 36]],
		'created'       => [Types::DATETIME, ['notnull' => true]],
		'updated'       => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The table's indexes, in order: name => [columns, unique].
	 */
	private const INDEXES = [
		'idx_syncrec_uuid'       => [['uuid'], true],
		'idx_syncrec_exec'       => [['execution_id'], false],
		'idx_syncrec_src_status' => [['source_id', 'status'], false],
		'idx_syncrec_src_ext'    => [['source_id', 'external_id'], false],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_sync_records') === true) {
			return $schema;
		}

		(new TableBlueprint(columns: self::COLUMNS, indexes: self::INDEXES))->createIn(schema: $schema, tableName: 'openregister_sync_records');

		$output->info('Created openregister_sync_records table');

		return $schema;
	}//end changeSchema()
}//end class
