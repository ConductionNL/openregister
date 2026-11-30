<?php

/**
 * The term rule that pre-set a detection's decision, on entity relations.
 *
 * A relation whose detection matched an always or never-redact term rule
 * records that rule's uuid (`policy_match`, the lowest uuid of the winning
 * list). Nullable: a relation that matched no rule, or was stored before this
 * step, has none.
 *
 * Idempotent: the column is added only when absent.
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
 * @spec openspec/changes/redaction-policy-as-data/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Add the nullable policy_match column to openregister_entity_relations.
 *
 * @spec openspec/changes/redaction-policy-as-data/tasks.md#task-2.2
 */
class Version1Date20261130100000 extends TargetedMigrationStep {

	/**
	 * The added columns and their type and length.
	 *
	 * @var array<string, array{0: string, 1: int|null}>
	 */
	public const COLUMNS = [
		'policy_match' => [Types::STRING, 64],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not.
	 *
	 * @spec openspec/changes/redaction-policy-as-data/tasks.md#task-2.2
	 */
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_entity_relations') === false) {
			return $schema;
		}

		$table = $schema->getTable('openregister_entity_relations');
		foreach (self::COLUMNS as $column => [$type, $length]) {
			if ($table->hasColumn($column) === true) {
				continue;
			}

			$columnOptions = ['notnull' => false];
			if ($length !== null) {
				$columnOptions['length'] = $length;
			}

			$table->addColumn($column, $type, $columnOptions);
			$output->info('Added ' . $column . ' to openregister_entity_relations');
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
