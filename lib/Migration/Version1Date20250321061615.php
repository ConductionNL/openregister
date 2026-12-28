<?php

/**
 * Migration to add and modify columns in various tables and drop unused tables.
 *
 * This migration adds columns to the openregister_objects, openregister_schemas,
 * openregister_registers, and openregister_audit_trails tables. It also drops the
 * openregister_object_audit_logs table as it is no longer used.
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
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1Date20250321061615 extends SimpleMigrationStep {
	/**
	 * Options of a nullable string column of 255 characters.
	 */
	private const STRING_255 = ['notnull' => false, 'length' => 255];

	/**
	 * Options of a nullable column.
	 */
	private const NULLABLE = ['notnull' => false];

	/**
	 * Slug, owning Nextcloud user, application, organisation, authorization rules and deletion timestamp,
	 * shared by schemas and registers.
	 */
	private const OWNED_COLUMNS = [
		['slug', Types::STRING, self::STRING_255],
		['owner', Types::STRING, self::STRING_255],
		['application', Types::STRING, self::STRING_255],
		['organisation', Types::STRING, self::STRING_255],
		['authorization', Types::JSON, self::NULLABLE],
		['deleted', Types::DATETIME, self::NULLABLE],
	];

	/**
	 * The columns each table gets when it does not have them yet, in the order they are added.
	 *
	 * Objects: organisation, application, validation rules, deletion details, geo data and retention data.
	 * Audit trails: object, register and schema identifiers, the organisation identifier (OIN, RSIN, KVK, etc.)
	 * and its type, the processing activity, confidentiality level and retention period.
	 */
	private const NEW_COLUMNS = [
		'openregister_objects'      => [
			['organisation', Types::STRING, self::STRING_255],
			['application', Types::STRING, self::STRING_255],
			['validation', Types::JSON, self::NULLABLE],
			['deleted', Types::JSON, self::NULLABLE],
			['geo', Types::JSON, self::NULLABLE],
			['retention', Types::JSON, self::NULLABLE],
		],
		'openregister_schemas'      => self::OWNED_COLUMNS,
		'openregister_registers'    => self::OWNED_COLUMNS,
		'openregister_audit_trails' => [
			['object_uuid', Types::STRING, self::STRING_255],
			['register_uuid', Types::STRING, self::STRING_255],
			['schema_uuid', Types::STRING, self::STRING_255],
			['organisation_id', Types::STRING, self::STRING_255],
			['organisation_id_type', Types::STRING, ['notnull' => false, 'length' => 50]],
			['processing_activity_id', Types::STRING, self::STRING_255],
			['processing_activity_url', Types::STRING, self::STRING_255],
			['processing_id', Types::STRING, self::STRING_255],
			['confidentiality', Types::STRING, self::STRING_255],
			['retention_period', Types::STRING, self::STRING_255],
		],
	];

	/**
	 * Pre-schema change operations.
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// No pre-schema changes required.
	}//end preSchemaChange()

	/**
	 * Change schema by adding and modifying columns, and dropping unused tables.
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		foreach (self::NEW_COLUMNS as $tableName => $columns) {
			$this->addMissingColumns(table: $schema->getTable($tableName), columns: $columns);
		}

		// Drop the openregister_object_audit_logs table as it is no longer used.
		if ($schema->hasTable('openregister_object_audit_logs') === true) {
			$schema->dropTable('openregister_object_audit_logs');
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add each column the table does not have yet, in the given order.
	 *
	 * No native type hint on $table: ISchemaWrapper returns Doctrine's Table before
	 * Nextcloud 35 and ITable from 35 on, and a hint for either is a TypeError on the other.
	 *
	 * @param ITable|Table                                      $table   The table to extend.
	 * @param array<int, array{0: string, 1: string, 2: array}> $columns Name, type and options per column.
	 *
	 * @return void
	 */
	private function addMissingColumns($table, array $columns): void {
		foreach ($columns as [$name, $type, $columnOptions]) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, $type, $columnOptions);
			}
		}
	}//end addMissingColumns()

	/**
	 * Post-schema change operations.
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// No post-schema changes required.
	}//end postSchemaChange()
}//end class
