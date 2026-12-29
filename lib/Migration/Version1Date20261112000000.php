<?php

/**
 * Configuration bundles — the one table a binding needs.
 *
 * A bundle binds one configuration to many subjects. Its VALUES need no table:
 * `openregister_config_values` already carries the bundle layer, so a bundle's
 * permissions, notification rules and lifecycle settings are rows at
 * `layer = 'bundle'` keyed by the bundle name. What was missing is the binding
 * itself, which is this table.
 *
 * The unique index is on the subject, not on the pair. A subject follows at
 * most one bundle, because the explainer's chain has one bundle slot between
 * register and subject and a second bundle would need a precedence rule nobody
 * has written.
 *
 * Idempotent: the table is created only when absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Create the configuration binding table.
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */
class Version1Date20261112000000 extends TargetedMigrationStep {

	/**
	 * The binding table's columns, in order: name => [type, options].
	 */
	private const COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'         => [Types::STRING, ['notnull' => false, 'length' => 36]],
		'bundle'       => [Types::STRING, ['notnull' => true, 'length' => 128]],
		'subject'      => [Types::STRING, ['notnull' => true, 'length' => 128]],
		'subject_type' => [Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'schema']],
		'created_by'   => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'created'      => [Types::DATETIME, ['notnull' => false]],
		'updated'      => [Types::DATETIME, ['notnull' => false]],
	];

	/**
	 * The binding table's indexes, in order: name => [columns, unique]. One
	 * binding per subject, so the subject index is unique.
	 */
	private const INDEXES = [
		'idx_or_cfgbind_uuid'    => [['uuid'], true],
		'idx_or_cfgbind_subject' => [['subject'], true],
		'idx_or_cfgbind_bundle'  => [['bundle'], false],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_config_bindings') === true) {
			return $schema;
		}

		(new TableBlueprint(columns: self::COLUMNS, indexes: self::INDEXES))->createIn(schema: $schema, tableName: 'openregister_config_bindings');
		$output->info('Created openregister_config_bindings table');

		return $schema;

	}//end changeTargetedSchema()
}//end class
