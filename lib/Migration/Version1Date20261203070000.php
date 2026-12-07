<?php

/**
 * The groups a timeline entry is for.
 *
 * A timeline entry may name the Nextcloud groups that may read it
 * (`audience_groups`, stored as `,group-a,group-b,` so a reader's group is
 * matched in the statement). Nullable: an entry stored before this step, or
 * one that names no groups, is read as its visibility says.
 *
 * Idempotent: the column is added only when absent.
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
 * @spec openspec/changes/archive/2026-12-05-a-timeline-entry-for-named-groups-only/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Add the nullable audience_groups column to openregister_timeline_entries.
 *
 * @spec openspec/changes/archive/2026-12-05-a-timeline-entry-for-named-groups-only/tasks.md#task-1.1
 */
class Version1Date20261203070000 extends TargetedMigrationStep {

	/**
	 * The added column.
	 */
	public const COLUMN = 'audience_groups';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not.
	 *
	 * @spec openspec/changes/archive/2026-12-05-a-timeline-entry-for-named-groups-only/tasks.md#task-1.1
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_timeline_entries') === false) {
			return $schema;
		}

		$table = $schema->getTable('openregister_timeline_entries');
		if ($table->hasColumn(self::COLUMN) === false) {
			$table->addColumn(self::COLUMN, Types::TEXT, ['notnull' => false]);
			$output->info('Added ' . self::COLUMN . ' to openregister_timeline_entries');
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
