<?php

/**
 * Create the `openregister_id_scheme_runs` table.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Create the `openregister_id_scheme_runs` table.
 *
 * `active_sequence` carries the sequence name only while a run runs; its
 * unique index lets one run per sequence exist at a time (NULLs do not
 * collide on either database).
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
class Version1Date20261114181600 extends TargetedMigrationStep {
	/**
	 * The columns of openregister_id_scheme_runs, in order: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const COLUMNS = [
		'id'              => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'sequence'        => [Types::STRING, ['notnull' => true, 'length' => 128]],
		'active_sequence' => [Types::STRING, ['notnull' => false, 'length' => 128]],
		'register_id'     => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'       => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'property'        => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'previous_format' => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'state'           => [Types::STRING, ['notnull' => true, 'length' => 16]],
		'total'           => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'processed'       => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'rewritten'       => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'skipped'         => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'failed'          => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'started_by'      => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'started'         => [Types::DATETIME, ['notnull' => false]],
		'finished'        => [Types::DATETIME, ['notnull' => false]],
		'last_error'      => [Types::TEXT, ['notnull' => false]],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null when no change.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_id_scheme_runs') === true) {
			return $schema;
		}

		$table = $schema->createTable('openregister_id_scheme_runs');
		foreach (self::COLUMNS as $name => [$type, $columnOptions]) {
			$table->addColumn($name, $type, $columnOptions);
		}

		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['active_sequence'], 'idx_or_idsr_active');
		$table->addIndex(['sequence'], 'idx_or_idsr_sequence');

		$output->info('Created openregister_id_scheme_runs table');

		return $schema;
	}//end changeTargetedSchema()
}//end class
