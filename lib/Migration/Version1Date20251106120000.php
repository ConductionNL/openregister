<?php

/**
 * Multi-Tenancy Organisation UUID Migration
 *
 * This migration ensures all entities have proper organisation UUID columns
 * for multi-tenancy support. It updates existing int columns to string UUID
 * and adds organisation columns where missing.
 *
 * Updated tables:
 * - openregister_configurations: organisation int → string UUID
 * - openregister_agents: organisation int → string UUID
 * - openregister_applications: organisation int → string UUID
 * - openregister_view: ADD organisation string UUID column
 * - openregister_sources: ADD organisation string UUID column
 * - openregister_registers: ADD organisation string UUID column
 * - openregister_schemas: organisation already string UUID (verify only)
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Types\Type;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to implement multi-tenancy organisation UUID support
 *
 * Changes organisation columns from int to string UUID and adds
 * organisation columns to tables that don't have them yet.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */

class Version1Date20251106120000 extends SimpleMigrationStep {
	/**
	 * The JSON file beside this migration that holds the tables whose organisation column it widens (table => length) and the summary lines it prints.
	 */
	private const DATA_FILE = __DIR__ . '/organisation-uuid-columns.json';

	/**
	 * The options of the organisation column a table gets.
	 */
	private const ORGANISATION_OPTIONS = ['notnull' => false, 'length' => 255, 'default' => null, 'comment' => 'Organisation UUID for multi-tenancy'];

	/**
	 * Tables that get an organisation column when they have none.
	 */
	private const ADDED_TABLES = ['view', 'sources', 'registers'];

	/**
	 * Update organisation columns for multi-tenancy
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		$output->info(message: '🏢 Updating organisation columns for multi-tenancy support...');

		$changes = [];
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['integer_tables'] as $name => $length) {
			$changes[] = $this->integerToUuid(output: $output, target: ['schema' => $schema, 'name' => $name, 'length' => $length]);
		}

		foreach (self::ADDED_TABLES as $name) {
			$changes[] = $this->addOrganisation(output: $output, target: ['schema' => $schema, 'name' => $name]);
		}

		$changes[] = $this->verifySchemas(schema: $schema, output: $output);
		$this->reportOutcome(output: $output, updated: in_array(true, $changes, true));

		return $schema;
	}//end changeSchema()

	/**
	 * The organisation column of a table, or null when the table or the column is missing.
	 *
	 * @param ISchemaWrapper $schema The schema
	 * @param string         $table  The full table name
	 *
	 * @return object|null The column (the server's own column type, which differs by Nextcloud version)
	 */
	private function organisationColumn(ISchemaWrapper $schema, string $table): ?object {
		if ($schema->hasTable($table) === false) {
			return null;
		}

		$tableObject = $schema->getTable($table);
		if ($tableObject->hasColumn('organisation') === false) {
			return null;
		}

		return $tableObject->getColumn('organisation');
	}//end organisationColumn()

	/**
	 * Make a column a nullable string UUID of the given length.
	 *
	 * @param object $column The organisation column
	 * @param int    $length The new length
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Type::getType is standard Doctrine DBAL pattern
	 */
	private function retypeToUuid(object $column, int $length): void {
		$column->setType(Type::getType(Types::STRING));
		$column->setLength($length);
		$column->setNotnull(false);
		$column->setDefault(null);
		$column->setComment('Organisation UUID for multi-tenancy');
	}//end retypeToUuid()

	/**
	 * Turn an integer organisation column into a string UUID.
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $target The schema (`schema`), the table name without its prefix (`name`) and the
	 *                                     new length (`length`).
	 *
	 * @psalm-param array{schema: ISchemaWrapper, name: string, length: int} $target
	 *
	 * @return bool Whether the column changed
	 */
	private function integerToUuid(IOutput $output, array $target): bool {
		$name   = $target['name'];
		$column = $this->organisationColumn(schema: $target['schema'], table: 'openregister_'.$name);
		if ($column === null || $column->getType()->getName() !== Types::INTEGER) {
			return false;
		}

		$output->info('  📝 Updating '.$name.'.organisation: int → string UUID');
		$this->retypeToUuid(column: $column, length: $target['length']);
		$output->info(message: '    ✅ '.$name.'.organisation updated');

		return true;
	}//end integerToUuid()

	/**
	 * Add an indexed organisation column to a table that has none.
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $target The schema (`schema`) and the table name without its prefix (`name`).
	 *
	 * @psalm-param array{schema: ISchemaWrapper, name: string} $target
	 *
	 * @return bool Whether the column was added
	 */
	private function addOrganisation(IOutput $output, array $target): bool {
		[$schema, $name] = [$target['schema'], $target['name']];
		if ($schema->hasTable('openregister_'.$name) === false) {
			return false;
		}

		$table = $schema->getTable('openregister_'.$name);
		if ($table->hasColumn('organisation') === true) {
			return false;
		}

		$output->info(message: '  📝 Adding '.$name.'.organisation column');
		$table->addColumn('organisation', Types::STRING, self::ORGANISATION_OPTIONS);
		$table->addIndex(['organisation'], $name.'_organisation_idx');
		$output->info(message: '    ✅ '.$name.'.organisation added');

		return true;
	}//end addOrganisation()

	/**
	 * Check that the schemas table's organisation column is a string, and fix it when not.
	 *
	 * @param ISchemaWrapper $schema The schema
	 * @param IOutput        $output Migration output
	 *
	 * @return bool Whether the column changed
	 */
	private function verifySchemas(ISchemaWrapper $schema, IOutput $output): bool {
		$column = $this->organisationColumn(schema: $schema, table: 'openregister_schemas');
		if ($column === null) {
			return false;
		}

		if ($column->getType()->getName() === Types::STRING) {
			$output->info(message: '  ✅ schemas.organisation already string UUID (no change needed)');
			return false;
		}

		$output->info(message: '  📝 Updating schemas.organisation to string UUID');
		$this->retypeToUuid(column: $column, length: 255);
		$output->info(message: '    ✅ schemas.organisation updated');

		return true;
	}//end verifySchemas()

	/**
	 * Print the closing summary.
	 *
	 * @param IOutput $output  Migration output
	 * @param bool    $updated Whether any column changed
	 *
	 * @return void
	 */
	private function reportOutcome(IOutput $output, bool $updated): void {
		$output->info(message: '');
		if ($updated === false) {
			$output->info(message: 'ℹ️  No changes needed - all organisation columns already configured correctly');
			return;
		}

		$output->info(message: '🎉 Multi-tenancy organisation columns updated successfully!');
		$output->info('📊 Summary:');
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['summary'] as $line) {
			$output->info($line);
		}

		$output->info(message: '');
		$output->info(message: '✅ All entities now support multi-tenancy with organisation UUIDs');
	}//end reportOutcome()
}//end class
