<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A flow run stores the moment it finished.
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
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Adds a nullable `finished_at` to the flow runs, so a run's duration no longer reads the row's last update.
 *
 * Runs that finished before the column existed keep null and fall back to `updated`.
 *
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
class Version1Date20270102020000 extends TargetedMigrationStep {

	/**
	 * The flow runs table.
	 */
	public const TABLE = 'openregister_flow_runs';

	/**
	 * Add the column when it is absent.
	 *
	 * @param IOutput $output        Output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       Options.
	 *
	 * @return ISchemaWrapper|null The schema, changed when the column was missing.
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === false) {
			return $schema;
		}

		$table = $schema->getTable(self::TABLE);
		if ($table->hasColumn('finished_at') === true) {
			return $schema;
		}

		$table->addColumn('finished_at', Types::DATETIME_MUTABLE, ['notnull' => false, 'default' => null]);
		$output->info('Added finished_at to ' . self::TABLE . '.');

		return $schema;
	}//end changeTargetedSchema()
}//end class
