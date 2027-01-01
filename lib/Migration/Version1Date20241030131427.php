<?php

/**
 * OpenRegister Migration
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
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
 * Migration step for adding hard_validation and archive columns to schemas table
 *
 * FIXME Auto-generated migration step: Please modify to your needs!
 */
class Version1Date20241030131427 extends SimpleMigrationStep {
	/**
	 * The columns added to the schemas table where missing: name => [type, options, default].
	 * `archive` has no default: MySQL refuses a literal default on a JSON column (#2727, #4311); the entity defaults it in PHP.
	 */
	private const SCHEMA_COLUMNS = [
		'hard_validation' => [Types::BOOLEAN, ['notnull' => true], false],
		'archive'         => [Types::JSON, ['notnull' => false]],
		'source'          => [Types::STRING, ['notnull' => false], ''],
	];

	/**
	 * The openregister_object_audit_logs columns: name => [type, options].
	 */
	private const AUDIT_LOG_COLUMNS = [
		'id'         => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
		'uuid'       => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'schema_id'  => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'object_id'  => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'user_id'    => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'session_id' => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'changes'    => [Types::JSON, ['notnull' => false]],
		'expires'    => [Types::DATETIME, ['notnull' => false]],
		'created'    => [Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
	];

	/**
	 * The openregister_object_audit_logs indexes: name => [columns, unique].
	 */
	private const AUDIT_LOG_INDEXES = [
		'object_audit_log_uuid' => [['uuid'], false],
		'object_audit_log_schema_id' => [['schema_id'], false],
		'object_audit_log_object_id' => [['object_id'], false],
		'object_audit_log_user_id' => [['user_id'], false],
	];

	/**
	 * Execute actions before schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
	}//end preSchemaChange()

	/**
	 * Apply schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		$this->extendSchemas(schema: $schema);
		$this->relaxRegisterColumns(schema: $schema);
		$this->createAuditLogs(schema: $schema);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the hard validation, archive and source columns to the schemas table, where missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function extendSchemas(ISchemaWrapper $schema): void {
		$table = $schema->getTable('openregister_schemas');
		foreach (self::SCHEMA_COLUMNS as $name => $column) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$added = $table->addColumn(name: $name, typeName: $column[0], options: $column[1]);
			if (array_key_exists(2, $column) === true) {
				$added->setDefault(default: $column[2]);
			}
		}
	}//end extendSchemas()

	/**
	 * Make the registers table's source and table prefix nullable with an empty default, where present.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function relaxRegisterColumns(ISchemaWrapper $schema): void {
		$table = $schema->getTable('openregister_registers');
		foreach (['source', 'table_prefix'] as $name) {
			if ($table->hasColumn($name) === true) {
				$column = $table->getColumn($name);
				$column->setNotnull(false);
				$column->setDefault('');
			}
		}
	}//end relaxRegisterColumns()

	/**
	 * Create the object audit log table unless it exists.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function createAuditLogs(ISchemaWrapper $schema): void {
		if ($schema->hasTable('openregister_object_audit_logs') === true) {
			return;
		}

		$blueprint = new TableBlueprint(columns: self::AUDIT_LOG_COLUMNS, indexes: self::AUDIT_LOG_INDEXES);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_object_audit_logs');
	}//end createAuditLogs()

	/**
	 * Execute actions after schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
	}//end postSchemaChange()
}//end class
