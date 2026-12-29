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
 * Migration step for database schema updates
 *
 * FIXME Auto-generated migration step: Please modify to your needs!
 */
class Version1Date20241128221000 extends SimpleMigrationStep {
	/**
	 * The columns added to the objects table where missing: name => [type, options, default].
	 * The JSON columns have no default: MySQL refuses a literal default on a JSON column (#2727, #4311); the entity defaults it in PHP.
	 */
	private const OBJECT_COLUMNS = [
		'uri'       => [Types::STRING, ['notnull' => true, 'length' => 255], ''],
		'files'     => [Types::JSON, ['notnull' => false]],
		'relations' => [Types::JSON, ['notnull' => false]],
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

		// Update the openregister_objects table.
		$table = $schema->getTable('openregister_objects');
		foreach (self::OBJECT_COLUMNS as $name => $column) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$added = $table->addColumn(name: $name, typeName: $column[0], options: $column[1]);
			if (array_key_exists(2, $column) === true) {
				$added->setDefault($column[2]);
			}
		}

		return $schema;
	}//end changeSchema()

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
