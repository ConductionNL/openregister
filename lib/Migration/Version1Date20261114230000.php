<?php

/**
 * Persons register match of a detected person on entity relations.
 *
 * A PERSON relation records the persons register it matched (`person_match`,
 * the register's label, never a record id) and whether it also reads as a
 * street or place name (`uncertain`). Both are nullable: a relation that is
 * not a person, matched nothing, or was stored before this step, has none.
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
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Add the nullable persons register columns to openregister_entity_relations.
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.2
 */
class Version1Date20261114230000 extends TargetedMigrationStep {

	/**
	 * The added columns and their type and length.
	 *
	 * @var array<string, array{0: string, 1: int|null}>
	 */
	public const COLUMNS = [
		'person_match' => [Types::STRING, 255],
		'uncertain' => [Types::BOOLEAN, null],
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
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.2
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
