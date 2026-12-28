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
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */
class Version1Date20250622212509 extends SimpleMigrationStep {

	/**
	 * The JSON file beside this migration that holds the columns it adds when they are missing, per table.
	 */
	private const DATA_FILE = __DIR__ . '/groups-columns.json';

	/**
	 * The file that describes the organisations and data access profiles tables.
	 *
	 * @var string
	 */
	private const TABLES_FILE = __DIR__ . '/organisation-access-tables.json';

	/**
	 * Change schema for migration
	 *
	 * @param IOutput $output Output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null Modified schema
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// 1. Add the missing columns to the existing tables, and drop text_representation.
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['missing_columns'] as $tableName => $columns) {
			self::addMissingColumns(table: $schema->getTable($tableName), columns: $columns);
		}

		$objects = $schema->getTable('openregister_objects');
		if ($objects->hasColumn('text_representation') === true) {
			$objects->dropColumn('text_representation');
		}

		// 2 and 3. Create the organisations and data access profiles tables when missing.
		self::createMissingTables(schema: $schema);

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
	 * Create the openregister_organisations and openregister_data_access_profiles tables when they are missing.
	 *
	 * Both are described in organisation-access-tables.json.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private static function createMissingTables(ISchemaWrapper $schema): void {
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === true) {
				continue;
			}

			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
		}
	}//end createMissingTables()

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
