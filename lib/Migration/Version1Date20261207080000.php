<?php

/**
 * OpenRegister Version1Date20261207080000
 *
 * Adds public_summary and public_location to openregister_calendar_links: the
 * words a linked event shows to the person the object is about, set only when
 * the event is meant for them (calendar-link-public-words).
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
 * Adds the two nullable columns that make a calendar link public.
 *
 * @spec openspec/changes/calendar-link-public-words/specs/calendar-link-public-words/spec.md#requirement-a-calendar-link-may-carry-public-words
 */
class Version1Date20261207080000 extends TargetedMigrationStep {

	/**
	 * The two columns, both nullable: null keeps the event internal.
	 */
	public const COLUMNS = ['public_summary', 'public_location'];

	/**
	 * Add the columns when they are not there yet.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/changes/calendar-link-public-words/specs/calendar-link-public-words/spec.md#requirement-a-calendar-link-may-carry-public-words
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_calendar_links') === false) {
			return $schema;
		}

		$table   = $schema->getTable('openregister_calendar_links');
		$changed = false;
		foreach (self::COLUMNS as $column) {
			if ($table->hasColumn($column) === false) {
				$table->addColumn($column, Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]);
				$changed = true;
			}
		}

		if ($changed === false) {
			return $schema;
		}

		$output->info('Added public_summary and public_location to openregister_calendar_links');

		return $schema;
	}//end changeTargetedSchema()
}//end class
