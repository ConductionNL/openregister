<?php

/**
 * Semantic versions on flows and their published versions.
 *
 * 🔴 THE ORDINAL IS NOT TOUCHED. `version` stays an integer, stays unique with
 * `flow_uuid`, and stays what a RUN PINS for its whole life — including runs
 * suspended for weeks on a human task. Semver is an ADDITIONAL, author-facing
 * fact. Replacing the ordinal would migrate two unique indexes, every run
 * row's pin and 28 call sites to buy a label, and would put the run pin at the
 * mercy of a derivation: a bug would then not mislabel a version, it would
 * repoint a run.
 *
 * Both columns are nullable with no default. A draft has no semantic version
 * because it has not been compared with anything yet, and a NULL that means
 * "not derived" is honest where `0.0.0` would be a claim.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-semantic-versions/spec.md#requirement-a-semantic-version-is-derived-at-publish-from-the-graph
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Adds `semver` to flows and `semver`/`semver_source` to flow versions.
 */
class Version1Date20260907100000 extends TargetedMigrationStep {

	private const FLOWS = 'openregister_flows';

	private const VERSIONS = 'openregister_flow_versions';

	/**
	 * The columns both tables get, in order: name => length.
	 *
	 * @var array<string, int>
	 */
	private const SEMVER_COLUMNS = [
		'semver' => 32,
		'semver_source' => 16,
	];

	/**
	 * Add the columns.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null when nothing changed.
	 *
	 * @spec openspec/specs/flow-semantic-versions/spec.md#requirement-a-semantic-version-is-derived-at-publish-from-the-graph
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema  = $schemaClosure();
		$changed = $this->addSemverColumns(schema: $schema, tableName: self::VERSIONS);
		$changed = $this->addSemverColumns(schema: $schema, tableName: self::FLOWS) || $changed;

		if ($changed === false) {
			return $schema;
		}

		$output->info(message: 'Added semantic version columns to flows and flow versions; the ordinal is unchanged.');

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add semver and semver_source to the table, when it exists, where they are missing.
	 *
	 * The semver_source column says WHERE the value came from. The back-fill cannot know
	 * whether a historical publish was breaking, so it must be able to say that
	 * it guessed the ordering rather than derived it. On the flows table the
	 * source travels with the mirrored value: a flow list showing "1.3.0" with
	 * no way to tell a derived number from a back-filled guess presents the
	 * guess as evidence, which is the failure this column exists to prevent.
	 *
	 * @param ISchemaWrapper $schema    The schema being changed.
	 * @param string         $tableName The flow versions or the flows table.
	 *
	 * @return bool Whether a column was added.
	 */
	private function addSemverColumns(ISchemaWrapper $schema, string $tableName): bool {
		if ($schema->hasTable($tableName) === false) {
			return false;
		}

		$table   = $schema->getTable($tableName);
		$changed = false;
		foreach (self::SEMVER_COLUMNS as $name => $length) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, Types::STRING, ['notnull' => false, 'length' => $length, 'default' => null]);
				$changed = true;
			}
		}

		return $changed;
	}//end addSemverColumns()
}//end class
