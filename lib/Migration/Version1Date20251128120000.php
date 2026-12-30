<?php

/**
 * OpenRegister Migration Version1Date20251128120000
 *
 * Migration to create endpoints and endpoint_logs tables.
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
 * Create endpoints and endpoint_logs tables
 *
 * @category  Migration
 * @package   OCA\OpenRegister\Migration
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */
class Version1Date20251128120000 extends SimpleMigrationStep {
	/**
	 * The endpoints table, step by step in the order they are applied: columns, the primary key and the indexes.
	 */
	private const ENDPOINTS_TABLE = [
		// Primary key.
		['column', 'id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		['primary', ['id']],
		// UUID for external reference.
		['column', 'uuid', Types::STRING, ['notnull' => true, 'length' => 255]],
		['unique', ['uuid'], 'endpoints_uuid_index'],
		// Basic information.
		['column', 'name', Types::STRING, ['notnull' => true, 'length' => 255]],
		['column', 'description', Types::TEXT, ['notnull' => false]],
		['column', 'reference', Types::STRING, ['notnull' => false, 'length' => 255]],
		['column', 'version', Types::STRING, ['notnull' => false, 'length' => 20, 'default' => '0.0.0']],
		// Endpoint configuration.
		['column', 'endpoint', Types::STRING, ['notnull' => true, 'length' => 1024]],
		['column', 'endpoint_array', Types::JSON, ['notnull' => false]],
		['column', 'endpoint_regex', Types::STRING, ['notnull' => false, 'length' => 1024]],
		['column', 'method', Types::STRING, ['notnull' => false, 'length' => 10, 'default' => 'GET']],
		// Target configuration.
		['column', 'target_type', Types::STRING, ['notnull' => false, 'length' => 50]],
		['index', ['target_type'], 'endpoints_target_type_index'],
		['column', 'target_id', Types::STRING, ['notnull' => false, 'length' => 255]],
		['index', ['target_id'], 'endpoints_target_id_index'],
		// Transformation and rules.
		['column', 'conditions', Types::JSON, ['notnull' => false]],
		['column', 'input_mapping', Types::STRING, ['notnull' => false, 'length' => 255]],
		['column', 'output_mapping', Types::STRING, ['notnull' => false, 'length' => 255]],
		['column', 'rules', Types::JSON, ['notnull' => false]],
		['column', 'configurations', Types::JSON, ['notnull' => false]],
		// URL-friendly slug.
		['column', 'slug', Types::STRING, ['notnull' => false, 'length' => 255]],
		['index', ['slug'], 'endpoints_slug_index'],
		// Access control.
		['column', 'groups', Types::JSON, ['notnull' => false]],
		// Multi-tenancy.
		['column', 'organisation', Types::STRING, ['notnull' => false, 'length' => 255]],
		['index', ['organisation'], 'endpoints_organisation_index'],
		// Timestamps.
		['column', 'created', Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
		['column', 'updated', Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
	];

	/**
	 * The endpoint_logs table, step by step in the order they are applied: columns, the primary key and the indexes.
	 */
	private const ENDPOINT_LOGS_TABLE = [
		// Primary key.
		['column', 'id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		['primary', ['id']],
		// UUID for external reference.
		['column', 'uuid', Types::STRING, ['notnull' => true, 'length' => 255]],
		['unique', ['uuid'], 'endpoint_logs_uuid_index'],
		// Status information.
		['column', 'status_code', Types::INTEGER, ['notnull' => false]],
		['column', 'status_message', Types::TEXT, ['notnull' => false]],
		// Request and response data.
		['column', 'request', Types::JSON, ['notnull' => false]],
		['column', 'response', Types::JSON, ['notnull' => false]],
		// Reference to endpoint.
		['column', 'endpoint_id', Types::INTEGER, ['notnull' => false]],
		['index', ['endpoint_id'], 'endpoint_logs_endpoint_id_index'],
		// User and session information.
		['column', 'user_id', Types::STRING, ['notnull' => false, 'length' => 64]],
		['column', 'session_id', Types::STRING, ['notnull' => false, 'length' => 255]],
		// Expiry and timestamps.
		['column', 'expires', Types::DATETIME, ['notnull' => false]],
		['index', ['expires'], 'endpoint_logs_expires_index'],
		['column', 'created', Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
		['index', ['created'], 'endpoint_logs_created_index'],
		// Size for storage management.
		['column', 'size', Types::INTEGER, ['notnull' => true, 'default' => 4096]],
	];

	/**
	 * Change database schema
	 *
	 * @param IOutput $output Output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Options
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Create endpoints table.
		$createEndpoints = fn () => $this->createEndpointsTable(schema: $schema, output: $output);
		if ($this->ensureTable(target: ['schema' => $schema, 'name' => 'openregister_endpoints'], create: $createEndpoints) === true) {
			$output->info('ℹ️  Endpoints table already exists');
		}

		// Create endpoint_logs table.
		$createLogs = fn () => $this->createEndpointLogsTable(schema: $schema, output: $output);
		if ($this->ensureTable(target: ['schema' => $schema, 'name' => 'openregister_endpoint_logs'], create: $createLogs) === true) {
			$output->info('ℹ️  Endpoint_logs table already exists');
		}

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
	 * Create the endpoints table with its columns and indexes.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 * @param IOutput        $output Migration output.
	 *
	 * @return void
	 */
	private function createEndpointsTable(ISchemaWrapper $schema, IOutput $output): void {
		$output->info('🔗 Creating endpoints table...');
		$this->buildTable(schema: $schema, table: ['openregister_endpoints', self::ENDPOINTS_TABLE]);
		$output->info('✅ Created endpoints table');
	}//end createEndpointsTable()

	/**
	 * Create the endpoint logs table with its columns and indexes.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 * @param IOutput        $output Migration output.
	 *
	 * @return void
	 */
	private function createEndpointLogsTable(ISchemaWrapper $schema, IOutput $output): void {
		$output->info('📝 Creating endpoint_logs table...');
		$this->buildTable(schema: $schema, table: ['openregister_endpoint_logs', self::ENDPOINT_LOGS_TABLE]);
		$output->info('✅ Created endpoint_logs table');
	}//end createEndpointLogsTable()

	/**
	 * Post-schema change hook
	 *
	 * @param IOutput $output Output handler
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info('✅ Endpoint management system migration complete');
		$output->info('   Endpoints can now be created to expose views, agents, webhooks, registers, and schemas');
	}//end postSchemaChange()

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
