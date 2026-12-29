<?php

/**
 * Migration creating `oc_openregister_notification_readstate`.
 *
 * Cross-channel read/unread tracking per (user_id, notification_id)
 * tuple. NC's INotificationManager already tracks the in-app
 * `nc-notification` channel; this table extends the contract to
 * email / webhook / talk channels by recording when the user
 * acknowledged a notification on any channel.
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
 * @spec openspec/specs/notificatie-engine/spec.md "Read/unread tracking MUST be maintained per user per notification"
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the cross-channel notification read-state table.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-read-unread-tracking-must-be-maintained-per-user-per-notification
 */
class Version1Date20260502190000 extends SimpleMigrationStep {
	/**
	 * The file that describes the notification read-state table: its columns in order, the unique user and
	 * notification index and the user index.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/notification-readstate-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-read-unread-tracking-must-be-maintained-per-user-per-notification
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_notification_readstate') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_notification_readstate'
		);

		return $schema;
	}//end changeSchema()
}//end class
