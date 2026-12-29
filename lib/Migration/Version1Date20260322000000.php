<?php

/**
 * Database migration for SaaS multi-tenant support.
 *
 * Adds tenant lifecycle fields (status, environment, timestamps) to the
 * openregister_organisations table and creates the openregister_tenant_usage
 * table for quota tracking.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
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
 * Adds tenant lifecycle and OTAP fields to organisations, creates tenant usage table.
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260322000000 extends SimpleMigrationStep {
	/**
	 * The organisations table that gains the lifecycle and environment columns.
	 *
	 * @var string
	 */
	private const ORGANISATIONS_TABLE = 'openregister_organisations';

	/**
	 * The file that describes the tenant usage table: one row per organisation and period with its usage
	 * counters, and the organisation, period and unique organisation-period indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/tenant-usage-table.json';

	/**
	 * The JSON file beside this migration that holds the organisation lifecycle columns it adds (name => [type, options]).
	 */
	private const DATA_FILE = __DIR__ . '/organisation-lifecycle-columns.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null The updated schema or null if no changes
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		$changed = $this->addOrganisationColumns(schema: $schema, output: $output);
		$changed = $this->createTenantUsageTable(schema: $schema, output: $output) || $changed;

		if ($changed === true) {
			return $schema;
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add lifecycle and environment columns to organisations table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool Whether any changes were made
	 */
	private function addOrganisationColumns(ISchemaWrapper $schema, IOutput $output): bool {
		$tableName = self::ORGANISATIONS_TABLE;

		if ($schema->hasTable($tableName) === false) {
			$output->info("Table {$tableName} does not exist, skipping");
			return false;
		}

		return $this->addMissingOrganisationColumns(table: $schema->getTable($tableName), output: $output);
	}//end addOrganisationColumns()

	/**
	 * Add each organisation column the table does not have yet.
	 *
	 * The native type stays `object`: ISchemaWrapper returns Doctrine's Table before
	 * Nextcloud 35 and ITable from 35 on, and a hint for either is a TypeError on the other.
	 *
	 * @param ITable|Table $table  The organisations table.
	 * @param IOutput      $output Migration output
	 *
	 * @return bool Whether any column was added
	 */
	private function addMissingOrganisationColumns(object $table, IOutput $output): bool {
		$changed = false;

		foreach ((new MigrationData())->read(file: self::DATA_FILE)['organisation_columns'] as $column => [$type, $columnOptions]) {
			if ($table->hasColumn($column) === true) {
				continue;
			}

			$table->addColumn($column, $type, $columnOptions);
			$output->info("Added '{$column}' column to ".self::ORGANISATIONS_TABLE);
			$changed = true;
		}

		return $changed;
	}//end addMissingOrganisationColumns()

	/**
	 * Create the tenant usage tracking table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool Whether any changes were made
	 */
	private function createTenantUsageTable(ISchemaWrapper $schema, IOutput $output): bool {
		$tableName = 'openregister_tenant_usage';

		if ($schema->hasTable($tableName) === true) {
			$output->info("Table {$tableName} already exists, skipping");
			return false;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);

		$output->info("Created table {$tableName}");

		return true;
	}//end createTenantUsageTable()
}//end class
