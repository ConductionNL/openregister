<?php

/**
 * OpenRegister Multi-Tenancy Migration
 *
 * This migration completes the multi-tenancy implementation by:
 * 1. Adding users and owner fields to Organisation table
 * 2. Setting all existing registers, schemas, and objects to have an organisation and owner
 * 3. Making organisation and owner fields mandatory (non-nullable)
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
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
 * Migration to complete multi-tenancy implementation
 */
class Version1Date20250801000000 extends SimpleMigrationStep {

	/**
	 * The columns the organisations table gets, in order: name => [type, options].
	 *
	 * No default on users: MySQL refuses a literal default on a JSON column (#2727, #4311); the entity defaults it in PHP.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const ORGANISATION_COLUMNS = [
		'users' => [Types::JSON, ['notnull' => false, 'default' => null]],
		'owner' => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'slug'  => [Types::STRING, ['notnull' => false, 'length' => 255]],
	];

	/**
	 * The unique constraints, in order: column => index name.
	 *
	 * @var array<string, string>
	 */
	private const UNIQUE_INDEXES = [
		'uuid' => 'organisations_uuid_unique',
		'slug' => 'organisations_slug_unique',
	];

	/**
	 * Pre-schema change operations
	 *
	 * @param IOutput $output Output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// No pre-schema changes required.
	}//end preSchemaChange()

	/**
	 * Apply schema changes for multi-tenancy
	 *
	 * @param IOutput $output Output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// Get schema wrapper instance from closure.
		$schema = $schemaClosure();

		// Add new fields and unique constraints to the organisations table.
		if ($schema->hasTable('openregister_organisations') === false) {
			return $schema;
		}

		$table = $schema->getTable('openregister_organisations');
		$this->addMissingColumns(table: $table, output: $output);
		$this->addMissingUniqueIndexes(table: $table, output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the users, owner and slug columns the organisations table lacks.
	 *
	 * @param ITable|Table $table  The organisations table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param IOutput      $output Output interface.
	 *
	 * @return void
	 */
	private function addMissingColumns($table, IOutput $output): void {
		foreach (self::ORGANISATION_COLUMNS as $name => [$type, $spec]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $spec);
			$output->info(message: "Added {$name} column to organisations table");
		}
	}//end addMissingColumns()

	/**
	 * Add the unique constraints on uuid and slug where the column exists and the index does not.
	 *
	 * @param ITable|Table $table  The organisations table (see addMissingColumns() for the missing type hint).
	 * @param IOutput      $output Output interface.
	 *
	 * @return void
	 */
	private function addMissingUniqueIndexes($table, IOutput $output): void {
		foreach (self::UNIQUE_INDEXES as $column => $index) {
			if ($table->hasColumn($column) === false || $table->hasIndex($index) === true) {
				continue;
			}

			$table->addUniqueIndex([$column], $index);
			$output->info(message: "Added unique constraint on {$column} column");
		}
	}//end addMissingUniqueIndexes()

	/**
	 * Post-schema change operations
	 *
	 * @param IOutput $output Output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// No post-schema changes required.
	}//end postSchemaChange()
}//end class
