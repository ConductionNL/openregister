<?php

/**
 * Migration creating `oc_openregister_notification_subscriptions`.
 *
 * Per-user subscription scoping: a row binds (user_id, register_id?,
 * schema_id?) so the dispatcher can short-circuit recipient resolution
 * to users who have explicitly opted into the register or schema.
 *
 * Either register_id or schema_id (or both) MUST be set; nullable
 * columns let the same table model "subscribe to a whole register"
 * AND "subscribe to a single schema across registers".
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
 * @spec openspec/specs/notificatie-engine/spec.md "Users MUST be able to manage their notification preferences"
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the notification subscriptions table.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class Version1Date20260502200000 extends SimpleMigrationStep {
	/**
	 * The file that describes the notification subscriptions table: its columns in order, the unique user, register
	 * and schema index, and the user and register-schema indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/notification-subscriptions-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_notification_subscriptions') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_notification_subscriptions'
		);

		return $schema;
	}//end changeSchema()
}//end class
