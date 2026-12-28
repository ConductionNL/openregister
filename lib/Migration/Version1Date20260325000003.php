<?php

/**
 * Migration to create the approval chain and approval step tables.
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
 * Creates the openregister_approval_chains and openregister_approval_steps tables.
 */
class Version1Date20260325000003 extends SimpleMigrationStep {
	/**
	 * The columns of openregister_approval_chains: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const APPROVAL_CHAIN_COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
		'uuid'         => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'name'         => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'schema_id'    => [Types::BIGINT, ['notnull' => true]],
		'status_field' => [Types::STRING, ['notnull' => true, 'length' => 255, 'default' => 'status']],
		'steps'        => [Types::TEXT, ['notnull' => true]],
		'enabled'      => [Types::BOOLEAN, ['notnull' => true, 'default' => true]],
		'created'      => [Types::DATETIME, ['notnull' => true]],
		'updated'      => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The indexes of openregister_approval_chains: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const APPROVAL_CHAIN_INDEXES = [
	];

	/**
	 * The columns of openregister_approval_steps: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const APPROVAL_STEP_COLUMNS = [
		'id'          => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
		'uuid'        => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'chain_id'    => [Types::BIGINT, ['notnull' => true]],
		'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'step_order'  => [Types::INTEGER, ['notnull' => true]],
		'role'        => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'status'      => [Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'pending']],
		'decided_by'  => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'comment'     => [Types::TEXT, ['notnull' => false]],
		'decided_at'  => [Types::DATETIME, ['notnull' => false]],
		'created'     => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The indexes of openregister_approval_steps: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const APPROVAL_STEP_INDEXES = [
		'or_apstep_chain_obj' => [['chain_id', 'object_uuid'], false],
		'or_apstep_status'    => [['status'], false],
		'or_apstep_role'      => [['role'], false],
	];

	/**
	 * The tables this migration creates, in creation order: name => [columns, indexes].
	 *
	 * @var array<string, array{0: array<string, array{0: string, 1: array<string, mixed>}>, 1: array<string, array{0: list<string>, 1: bool}>}>
	 */
	private const TABLES = [
		'openregister_approval_chains' => [self::APPROVAL_CHAIN_COLUMNS, self::APPROVAL_CHAIN_INDEXES],
		'openregister_approval_steps'  => [self::APPROVAL_STEP_COLUMNS, self::APPROVAL_STEP_INDEXES],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Each table is created only when it is missing.
		foreach (self::TABLES as $tableName => [$columns, $indexes]) {
			if ($schema->hasTable($tableName) === false) {
				(new TableBlueprint(columns: $columns, indexes: $indexes))->createIn(schema: $schema, tableName: $tableName);
			}
		}

		return $schema;
	}//end changeSchema()
}//end class
