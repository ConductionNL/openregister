<?php

/**
 * Subject exports — a data subject's own copy, its lifecycle and its expiry.
 *
 * Creates openregister_subject_exports: one row per request for everything the
 * instance holds about one person. The row is the request, not the file. The
 * bytes are re-assembled under the requester's own scope at download time and
 * never written to rest, so what the table keeps is who asked, about whom,
 * when it became ready, what it contained and when the delivery stops working.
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
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Create the subject export table.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */
class Version1Date20260916111500 extends TargetedMigrationStep {
	/**
	 * The columns of openregister_subject_exports, in order: name => [type, options].
	 *
	 * `expires_at` is the moment the delivery stops working. Not decoration: the download asks this column before it
	 * assembles anything.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'         => [Types::STRING, ['notnull' => false, 'length' => 36]],
		'subject'      => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'subject_type' => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'status'       => [Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'pending']],
		'requested_by' => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'request_id'   => [Types::STRING, ['notnull' => false, 'length' => 128]],
		'object_count' => [Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]],
		'content_hash' => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'error'        => [Types::TEXT, ['notnull' => false]],
		'ready_at'     => [Types::DATETIME, ['notnull' => false]],
		'expires_at'   => [Types::DATETIME, ['notnull' => false]],
		'delivered_at' => [Types::DATETIME, ['notnull' => false]],
		'created'      => [Types::DATETIME, ['notnull' => false]],
		'updated'      => [Types::DATETIME, ['notnull' => false]],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_subject_exports') === false) {
			$table = $schema->createTable('openregister_subject_exports');
			foreach (self::COLUMNS as $name => [$type, $columnOptions]) {
				$table->addColumn($name, $type, $columnOptions);
			}

			$this->addKeys(table: $table);

			$output->info('Created openregister_subject_exports table');
		}//end if

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add the primary key and the indexes of openregister_subject_exports.
	 *
	 * @param mixed $table The new table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 *
	 * @return void
	 */
	private function addKeys($table): void {
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['uuid'], 'idx_or_subjexp_uuid');
		$table->addIndex(['subject'], 'idx_or_subjexp_subject');
		$table->addIndex(['requested_by', 'status'], 'idx_or_subjexp_actor');
		$table->addIndex(['status', 'expires_at'], 'idx_or_subjexp_expiry');
	}//end addKeys()
}//end class
