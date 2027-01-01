<?php

/**
 * OpenRegister Migration Version1Date20250126000000
 *
 * Migration to create webhook_logs table for webhook delivery logging.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create webhook_logs table for webhook delivery logging
 *
 * @spec openspec/specs/webhooks/spec.md
 */
class Version1Date20251216100000 extends SimpleMigrationStep {
	/**
	 * The file that describes the webhook log table and its foreign key to the webhooks.
	 *
	 * The request body is stored to debug failures; `attempt` and `next_retry_at` drive the retries,
	 * and a log row goes with its webhook (ON DELETE CASCADE).
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/webhook-logs-table.json';

	/**
	 * Change schema to create webhook_logs table
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure The `\Closure` returns a `ISchemaWrapper`
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 *
	 * @spec openspec/specs/webhooks/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_webhook_logs') === true) {
			return $schema;
		}

		$definition = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint  = new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']);
		$table      = $blueprint->createIn(schema: $schema, tableName: 'openregister_webhook_logs');

		$this->addForeignKey(table: $table, foreignKey: $definition['foreignKey']);

		return $schema;
	}//end changeSchema()

	/**
	 * Tie the log table to the webhooks, so a log row goes with its webhook.
	 *
	 * @param object               $table      The webhook log table.
	 * @param array<string, mixed> $foreignKey The foreign key: table, local and foreign columns, options.
	 *
	 * @return void
	 */
	private function addForeignKey(object $table, array $foreignKey): void {
		$table->addForeignKeyConstraint(
			foreignTable: $foreignKey['table'],
			localColumnNames: $foreignKey['local'],
			foreignColumnNames: $foreignKey['foreign'],
			options: $foreignKey['options']
		);
	}//end addForeignKey()
}//end class
