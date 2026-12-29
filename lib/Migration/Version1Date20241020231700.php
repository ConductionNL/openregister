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
 * Migration step for creating audit trails table
 */
class Version1Date20241020231700 extends SimpleMigrationStep {
	/**
	 * The openregister_audit_trails columns: name => [type, options]. `regsiter` is the column's name as shipped.
	 */
	private const AUDIT_TRAIL_COLUMNS = [
		'id'         => [Types::INTEGER, ['autoincrement' => true, 'notnull' => true]],
		'uuid'       => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'schema'     => [Types::INTEGER, ['notnull' => false]],
		'regsiter'   => [Types::INTEGER, ['notnull' => false]],
		'object'     => [Types::INTEGER, ['notnull' => true]],
		'action'     => [Types::STRING, ['notnull' => true, 'default' => 'update']],
		'changed'    => [Types::JSON, ['notnull' => true]],
		'user'       => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'user_name'  => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'session'    => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'request'    => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'ip_address' => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'version'    => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'created'    => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The openregister_audit_trails indexes: name => [columns, unique].
	 */
	private const AUDIT_TRAIL_INDEXES = [
		'openregister_logs_user_index' => [['user'], false],
		'openregister_logs_uuid_index' => [['uuid'], false],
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

		// Create the audit trail table (its indexes keep their openregister_logs names).
		if ($schema->hasTable('openregister_audit_trails') === false) {
			$blueprint = new TableBlueprint(columns: self::AUDIT_TRAIL_COLUMNS, indexes: self::AUDIT_TRAIL_INDEXES);
			$blueprint->createIn(schema: $schema, tableName: 'openregister_audit_trails');
		}

		// Update the openregister_objects table.
		$table = $schema->getTable('openregister_objects');
		if ($table->hasColumn('text_representation') === false) {
			$table->addColumn(name: 'text_representation', typeName: Types::TEXT, options: ['notnull' => false]);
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
