<?php

/**
 * Migration creating `openregister_notif_dispatch_log`.
 *
 * Stores one row per (notification_slug, idempotency_key) first
 * dispatch so the notification engine can deduplicate subsequent
 * dispatches with the same key within a configurable window (default
 * 24 h). Closes the scholiq deps idempotency requirement:
 *
 * "Dispatches MUST be stored in a dedupe table; the second dispatch
 * with the same key MUST be a no-op."
 *
 * Schema:
 * - id                — autoincrement PK
 * - notification_slug — annotation key that fired (e.g. `reminderT30`)
 * - idempotency_key   — resolved key template (e.g. `uuid-123-T30-2026-06-01`)
 * - dispatched_at     — wall-clock timestamp of the first dispatch
 *
 * Indexes:
 * - unique (notification_slug, idempotency_key) — prevents duplicate rows
 *   and is the primary lookup path for the dedupe check
 * - (dispatched_at) — used by the prune query to clean up expired rows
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
 * Create the notification dispatch log table for idempotency-key dedup.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class Version1Date20260511120000 extends SimpleMigrationStep {
	/**
	 * The file that describes the notification dispatch log table: its columns in order, the unique notification
	 * slug and idempotency key index, and the dispatched-at index.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/notification-dispatch-log-table.json';

	/**
	 * Add the openregister_notif_dispatch_log table when missing.
	 *
	 * @param IOutput $output Migration output sink.
	 * @param Closure(): ISchemaWrapper $schemaClosure Closure returning the ISchemaWrapper.
	 * @param array<string, mixed> $options Migration options (unused).
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_notif_dispatch_log') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_notif_dispatch_log'
		);

		return $schema;
	}//end changeSchema()
}//end class
