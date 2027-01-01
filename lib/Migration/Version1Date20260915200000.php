<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Notification routing: the event id, the group defaults and the broadcast.
 *
 * Three add-only pieces of one change.
 *
 * `event_id` on the notification history is what makes one firing readable as
 * one thing. A rule that notifies a caseworker and calls an integration writes
 * a row per transport, each with its own outcome, and until now the only way to
 * tell they belonged together was to compare timestamps and hope.
 *
 * The broadcast tables hold the loudest act the system has: one message to
 * every user. Who sent it, what it said and the period it is shown for live on
 * the broadcast row, and the receipt row is what makes "once" true per person
 * rather than per page load.
 *
 * Group defaults are deliberately NOT a table here: they are app config, the
 * same store the per-user overrides already use, so a group with no default
 * costs nothing and adding a schema needs no migration.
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
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Adds the dispatch event id and the broadcast tables.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class Version1Date20260915200000 extends TargetedMigrationStep {

	/**
	 * The notification history, which gains the event id.
	 */
	private const HISTORY_TABLE = 'openregister_notification_history';

	/**
	 * The file that describes the broadcast table (one administered message to every user) and the
	 * receipt table (one row per user who has seen a broadcast).
	 *
	 * `or_notif_bc_period` serves the read every page does: what is showing right now. "Once" is the
	 * receipt's unique (broadcast_uuid, user_id) index: acknowledging twice refreshes one row rather than
	 * writing a second, so a double-click cannot make the record say two people saw it.
	 *
	 * @var string
	 */
	private const TABLES_FILE = __DIR__ . '/notification-broadcast-tables.json';

	/**
	 * Add the event id and create the broadcast tables when absent.
	 *
	 * Add-only throughout: nothing existing is altered, renamed or dropped, and
	 * every piece is guarded by its own `hasTable()` / `hasColumn()` so a rerun
	 * is a no-op.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when nothing changed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = 0;

		$changed += $this->addEventId(schema: $schema);
		$changed += $this->createBroadcastTables(schema: $schema);

		if ($changed === 0) {
			$output->info('notification routing: event id and broadcast tables already present, nothing to do');
			return $schema;
		}

		return $schema;

	}//end changeTargetedSchema()

	/**
	 * Add `event_id` to the notification history, and the index that reads it.
	 *
	 * Nullable, because every row written before this column existed belongs to
	 * a firing nobody recorded an id for, and inventing one after the fact would
	 * claim a grouping that was never observed.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return integer How many pieces were added.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-one-rule-reaches-a-person-and-an-integration-recorded-once-req-nrg-004
	 */
	private function addEventId(ISchemaWrapper $schema): int {
		if ($schema->hasTable(self::HISTORY_TABLE) === false) {
			return 0;
		}

		$table = $schema->getTable(self::HISTORY_TABLE);

		return $this->addEventIdColumn(table: $table) + $this->addEventIdIndex(table: $table);
	}//end addEventId()

	/**
	 * Add the nullable `event_id` column when the history does not have it.
	 *
	 * @param object $table The notification history table.
	 *
	 * @return integer 1 when the column was added, 0 when it was already there.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-one-rule-reaches-a-person-and-an-integration-recorded-once-req-nrg-004
	 */
	private function addEventIdColumn(object $table): int {
		if ($table->hasColumn('event_id') === true) {
			return 0;
		}

		$table->addColumn('event_id', Types::STRING, ['notnull' => false, 'length' => 64]);

		return 1;
	}//end addEventIdColumn()

	/**
	 * Add the index on `event_id`, the whole point of the column: every transport of one firing, in one read.
	 *
	 * @param object $table The notification history table.
	 *
	 * @return integer 1 when the index was added, 0 when it was already there.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-one-rule-reaches-a-person-and-an-integration-recorded-once-req-nrg-004
	 */
	private function addEventIdIndex(object $table): int {
		if ($table->hasIndex('or_notif_event') === true) {
			return 0;
		}

		$table->addIndex(['event_id'], 'or_notif_event');

		return 1;
	}//end addEventIdIndex()

	/**
	 * Create the broadcast and receipt tables when they are absent.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return integer How many tables were created.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-broadcast-reaches-every-user-once-recorded-req-nrg-005
	 */
	private function createBroadcastTables(ISchemaWrapper $schema): int {
		$created = 0;
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === true) {
				continue;
			}

			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			$created++;
		}

		return $created;
	}//end createBroadcastTables()
}//end class
