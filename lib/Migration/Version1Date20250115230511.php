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
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to add locked, owner, authorization and folder columns to openregister_objects table
 * and folder column to openregister_registers table.
 * These columns are used to track object locking, ownership, access permissions and folder location
 */
class Version1Date20250115230511 extends SimpleMigrationStep {

	/**
	 * The options of a Nextcloud folder path column.
	 *
	 * @var array<string, mixed>
	 */
	private const FOLDER_OPTIONS = ['notnull' => false, 'length' => 4000, 'default' => ''];

	/**
	 * The JSON file beside this migration that holds the object and register columns it adds.
	 */
	private const DATA_FILE = __DIR__ . '/object-register-columns.json';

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

		$data = (new MigrationData())->read(file: self::DATA_FILE);
		$this->addMissingColumns(table: $schema->getTable('openregister_objects'), columns: $data['object_columns']);
		$this->addMissingColumns(table: $schema->getTable('openregister_registers'), columns: $data['register_columns']);

		return $schema;
	}//end changeSchema()

	/**
	 * Add each of these columns the table lacks, in order.
	 *
	 * @param mixed                                                    $table   The table being changed.
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns Name => [type, options].
	 *
	 * @return void
	 */
	private function addMissingColumns(mixed $table, array $columns): void {
		foreach ($columns as $name => $column) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, $column[0], $column[1]);
			}
		}
	}//end addMissingColumns()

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
