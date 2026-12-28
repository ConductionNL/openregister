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
		if ($table->hasColumn('hard_validation') === false) {
			$options = ['notnull' => true];
			$table->addColumn(name: 'hard_validation', typeName: Types::BOOLEAN, options: $options)
				->setDefault(default: false);
		}

		if ($table->hasColumn('archive') === false) {
			$options = ['notnull' => false];
			// No default: MySQL refuses a literal default on a JSON column (#2727, #4311); the entity defaults it in PHP.
			$table->addColumn(name: 'archive', typeName: Types::JSON, options: $options);
		}

		if ($table->hasColumn('source') === false) {
			$options = ['notnull' => false];
			$table->addColumn(name: 'source', typeName: Types::STRING, options: $options)
				->setDefault(default: '');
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

		$table = $schema->createTable('openregister_object_audit_logs');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('schema_id', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('object_id', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('session_id', Types::STRING, ['notnull' => false, 'length' => 255]);
		$table->addColumn('changes', Types::JSON, ['notnull' => false]);
		$table->addColumn('expires', Types::DATETIME, ['notnull' => false]);
		$table->addColumn('created', Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']);

		$table->setPrimaryKey(['id']);
		$table->addIndex(['uuid'], 'object_audit_log_uuid');
		$table->addIndex(['schema_id'], 'object_audit_log_schema_id');
		$table->addIndex(['object_id'], 'object_audit_log_object_id');
		$table->addIndex(['user_id'], 'object_audit_log_user_id');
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
