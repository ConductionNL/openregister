<?php

/**
 * Anonymisation log table migration.
 *
 * Adds the `openregister_anonymisation_log` table that records anonymisation
 * runs against `OCP\Files\File` nodes. Each row captures the input file id,
 * the originating Object UUID (when applicable), the per-format sanitisation
 * report (as JSON), the engine used, and basic timing data.
 *
 * The `sanitization` column is the JSON payload produced by
 * {@see \OCA\OpenRegister\Files\Service\File\SanitizationReport::jsonSerialize}. It
 * is NULL for non-Office anonymisations (PDF, plain text) and pre-sanitisation
 * legacy runs.
 *
 *  - id (bigint, PK, autoincrement)
 *  - file_id (bigint, not null, indexed) — NC file id of the source
 *  - object_uuid (string 36, nullable, indexed) — register object that owned the file
 *  - register_id (bigint unsigned, nullable, indexed)
 *  - schema_id (bigint unsigned, nullable, indexed)
 *  - mime_type (string 191, not null) — observed input MIME
 *  - engine (string 64, not null) — sanitiser/anonymiser class name
 *  - status (string 32, not null) — `success` | `failure`
 *  - reason (string 64, nullable) — failure reason code (e.g. `encrypted`)
 *  - sanitization (text/JSON, nullable) — serialised SanitizationReport
 *  - replacements (integer, not null, default 0) — distinct replacements applied
 *  - duration_ms (integer, nullable) — wall-clock duration of the run
 *  - created (datetime, not null)
 *
 * Idempotent: creates the table if missing.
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
 * @spec openspec/specs/office-document-sanitization/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create the openregister_anonymisation_log table.
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */
class Version1Date20260611000000 extends SimpleMigrationStep {

	/**
	 * The log table's columns, in order: name => [type, options].
	 */
	private const COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'file_id'      => [Types::BIGINT, ['notnull' => true]],
		'object_uuid'  => [Types::STRING, ['notnull' => false, 'length' => 36, 'default' => null]],
		'register_id'  => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'schema_id'    => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'mime_type'    => [Types::STRING, ['notnull' => true, 'length' => 191, 'default' => '']],
		'engine'       => [Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']],
		'status'       => [Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'success']],
		'reason'       => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
		'sanitization' => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'replacements' => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'duration_ms'  => [Types::INTEGER, ['notnull' => false, 'default' => null]],
		'created'      => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The log table's indexes, in order: name => [columns, unique].
	 */
	private const INDEXES = [
		'idx_anonlog_file'     => [['file_id'], false],
		'idx_anonlog_object'   => [['object_uuid'], false],
		'idx_anonlog_register' => [['register_id'], false],
		'idx_anonlog_schema'   => [['schema_id'], false],
		'idx_anonlog_created'  => [['created'], false],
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
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_anonymisation_log') === true) {
			return $schema;
		}

		(new TableBlueprint(columns: self::COLUMNS, indexes: self::INDEXES))->createIn(schema: $schema, tableName: 'openregister_anonymisation_log');

		$output->info('Created openregister_anonymisation_log table');

		return $schema;
	}//end changeSchema()
}//end class
