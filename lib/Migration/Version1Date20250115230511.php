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
	 * The objects columns, in order: lock tokens (JSON), owner user ID, access permissions and folder path.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const OBJECT_COLUMNS = [
		'locked'        => [Types::JSON, ['notnull' => false, 'default' => null]],
		'owner'         => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => '']],
		'authorization' => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'folder'        => [Types::STRING, self::FOLDER_OPTIONS],
	];

	/**
	 * The registers columns: the folder path.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const REGISTER_COLUMNS = [
		'folder' => [Types::STRING, self::FOLDER_OPTIONS],
	];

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

		$this->addMissingColumns(table: $schema->getTable('openregister_objects'), columns: self::OBJECT_COLUMNS);
		$this->addMissingColumns(table: $schema->getTable('openregister_registers'), columns: self::REGISTER_COLUMNS);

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
