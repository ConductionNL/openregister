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
 * FIXME Auto-generated migration step: Please modify to your needs!
 */
class Version1Date20240924200009 extends SimpleMigrationStep {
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

		// The tables this migration creates when absent, in order.
		$creators = [
			'openregister_sources'   => fn () => $this->createSourcesTable(schema: $schema),
			'openregister_schemas'   => fn () => $this->createSchemasTable(schema: $schema),
			'openregister_registers' => fn () => $this->createRegistersTable(schema: $schema),
			'openregister_objects'   => fn () => $this->createObjectsTable(schema: $schema),
		];
		foreach ($creators as $tableName => $create) {
			if ($schema->hasTable($tableName) === false) {
				$create();
			}
		}

		return $schema;
	}//end changeSchema()

	/**
	 * The openregister_sources columns: name => [type, options].
	 */
	private const SOURCES_COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
		'uuid'         => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'title'        => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'description'  => [Types::TEXT, ['notnull' => false]],
		'version'      => [Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '0.0.1']],
		'database_url' => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'type'         => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'updated'      => [Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
		'created'      => [Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
	];

	/**
	 * The openregister_sources indexes: name => [columns, unique].
	 */
	private const SOURCES_INDEXES = [
		'register_sources_title_index' => [['title'], false],
		'register_sources_type_index' => [['type'], false],
		'register_sources_uuid_index' => [['uuid'], false],
	];

	/**
	 * Create the sources table with its columns, primary key and indexes.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return void
	 */
	private function createSourcesTable(ISchemaWrapper $schema): void {
		$blueprint = new TableBlueprint(columns: self::SOURCES_COLUMNS, indexes: self::SOURCES_INDEXES);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_sources');
	}//end createSourcesTable()

	/**
	 * The openregister_schemas columns: name => [type, options].
	 */
	private const SCHEMAS_COLUMNS = [
		'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
		'uuid'        => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'version'     => [Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '0.0.1']],
		'title'       => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'description' => [Types::TEXT, ['notnull' => false]],
		'summary'     => [Types::TEXT, ['notnull' => false]],
		'required'    => [Types::JSON, ['notnull' => false]],
		'properties'  => [Types::JSON, ['notnull' => false]],
		'updated'     => [Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
		'created'     => [Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
	];

	/**
	 * The openregister_schemas indexes: name => [columns, unique].
	 */
	private const SCHEMAS_INDEXES = [
		'register_schemas_title_index' => [['title'], false],
		'register_schemas_uuid_index' => [['uuid'], false],
	];

	/**
	 * Create the schemas table with its columns, primary key and indexes.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return void
	 */
	private function createSchemasTable(ISchemaWrapper $schema): void {
		$blueprint = new TableBlueprint(columns: self::SCHEMAS_COLUMNS, indexes: self::SCHEMAS_INDEXES);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_schemas');
	}//end createSchemasTable()

	/**
	 * The openregister_registers columns: name => [type, options].
	 */
	private const REGISTERS_COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
		'uuid'         => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'version'      => [Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '0.0.1']],
		'title'        => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'description'  => [Types::TEXT, ['notnull' => false]],
		'schemas'      => [Types::JSON, ['notnull' => false]],
		'source'       => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => 'internal']],
		'table_prefix' => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'updated'      => [Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
		'created'      => [Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']],
	];

	/**
	 * The openregister_registers indexes: name => [columns, unique].
	 */
	private const REGISTERS_INDEXES = [
		'registers_title_index' => [['title'], false],
		'registers_source_index' => [['source'], false],
		'registers_uuid_index' => [['uuid'], false],
	];

	/**
	 * Create the registers table with its columns, primary key and indexes.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return void
	 */
	private function createRegistersTable(ISchemaWrapper $schema): void {
		$blueprint = new TableBlueprint(columns: self::REGISTERS_COLUMNS, indexes: self::REGISTERS_INDEXES);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_registers');
	}//end createRegistersTable()

	/**
	 * Create the objects table with its columns, primary key and indexes.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return void
	 */
	private function createObjectsTable(ISchemaWrapper $schema): void {
		$table = $schema->createTable('openregister_objects');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$table->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('version', Types::STRING, ['notnull' => true, 'length' => 255, 'default' => '0.0.1']);
		$table->addColumn('register', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('schema', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('object', Types::JSON, ['notnull' => false]);
		$table->addColumn('updated', Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']);
		$table->addColumn('created', Types::DATETIME, ['notnull' => true, 'default' => 'CURRENT_TIMESTAMP']);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['uuid'], 'object_entity_uuid');
		$table->addIndex(['register'], 'object_entity_register');
		$table->addIndex(['schema'], 'object_entity_schema');
	}//end createObjectsTable()

	/**
	 * Performs actions after schema changes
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
