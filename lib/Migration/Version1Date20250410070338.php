<?php

/**
 * Migration to add and modify columns in various tables and drop unused tables.
 *
 * This migration adds columns to the openregister_objects, openregister_schemas,
 * openregister_registers, and openregister_audit_trails tables. It also drops the
 * openregister_object_audit_logs table as it is no longer used.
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

class Version1Date20250410070338 extends SimpleMigrationStep {
	/**
	 * The file that describes the configurations table: its columns in order and its type, owner, created and
	 * updated indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/configurations-table.json';

	/**
	 * Change the database schema
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @phpstan-return ISchemaWrapper|null
	 *
	 * @psalm-return ISchemaWrapper|null
	 *
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_configurations') === false) {
			$table = (new MigrationData())->read(file: self::TABLE_FILE);
			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
				schema: $schema,
				tableName: 'openregister_configurations'
			);
		}

		$this->addAuthorizationColumns(schema: $schema);

		return $schema;
	}//end changeSchema()

	/**
	 * Give schemas their authorization and icon columns and registers their authorization column, where missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function addAuthorizationColumns(ISchemaWrapper $schema): void {
		$schemas = $schema->getTable('openregister_schemas');
		if ($schemas->hasColumn('authorization') === false) {
			$schemas->addColumn('authorization', Types::JSON, ['notnull' => false]);
			$schemas->addColumn('icon', 'string', ['notnull' => false, 'length' => 255]);
		}

		$registers = $schema->getTable('openregister_registers');
		if ($registers->hasColumn('authorization') === false) {
			$registers->addColumn('authorization', Types::JSON, ['notnull' => false]);
		}
	}//end addAuthorizationColumns()
}//end class
