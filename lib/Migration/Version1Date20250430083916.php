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
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1Date20250430083916 extends SimpleMigrationStep {
	/**
	 * The columns added where missing, per table in order: table => [column => [type, options]].
	 */
	private const ADDED_COLUMNS = [
		'openregister_schemas'      => [
			'icon' => [Types::STRING, ['notnull' => false, 'length' => 255]],
		],
		'openregister_objects'      => [
			'size'        => [Types::INTEGER, ['notnull' => false]],
			'published'   => [Types::DATETIME, ['notnull' => false]],
			'depublished' => [Types::DATETIME, ['notnull' => false]],
		],
		'openregister_audit_trails' => [
			'size' => [Types::INTEGER, ['notnull' => false]],
		],
	];

	/**
	 * Change the database schema
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @phpstan-return ISchemaWrapper|null
	 *
	 * @psalm-return ISchemaWrapper|null
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		foreach (self::ADDED_COLUMNS as $table => $columns) {
			$this->addMissing(schema: $schema, table: $table, columns: $columns);
		}

		// Drop the deprecated files and audit log tables.
		foreach (['openregister_files', 'openregister_object_audit_logs'] as $table) {
			if ($schema->hasTable($table) === true) {
				$schema->dropTable($table);
			}
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add each column the table does not have yet, in the order given.
	 *
	 * @param ISchemaWrapper                                           $schema  The schema.
	 * @param string                                                   $table   The table name.
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns The columns: name => [type, options].
	 *
	 * @return void
	 */
	private function addMissing(ISchemaWrapper $schema, string $table, array $columns): void {
		$target = $schema->getTable($table);
		foreach ($columns as $name => [$type, $options]) {
			if ($target->hasColumn($name) === false) {
				$target->addColumn($name, $type, $options);
			}
		}
	}//end addMissing()
}//end class
