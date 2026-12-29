<?php

/**
 * Migration creating `openregister_notification_history`.
 *
 * Records every notification dispatch (channel + recipient + rule)
 * so operators have an audit trail of what was sent, when, and to
 * whom. Closes the `notificatie-engine` spec's
 * "Notification history MUST be stored and queryable for audit
 * purposes" requirement — the existing `oc_openregister_webhook_logs`
 * only covers webhook deliveries, and `oc_activity` records what
 * happened to the object but not which notification rule fired.
 *
 * Schema:
 * - id (autoincrement)
 * - rule_id           — annotation key (per-schema rule identifier)
 * - schema_id         — schema the rule lives on
 * - register_id       — register the object lives in
 * - object_uuid       — object the event happened on
 * - channel           — `nc-notification` | `email` | `activity`
 *                       | `webhook` | `talk`
 * - recipient         — uid for per-recipient channels, `__webhook__`
 *                       / `__talk__` for broadcast channels
 * - subject           — interpolated subject string actually emitted
 * - status            — `dispatched` | `rate-limited` | `failed`
 * - error_message     — populated when status == failed
 * - locale            — locale of the recipient (or null for broadcast)
 * - dispatched_at     — wall-clock timestamp
 *
 * Indexes:
 * - (object_uuid, dispatched_at) for "what fired for this object"
 * - (rule_id, dispatched_at)     for "what fired for this rule"
 * - (recipient, dispatched_at)   for "what fired for this user"
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create notification history table.
 */
class Version1Date20260501100000 extends SimpleMigrationStep {
	/**
	 * The openregister_notification_history table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/notification-history-table.json';

	/**
	 * Add the openregister_notification_history table when missing.
	 *
	 * @param IOutput $output Migration output sink.
	 * @param Closure(): ISchemaWrapper $schemaClosure Closure returning the ISchemaWrapper.
	 * @param array<string, mixed> $options Migration options (unused).
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_notification_history') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_notification_history');

		return $schema;
	}//end changeSchema()
}//end class
