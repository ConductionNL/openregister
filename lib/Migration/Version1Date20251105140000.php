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
use OCP\DB\Types;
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
	 * The configuration-management columns, in the order they are added, with their type and options.
	 */
	private const COLUMNS = [
		'source_type'         => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => 'manual']],
		'source_url'          => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'local_version'       => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'remote_version'      => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'last_checked'        => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'auto_update'         => [Types::BOOLEAN, ['notnull' => false, 'default' => false]],
		'notification_groups' => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'github_repo'         => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'github_branch'       => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => 'main']],
		'github_path'         => [Types::STRING, ['notnull' => false, 'length' => 500, 'default' => null]],
		'schemas'             => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'objects'             => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'uuid'                => [Types::STRING, ['notnull' => false, 'length' => 36, 'default' => null]],
		'app'                 => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
		'organisation'        => [Types::INTEGER, ['notnull' => false, 'default' => null]],
	];

	/**
	 * The indexes for faster queries: index name => indexed column.
	 */
	private const INDEXES = [
		'openregister_config_source_type_idx' => 'source_type',
		'openregister_config_app_idx'         => 'app',
	];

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
		foreach (self::COLUMNS as $name => [$type, $options]) {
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
		foreach (self::INDEXES as $index => $column) {
			if ($table->hasIndex($index) === true) {
				continue;
			}

			$table->addIndex([$column], $index);
			$output->info(message: 'Added index for '.$column);
		}
	}//end addMissingIndexes()
}//end class
