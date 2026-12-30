<?php

/**
 * Create the durable business-timer store: `openregister_flow_timers`,
 * `openregister_flow_timer_fires` and `openregister_flow_timer_events`.
 *
 * FLOW-BUSINESS-TIMERS (openspec/changes/flow-business-timers). The timer
 * table holds a BUDGET and a suspension ledger, not a target instant
 * (design D-2): `budget_value`/`budget_unit` say what the term is,
 * `consumed_value` how much of it has run, `running_since` when the current
 * running segment began, and `fire_at`/`next_rung_at` are materialised
 * derivations of those inputs so the sweep can be an index range scan
 * (design D-8). There is deliberately NO `overdue`, `is_overdue` or
 * `days_overdue` column: overdue is `state = 'armed' AND fire_at < now`,
 * computed on read, and a suspended timer has a NULL `fire_at` so it cannot
 * satisfy it.
 *
 * The fire ledger is UNIQUE on `(timer_uuid, rung_key)`: the constraint the
 * whole at-most-once argument for escalation rungs rests on (design D-7). The
 * event table is append-only evidence with no update or delete path.
 *
 * Strictly additive: no existing table is altered. Idempotent: each table is
 * created only when absent. Every index name stays within the 30-character
 * limit, matching `or_flowtrig_match_idx`.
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
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds the three business-timer tables.
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
 */
class Version1Date20260901170000 extends SimpleMigrationStep {
	/**
	 * The timer table.
	 *
	 * @var string
	 */
	public const TABLE_TIMERS = 'openregister_flow_timers';

	/**
	 * The rung dedup ledger.
	 *
	 * @var string
	 */
	public const TABLE_FIRES = 'openregister_flow_timer_fires';

	/**
	 * The append-only evidence log.
	 *
	 * @var string
	 */
	public const TABLE_EVENTS = 'openregister_flow_timer_events';

	/**
	 * The JSON file beside this migration that holds the timer, fire and event tables, in creation order: each
	 * with its columns (name => [type, options]) and its indexes (name => [columns, unique]), and a `comments`
	 * map that explains the column groups and indexes. Every table's primary key is `id`.
	 */
	private const TABLES_FILE = __DIR__ . '/timer-tables.json';

	/**
	 * Change the database schema: create each table of TABLES_FILE that is missing.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when nothing changed.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();

		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === false) {
				(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			}
		}

		return $schema;
	}//end changeSchema()
}//end class
