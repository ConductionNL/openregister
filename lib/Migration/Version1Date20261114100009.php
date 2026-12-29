<?php

/**
 * Capacity of a detected person on entity relations.
 *
 * A PERSON relation carries the capacity suggested at detection (`capacity`,
 * `capacity_source`) and, once a reviewer confirmed it, the capacity applied,
 * who confirmed it and when (`capacity_applied`, `capacity_confirmed_by`,
 * `capacity_confirmed_at`). All are nullable: a relation that is not a person,
 * or was stored before this step, has none.
 *
 * Idempotent: each column is added only when absent.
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
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Add the nullable capacity columns to openregister_entity_relations.
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1.3
 */
class Version1Date20261114100009 extends TargetedMigrationStep {

	/**
	 * The added columns and their type and length.
	 *
	 * @var array<string, array{0: string, 1: int|null}>
	 */
	public const COLUMNS = [
		'capacity' => [Types::STRING, 32],
		'capacity_source' => [Types::STRING, 32],
		'capacity_applied' => [Types::STRING, 32],
		'capacity_confirmed_by' => [Types::STRING, 64],
		'capacity_confirmed_at' => [Types::DATETIME, null],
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
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1.3
	 */
	#[\Override]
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

			$table->addColumn($column, $type, self::columnOptions(length: $length));
			$output->info('Added ' . $column . ' to openregister_entity_relations');
		}

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * The options of an added column: nullable, with its length when it has one.
	 *
	 * @param int|null $length The column length, or null for none.
	 *
	 * @return array<string, bool|int> The column options.
	 */
	private static function columnOptions(?int $length): array {
		if ($length === null) {
			return ['notnull' => false];
		}

		return ['notnull' => false, 'length' => $length];
	}//end columnOptions()
}//end class
