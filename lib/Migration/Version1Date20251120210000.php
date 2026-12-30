<?php

/**
 * OpenRegister Migration Version1Date20251120210000
 *
 * Migration to create webhooks table for webhook integration.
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
use InvalidArgumentException;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create webhooks table for webhook integration
 */
class Version1Date20251120210000 extends SimpleMigrationStep {
	/**
	 * The webhooks table, step by step in the order they are applied: columns, the primary key and the indexes.
	 */
	private const WEBHOOKS_TABLE = [
		// Primary key.
		['column', 'id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		// Set primary key immediately to ensure it's available for foreign key references.
		['primary', ['id']],
		// UUID for external reference.
		['column', 'uuid', Types::STRING, ['notnull' => true, 'length' => 255]],
		// Webhook name/description.
		['column', 'name', Types::STRING, ['notnull' => true, 'length' => 255]],
		// Target URL.
		['column', 'url', Types::STRING, ['notnull' => true, 'length' => 1024]],
		// HTTP method (POST, PUT, GET, etc.).
		['column', 'method', Types::STRING, ['notnull' => true, 'length' => 10, 'default' => 'POST']],
		// Events to listen to (JSON array).
		['column', 'events', Types::TEXT, ['notnull' => true]],
		// Custom headers (JSON object).
		['column', 'headers', Types::TEXT, ['notnull' => false]],
		// Secret for signing payloads.
		['column', 'secret', Types::STRING, ['notnull' => false, 'length' => 255]],
		// Is webhook enabled.
		['column', 'enabled', Types::BOOLEAN, ['notnull' => true, 'default' => true]],
		// Organisation (multi-tenancy).
		['column', 'organisation', Types::STRING, ['notnull' => false, 'length' => 255]],
		// Event filters (JSON object).
		['column', 'filters', Types::TEXT, ['notnull' => false]],
		// Delivery configuration.
		['column', 'retry_policy', Types::STRING, ['notnull' => true, 'length' => 50, 'default' => 'exponential']],
		['column', 'max_retries', Types::INTEGER, ['notnull' => true, 'default' => 3]],
		['column', 'timeout', Types::INTEGER, ['notnull' => true, 'default' => 30]],
		// Statistics.
		['column', 'last_triggered_at', Types::DATETIME, ['notnull' => false]],
		['column', 'last_success_at', Types::DATETIME, ['notnull' => false]],
		['column', 'last_failure_at', Types::DATETIME, ['notnull' => false]],
		['column', 'total_deliveries', Types::INTEGER, ['notnull' => true, 'default' => 0]],
		['column', 'successful_deliveries', Types::INTEGER, ['notnull' => true, 'default' => 0]],
		['column', 'failed_deliveries', Types::INTEGER, ['notnull' => true, 'default' => 0]],
		// Timestamps.
		['column', 'created', Types::DATETIME, ['notnull' => true]],
		['column', 'updated', Types::DATETIME, ['notnull' => true]],
		// Configuration (JSON object for additional webhook configuration).
		['column', 'configuration', Types::TEXT, ['notnull' => false, 'comment' => 'Additional webhook configuration (JSON object)']],
		// Indexes (primary key already set above).
		['unique', ['uuid'], 'openregister_webhooks_uuid'],
		['index', ['organisation'], 'openregister_webhooks_org'],
		['index', ['enabled'], 'openregister_webhooks_enabled'],
	];

	/**
	 * The webhook_logs table, step by step in the order they are applied: columns, the primary key and the indexes.
	 */
	private const WEBHOOK_LOGS_TABLE = [
		// Primary key.
		['column', 'id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		['primary', ['id']],
		// Reference to webhook (using 'webhook' instead of 'webhook_id' to prevent Doctrine auto-foreign-key).
		['column', 'webhook', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'comment' => 'References openregister_webhooks.id']],
		['index', ['webhook'], 'webhook_logs_webhook_idx'],
		// Event information.
		['column', 'event_class', Types::STRING, ['notnull' => true, 'length' => 255]],
		// Payload data (JSON).
		['column', 'payload', Types::TEXT, ['notnull' => false]],
		// Target URL and method.
		['column', 'url', Types::STRING, ['notnull' => true, 'length' => 1024]],
		['column', 'method', Types::STRING, ['notnull' => true, 'length' => 10, 'default' => 'POST']],
		// Delivery status.
		['column', 'success', Types::BOOLEAN, ['notnull' => true, 'default' => false]],
		['column', 'status_code', Types::INTEGER, ['notnull' => false]],
		// Request and response bodies (stored only on failure for debugging).
		['column', 'request_body', Types::TEXT, ['notnull' => false]],
		['column', 'response_body', Types::TEXT, ['notnull' => false]],
		// Error information.
		['column', 'error_message', Types::TEXT, ['notnull' => false]],
		// Retry information.
		['column', 'attempt', Types::INTEGER, ['notnull' => true, 'default' => 1]],
		['column', 'next_retry_at', Types::DATETIME, ['notnull' => false]],
		['index', ['next_retry_at'], 'webhook_logs_next_retry_at_idx'],
		// Timestamp.
		['column', 'created', Types::DATETIME, ['notnull' => true]],
		['index', ['created'], 'webhook_logs_created_idx'],
	];

	/**
	 * Change schema for webhooks table creation
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure The `\Closure` returns a `ISchemaWrapper`
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		$createWebhooks = fn () => $this->createWebhooksTable(schema: $schema, output: $output);
		if ($this->ensureTable(target: ['schema' => $schema, 'name' => 'openregister_webhooks'], create: $createWebhooks) === true) {
			$output->info('ℹ️  Webhooks table already exists');
		}

		// Create webhook_logs table if it doesn't exist.
		$createLogs = fn () => $this->createWebhookLogsTable(schema: $schema, output: $output);
		if ($this->ensureTable(target: ['schema' => $schema, 'name' => 'openregister_webhook_logs'], create: $createLogs) === true) {
			$output->info('ℹ️  Webhook_logs table already exists');
		}

		// NOTE: No foreign key constraint added due to Nextcloud/Doctrine prefix handling issues.
		// Referential integrity is maintained by the application code instead.
		// When deleting a webhook, the application will also delete associated logs.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the table with the creator when it is absent, and say whether it exists afterwards.
	 *
	 * On a real schema the table exists once created, so the caller writes its line then, as it always did.
	 *
	 * @param array<string, mixed> $target The schema being changed (`schema`) and the table (`name`).
	 * @param Closure              $create Creates the table.
	 *
	 * @psalm-param array{schema: ISchemaWrapper, name: string} $target
	 *
	 * @return bool Whether the table exists.
	 */
	private function ensureTable(array $target, Closure $create): bool {
		[$schema, $tableName] = [$target['schema'], $target['name']];
		if ($schema->hasTable($tableName) === false) {
			$create();
		}

		return $schema->hasTable($tableName);
	}//end ensureTable()

	/**
	 * Create the webhooks table with its columns and indexes.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 * @param IOutput        $output Migration output.
	 *
	 * @return void
	 */
	private function createWebhooksTable(ISchemaWrapper $schema, IOutput $output): void {
		$this->buildTable(schema: $schema, table: ['openregister_webhooks', self::WEBHOOKS_TABLE]);
		$output->info('✅ Created webhooks table');
	}//end createWebhooksTable()

	/**
	 * Create the webhook logs table with its columns and indexes.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 * @param IOutput        $output Migration output.
	 *
	 * @return void
	 */
	private function createWebhookLogsTable(ISchemaWrapper $schema, IOutput $output): void {
		$output->info('📝 Creating webhook_logs table...');
		$this->buildTable(schema: $schema, table: ['openregister_webhook_logs', self::WEBHOOK_LOGS_TABLE]);
		$output->info('✅ Created webhook_logs table');
	}//end createWebhookLogsTable()

	/**
	 * Create a table and apply its steps in order: `column`, `primary`, `unique` and `index`.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 * @param array          $table  The table's name and its steps.
	 *
	 * @psalm-param array{string, list<list<mixed>>} $table
	 *
	 * @return void
	 */
	private function buildTable(ISchemaWrapper $schema, array $table): void {
		[$name, $steps] = $table;
		$created        = $schema->createTable($name);
		foreach ($steps as $step) {
			match ($step[0]) {
				'column' => $created->addColumn($step[1], $step[2], $step[3]),
				'primary' => $created->setPrimaryKey($step[1]),
				'unique' => $created->addUniqueIndex($step[1], $step[2]),
				'index' => $created->addIndex($step[1], $step[2]),
				default => throw new InvalidArgumentException('Unknown table step: '.(string) $step[0]),
			};
		}
	}//end buildTable()
}//end class
