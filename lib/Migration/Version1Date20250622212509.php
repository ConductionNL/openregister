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
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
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
	 * The columns each existing table gets when it does not have them yet, in the order they are added.
	 *
	 * @var array<string, array<string, array{0: string, 1: array<string, mixed>}>>
	 */
	private const MISSING_COLUMNS = [
		'openregister_objects'   => [
			'groups'      => [Types::JSON, ['notnull' => false]],
			'name'        => [Types::STRING, ['notnull' => false, 'length' => 255]],
			'description' => [Types::TEXT, ['notnull' => false]],
		],
		'openregister_schemas'   => [
			'groups'        => [Types::JSON, ['notnull' => false]],
			'immutable'     => [Types::BOOLEAN, ['notnull' => true, 'default' => false]],
			'configuration' => [Types::JSON, ['notnull' => false]],
		],
		'openregister_registers' => [
			'groups' => [Types::JSON, ['notnull' => false]],
		],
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

		// 1. Add the missing columns to the existing tables, and drop text_representation.
		foreach (self::MISSING_COLUMNS as $tableName => $columns) {
			self::addMissingColumns(table: $schema->getTable($tableName), columns: $columns);
		}

		$objects = $schema->getTable('openregister_objects');
		if ($objects->hasColumn('text_representation') === true) {
			$objects->dropColumn('text_representation');
		}

		// 2 and 3. Create the organisations and data access profiles tables when missing.
		self::createOrganisations(schema: $schema);
		self::createDataAccessProfiles(schema: $schema);

		return $schema;
	}//end changeSchema()

	/**
	 * Add each of these columns the table does not have yet.
	 *
	 * @param ITable|Table                                              $table   The table: Doctrine's Table before Nextcloud 35,
	 *                                                                           ITable from 35 on, so it carries no type hint.
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns Column name => [type, options].
	 *
	 * @return void
	 */
	private static function addMissingColumns($table, array $columns): void {
		foreach ($columns as $name => [$type, $options]) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, $type, $options);
			}
		}
	}//end addMissingColumns()

	/**
	 * Create the openregister_organisations table when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private static function createOrganisations(ISchemaWrapper $schema): void {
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
	 * Create the openregister_data_access_profiles table when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private static function createDataAccessProfiles(ISchemaWrapper $schema): void {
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
