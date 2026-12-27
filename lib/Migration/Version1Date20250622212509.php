<?php

/**
 * Version1Date20250622212509 Migration
 *
 * This file contains the migration class for adding groups columns and creating new tables.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Version1Date20250622212509 Migration
 *
 * Adds groups columns to existing tables and creates new tables for organisations and data access profiles.
 *
 * @category  Migration
 * @package   OCA\OpenRegister\Migration
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */
class Version1Date20250622212509 extends SimpleMigrationStep {
	/**
	 * The columns added to the objects table where missing: name => [type, options].
	 */
	private const OBJECT_COLUMNS = [
		'groups'      => [Types::JSON, ['notnull' => false]],
		'name'        => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'description' => [Types::TEXT, ['notnull' => false]],
	];

	/**
	 * The columns added to the schemas table where missing: name => [type, options].
	 */
	private const SCHEMA_COLUMNS = [
		'groups'        => [Types::JSON, ['notnull' => false]],
		'immutable'     => [Types::BOOLEAN, ['notnull' => true, 'default' => false]],
		'configuration' => [Types::JSON, ['notnull' => false]],
	];

	/**
	 * The columns added to the registers table where missing: name => [type, options].
	 */
	private const REGISTER_COLUMNS = [
		'groups' => [Types::JSON, ['notnull' => false]],
	];

	/**
	 * Change schema for migration
	 *
	 * @param IOutput $output Output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null Modified schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		$this->addMissing(schema: $schema, table: 'openregister_objects', columns: self::OBJECT_COLUMNS);
		$this->dropPresent(schema: $schema, table: 'openregister_objects', column: 'text_representation');
		$this->addMissing(schema: $schema, table: 'openregister_schemas', columns: self::SCHEMA_COLUMNS);
		$this->addMissing(schema: $schema, table: 'openregister_registers', columns: self::REGISTER_COLUMNS);
		$this->createOrganisations(schema: $schema);
		$this->createDataAccessProfiles(schema: $schema);

		return $schema;
	}//end changeSchema()

	/**
	 * Add each column the table does not have yet, in the order given.
	 *
	 * @param ISchemaWrapper                                           $schema  The schema.
	 * @param string                                                   $table   The table name.
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns The columns: name => [type, options].
	 *
	 * @return void
	 */
	private function addMissing(ISchemaWrapper $schema, string $table, array $columns): void {
		$target = $schema->getTable($table);
		foreach ($columns as $name => [$type, $options]) {
			if ($target->hasColumn($name) === false) {
				$target->addColumn($name, $type, $options);
			}
		}
	}//end addMissing()

	/**
	 * Drop a column when the table still has it.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param string         $table  The table name.
	 * @param string         $column The column.
	 *
	 * @return void
	 */
	private function dropPresent(ISchemaWrapper $schema, string $table, string $column): void {
		$target = $schema->getTable($table);
		if ($target->hasColumn($column) === true) {
			$target->dropColumn($column);
		}
	}//end dropPresent()

	/**
	 * Create the organisations table unless it exists.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function createOrganisations(ISchemaWrapper $schema): void {
		if ($schema->hasTable('openregister_organisations') === true) {
			return;
		}

		$table = $schema->createTable('openregister_organisations');
		$table->addColumn(
			'id',
			Types::INTEGER,
			[
				'autoincrement' => true,
				'notnull' => true,
			]
		);
		$table->addColumn(
			'uuid',
			Types::STRING,
			[
				'notnull' => true,
				'length' => 255,
			]
		);
		$table->addColumn(
			'name',
			Types::STRING,
			[
				'notnull' => true,
				'length' => 255,
			]
		);
		$table->addColumn(
			'description',
			Types::TEXT,
			[
				'notnull' => false,
			]
		);
		$table->addColumn(
			'created',
			Types::DATETIME,
			[
				'notnull' => false,
			]
		);
		$table->addColumn(
			'updated',
			Types::DATETIME,
			[
				'notnull' => false,
			]
		);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(
			['uuid'],
			'openregister_organisations_uuid_index'
		);
	}//end createOrganisations()

	/**
	 * Create the data access profiles table unless it exists.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function createDataAccessProfiles(ISchemaWrapper $schema): void {
		if ($schema->hasTable('openregister_data_access_profiles') === true) {
			return;
		}

		$table = $schema->createTable('openregister_data_access_profiles');
		$table->addColumn(
			'id',
			Types::INTEGER,
			[
				'autoincrement' => true,
				'notnull' => true,
			]
		);
		$table->addColumn(
			'uuid',
			Types::STRING,
			[
				'notnull' => true,
				'length' => 255,
			]
		);
		$table->addColumn(
			'name',
			Types::STRING,
			[
				'notnull' => true,
				'length' => 255,
			]
		);
		$table->addColumn(
			'description',
			Types::TEXT,
			[
				'notnull' => false,
			]
		);
		$table->addColumn(
			'permissions',
			Types::JSON,
			[
				'notnull' => false,
			]
		);
		$table->addColumn(
			'created',
			Types::DATETIME,
			[
				'notnull' => false,
			]
		);
		$table->addColumn(
			'updated',
			Types::DATETIME,
			[
				'notnull' => false,
			]
		);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(
			['uuid'],
			'openregister_dap_uuid_index'
		);
	}//end createDataAccessProfiles()

	/**
	 * Post schema change hook
	 *
	 * @param IOutput $output Output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
	}//end postSchemaChange()
}//end class
