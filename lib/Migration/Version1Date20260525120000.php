<?php

/**
 * Tier-2 flow (workflowengine) integration migration.
 *
 * Ensures the `openregister_flow_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null)
 *  - register_id (bigint unsigned, not null)
 *  - schema_id (bigint unsigned, nullable)
 *  - operation_id (bigint unsigned, not null) — flow_operations row id
 *  - operation_class (string 255, nullable) — concrete IOperation FQCN
 *  - operation_name (string 255, nullable) — cached operation display name
 *  - entity_type (string 255, nullable) — `OCA\WorkflowEngine\Entity\*`
 *  - enabled (boolean, default true)
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Idempotent: creates the table if missing, otherwise adds any missing
 * Tier-2 columns. Companion to the Tier-2 talk/polls/email/forms/deck
 * link tables; the wrapping `FlowLinkService` replaces the
 * `[or:{uuid}]` name-marker convention used by Tier-1 `FlowProvider`
 * with a proper persistence layer so links survive operation renames.
 *
 * Admin-gated: NC Flow operations are configured by admins only via
 * Workflow Settings. The link table just records "this admin pinned
 * operation X to OR object Y"; only admins can write rows (controller
 * enforces), but everyone can read so non-admins see automations.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Tier-2 flow-links table — create-or-extend.
 */
class Version1Date20260525120000 extends SimpleMigrationStep {
	/**
	 * The columns of a newly created table: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const CREATE_COLUMNS = [
		'id'              => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'object_uuid'     => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register_id'     => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'       => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'operation_id'    => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'operation_class' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'operation_name'  => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'entity_type'     => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'enabled'         => [Types::BOOLEAN, ['notnull' => true, 'default' => true]],
		'linked_by'       => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'linked_at'       => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The columns an older openregister_flow_links table may lack, in the order they are added:
	 * type, options and, for a column that gets one, the name of its index.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>, 2?: string}>
	 */
	private const ADDED_COLUMNS = [
		'schema_id' => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null], 'idx_flow_schema'],
		'operation_class' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'operation_name' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'entity_type' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'enabled' => [Types::BOOLEAN, ['notnull' => true, 'default' => true]],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_flow_links') === false) {
			$this->createFlowLinksTable(schema: $schema, output: $output);
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable('openregister_flow_links') === true) {
			$this->extendFlowLinksTable(schema: $schema, output: $output);
		}

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the openregister_flow_links table at the Tier-2 shape.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createFlowLinksTable(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->createTable('openregister_flow_links');

		foreach (self::CREATE_COLUMNS as $column => [$type, $options]) {
			$table->addColumn($column, $type, $options);
		}


		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['object_uuid', 'operation_id'], 'idx_flow_object_op');
		$table->addIndex(['object_uuid'], 'idx_flow_object');
		$table->addIndex(['operation_id'], 'idx_flow_op');
		$table->addIndex(['schema_id'], 'idx_flow_schema');

		$output->info('Created openregister_flow_links table (Tier-2 schema)');
	}//end createFlowLinksTable()

	/**
	 * Add any missing Tier-2 columns to an existing flow_links table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when a column was added.
	 */
	private function extendFlowLinksTable(ISchemaWrapper $schema, IOutput $output): bool {
		$table   = $schema->getTable('openregister_flow_links');
		$missing = self::missingColumns(table: $table);

		foreach ($missing as $column => $spec) {
			$table->addColumn($column, $spec[0], $spec[1]);
			if (isset($spec[2]) === true) {
				$table->addIndex([$column], $spec[2]);
			}

			$output->info('Added ' . $column . ' column to openregister_flow_links');
		}

		return ($missing !== []);
	}//end extendFlowLinksTable()

	/**
	 * The Tier-2 columns the table does not have yet, with their specs.
	 *
	 * @param object $table The flow links table (an ITable or a Doctrine Table).
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private static function missingColumns(object $table): array {
		return array_filter(
			self::ADDED_COLUMNS,
			fn (string $column): bool => $table->hasColumn($column) === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end missingColumns()
}//end class
