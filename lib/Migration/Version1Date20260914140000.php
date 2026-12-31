<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The object read-state table: one row per (user, object) the user has seen.
 *
 * Per-user, per-object state stored OUTSIDE the object, exactly as a watcher
 * and a favourite are, so that reading an object writes no audit entry and cuts
 * no version on it.
 *
 * The unique index on (user_id, object_uuid) is what makes opening an object
 * idempotent: opening it twice refreshes one row rather than writing a second,
 * and it is the index the `_unread` lens's correlated `NOT EXISTS` reads.
 *
 * `register` and `schema` are carried on the row so a narrowed lens and a purge
 * by register stay a single statement without joining the per-schema object
 * table. `sub_seen` holds one JSON map of sub-resource name to the moment that
 * tab was last read, because a page renders every tab at once and a row per tab
 * would be a join per tab.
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
 * @spec openspec/specs/object-read-state/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\Migration\IOutput;

/**
 * Creates the object read-state table and widens the notification history.
 *
 * @spec openspec/specs/object-read-state/spec.md
 */
class Version1Date20260914140000 extends TargetedMigrationStep {

	/**
	 * The read-state table.
	 */
	private const TABLE = 'openregister_object_read_state';

	/**
	 * The notification history table, which gains four nullable columns.
	 */
	private const HISTORY_TABLE = 'openregister_notification_history';

	/**
	 * The read-state columns, in order: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const READ_STATE_COLUMNS = [
		'id' => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
		'user_id' => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register' => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'schema' => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'last_seen_at' => [Types::DATETIME_MUTABLE, ['notnull' => true]],
		'sub_seen' => [Types::JSON, ['notnull' => false]],
		'created' => [Types::DATETIME_MUTABLE, ['notnull' => true]],
	];

	/**
	 * The notification history columns, in order: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const HISTORY_COLUMNS = [
		'read_at' => [Types::DATETIME_MUTABLE, ['notnull' => false]],
		'subject_type' => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'subject_id' => [Types::STRING, ['notnull' => false, 'length' => 128]],
		'snoozed_until' => [Types::DATETIME_MUTABLE, ['notnull' => false]],
		'archived_at' => [Types::DATETIME_MUTABLE, ['notnull' => false]],
	];

	/**
	 * Create the table when absent, and widen the notification history.
	 *
	 * Add-only in both halves: the table is created only when it is missing,
	 * and each history column is added only when `hasColumn()` says it is not
	 * there. Nothing existing is altered, renamed or dropped.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when nothing changed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/specs/object-read-state/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema  = $schemaClosure();
		$changed = $this->createReadStateTable(schema: $schema);

		$changed += $this->widenNotificationHistory(schema: $schema);

		if ($changed === 0) {
			$output->info('object read state: table and notification columns already present, nothing to do');
		}

		return $schema;

	}//end changeTargetedSchema()

	/**
	 * Create the read-state table when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return integer 1 when the table was created, 0 when it was already there.
	 */
	private function createReadStateTable(ISchemaWrapper $schema): int {
		if ($schema->hasTable(self::TABLE) === true) {
			return 0;
		}

		$table = $schema->createTable(self::TABLE);
		foreach (self::READ_STATE_COLUMNS as $name => [$type, $spec]) {
			$table->addColumn($name, $type, $spec);
		}

		$table->setPrimaryKey(['id']);
		// One read state per (user, object): seeing it twice is seeing it once.
		$table->addUniqueIndex(['user_id', 'object_uuid'], 'or_readstate_user_object');
		// The invalidation and the purge: every reader of this object.
		$table->addIndex(['object_uuid'], 'or_readstate_object');
		// The narrowed `_unread` lens: what has this user seen, here.
		$table->addIndex(['user_id', 'register', 'schema'], 'or_readstate_user_scope');

		return 1;
	}//end createReadStateTable()

	/**
	 * Add the read stamp, the subject axis and the snooze and archive stamps.
	 *
	 * `subject_type` and `subject_id` give the notification list an axis: a bell
	 * with four hundred entries is unusable without one, and the existing
	 * `schema_id` answers a different question (which schema produced the rule)
	 * than "what is this notice about". `snoozed_until` returns a notice to the
	 * bell on a date and `archived_at` takes it out without claiming it was
	 * read, so neither can live in `openregister_notification_readstate`, whose
	 * `read_at` is NOT NULL and would force an archive to lie about a read.
	 *
	 * `read_at` lands here beside them for the same reason, and because a
	 * history row already carries exactly ONE recipient, so the row IS the
	 * per-user fact. That is not a second home for an existing one: a grep of
	 * `lib/` on 2026-09-14 finds NotificationReadStateMapper with no caller at
	 * all. It stays for identifiers that are not history rows (a core
	 * notification id, a channel token), and NotificationClearingService is the
	 * one writer of this column.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return integer How many columns were added.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	private function widenNotificationHistory(ISchemaWrapper $schema): int {
		if ($schema->hasTable(self::HISTORY_TABLE) === false) {
			return 0;
		}

		$table = $schema->getTable(self::HISTORY_TABLE);
		$added = $this->addMissingHistoryColumns(table: $table);

		if ($added > 0 && $table->hasIndex('or_notif_recipient_subject') === false) {
			// The bell's own read: this user's notices, narrowed to one axis.
			$table->addIndex(['recipient', 'subject_type'], 'or_notif_recipient_subject');
		}

		return $added;

	}//end widenNotificationHistory()

	/**
	 * Add each history column the table lacks.
	 *
	 * @param ITable|Table $table The history table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 *
	 * @return integer How many columns were added.
	 */
	private function addMissingHistoryColumns($table): int {
		$added = 0;
		foreach (self::HISTORY_COLUMNS as $name => [$type, $spec]) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, $type, $spec);
				$added++;
			}
		}

		return $added;
	}//end addMissingHistoryColumns()
}//end class
