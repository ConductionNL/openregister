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
 * Migration step for adding uuid and version columns to sources and schemas tables
 */
class Version1Date20241019205009 extends SimpleMigrationStep {

	/**
	 * The tables changed, in order, with the columns each gets when missing (uuid before version).
	 *
	 * @var array<string, list<string>>
	 */
	private const TABLE_COLUMNS = [
		'openregister_sources'   => ['uuid', 'version'],
		'openregister_schemas'   => ['uuid'],
		'openregister_registers' => ['uuid', 'version'],
		'openregister_objects'   => ['version'],
	];

	/**
	 * The options of every added version column.
	 *
	 * @var array<string, mixed>
	 */
	private const VERSION_OPTIONS = ['notnull' => true, 'length' => 255, 'default' => '0.0.1'];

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

		foreach (self::TABLE_COLUMNS as $tableName => $columns) {
			$table = $schema->getTable($tableName);
			foreach ($columns as $column) {
				$this->addMissingColumn(target: ['table' => $table, 'name' => $tableName], column: $column);
			}
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add the column when the table lacks it: a uuid column with its index, or a version column.
	 *
	 * @param array<string, mixed> $target The table being changed (`table`) and its name, which names its uuid index (`name`).
	 * @param string               $column The column, uuid or version.
	 *
	 * @psalm-param array{table: mixed, name: string} $target
	 *
	 * @return void
	 */
	private function addMissingColumn(array $target, string $column): void {
		[$table, $tableName] = [$target['table'], $target['name']];
		if ($table->hasColumn($column) === true) {
			return;
		}

		if ($column === 'uuid') {
			$table->addColumn(name: 'uuid', typeName: Types::STRING, options: ['notnull' => true, 'length' => 255]);
			$table->addIndex(['uuid'], $tableName . '_uuid_index');
			return;
		}

		$table->addColumn(name: 'version', typeName: Types::STRING, options: self::VERSION_OPTIONS);
	}//end addMissingColumn()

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
