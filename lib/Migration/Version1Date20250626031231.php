<?php

/**
 * OpenRegister Migration Version1Date20250626031231
 *
 * Migration to ensure source field has proper defaults.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to ensure source field has proper defaults
 */
class Version1Date20250626031231 extends SimpleMigrationStep {
	/**
	 * Change schema to ensure source field has proper defaults
	 *
	 * @param IOutput $output Migration output
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		// Ensure the source field in the registers and schemas tables has a proper default.
		foreach (['openregister_registers', 'openregister_schemas'] as $tableName) {
			$this->relaxSourceColumn(schema: $schema, tableName: $tableName);
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Make the table's source column nullable with the default `internal`, when the table and column exist.
	 *
	 * @param ISchemaWrapper $schema    The schema being changed.
	 * @param string         $tableName The registers or schemas table.
	 *
	 * @return void
	 */
	private function relaxSourceColumn(ISchemaWrapper $schema, string $tableName): void {
		if ($schema->hasTable($tableName) === false) {
			return;
		}

		$table = $schema->getTable($tableName);
		if ($table->hasColumn('source') === false) {
			return;
		}

		$column = $table->getColumn('source');
		$column->setNotnull(false);
		$column->setDefault('internal');
	}//end relaxSourceColumn()
}//end class
