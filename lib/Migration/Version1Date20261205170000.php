<?php

/**
 * OpenRegister Version1Date20261205170000
 *
 * Creates openregister_event_snapshots: the state an object had before an
 * update or delete whose event runs in a background job
 * (object-write-at-instance-floor task 7).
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Creates the table that holds a deferred event's state from before the write.
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */
class Version1Date20261205170000 extends TargetedMigrationStep {

	/**
	 * Create the table when it is not there yet.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_event_snapshots') === true) {
			return $schema;
		}

		$table = $schema->createTable('openregister_event_snapshots');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('object_uuid', Types::STRING, ['notnull' => true, 'length' => 255]);
		// MEDIUMTEXT on MySQL/MariaDB; an object can exceed TEXT's 64 KB.
		$table->addColumn('payload', Types::TEXT, ['notnull' => true, 'length' => 16777215]);
		$table->addColumn('created', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['created'], 'or_evsnap_created_idx');

		$output->info('Created openregister_event_snapshots');

		return $schema;
	}//end changeTargetedSchema()
}//end class
