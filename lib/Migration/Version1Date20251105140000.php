<?php

/**
 * OpenRegister Migration - Add Configuration Management Columns
 *
 * This migration adds columns to support remote configuration management,
 * version tracking, GitHub integration, and notification features.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Add configuration management columns to configurations table
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20251105140000 extends SimpleMigrationStep {
	/**
	 * The JSON file beside this migration that holds the configuration columns it adds (name => [type, options]) and their indexes (name => column).
	 */
	private const DATA_FILE = __DIR__ . '/configuration-source-columns.json';

	/**
	 * Add configuration management columns to configurations table
	 *
	 * @param IOutput $output The migration output handler
	 * @param Closure $schemaClosure The closure to get the schema
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper The updated schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_configurations') === false) {
			return $schema;
		}

		$table = $schema->getTable('openregister_configurations');
		$this->addMissingColumns(table: $table, output: $output);
		$this->addMissingIndexes(table: $table, output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Add every configuration-management column the table does not have yet.
	 *
	 * @param object  $table  The configurations table (the server's own table type)
	 * @param IOutput $output The migration output handler
	 *
	 * @return void
	 */
	private function addMissingColumns(object $table, IOutput $output): void {
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['columns'] as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$output->info(message: 'Added '.$name.' column to openregister_configurations');
		}
	}//end addMissingColumns()

	/**
	 * Add every index the table does not have yet.
	 *
	 * @param object  $table  The configurations table (the server's own table type)
	 * @param IOutput $output The migration output handler
	 *
	 * @return void
	 */
	private function addMissingIndexes(object $table, IOutput $output): void {
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['indexes'] as $index => $column) {
			if ($table->hasIndex($index) === true) {
				continue;
			}

			$table->addIndex([$column], $index);
			$output->info(message: 'Added index for '.$column);
		}
	}//end addMissingIndexes()
}//end class
