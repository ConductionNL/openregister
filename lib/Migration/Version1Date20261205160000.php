<?php

/**
 * OpenRegister Version1Date20261205160000
 *
 * Adds `profile` to openregister_anonymisation_log: the redaction profile a
 * run was under (redaction-policy-as-data REQ-RPD-006).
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

/**
 * Adds the nullable `profile` column (JSON text) to the anonymisation log.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
 */
class Version1Date20261205160000 extends TargetedMigrationStep {

	/**
	 * Add the column when it is not there yet.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_anonymisation_log') === true) {
			$log = $schema->getTable('openregister_anonymisation_log');
			if ($log->hasColumn('profile') === false) {
				$log->addColumn('profile', Types::TEXT, ['notnull' => false]);
				$output->info('Added profile to openregister_anonymisation_log');
			}
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
