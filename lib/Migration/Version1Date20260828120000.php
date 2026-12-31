<?php

/**
 * Flow attribution columns on the audit trail.
 *
 * A flow run recorded exactly one object — the one that TRIGGERED it — so
 * everything a run went on to touch was attributable to nothing. These three
 * columns are what let an audit row name the run, node and step that caused it,
 * and therefore what lets a run report the objects it changed.
 *
 * `flow_run` is a plain stamp and deliberately NOT a foreign key. Flow-run
 * retention prunes runs, and an audit row is immutable — a constraint here
 * would either block a lawful prune or reach into rows that must never change.
 * A stamp naming a run that no longer exists stays readable as history.
 *
 * Schema only. The chain re-seal that the new canonical form requires lives in
 * {@see \OCA\OpenRegister\Migration\RechainAuditTrailForFlowAttribution}, a
 * repair step, because it verifies and rewrites rows rather than shaping the
 * table — and because it must run AFTER these columns exist.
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
 * @spec openspec/specs/flow-object-attribution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Add flow_run / flow_node / flow_step to openregister_audit_trails.
 *
 * @spec openspec/specs/flow-object-attribution/spec.md
 */
class Version1Date20260828120000 extends TargetedMigrationStep {
	/**
	 * The flow columns of the audit trail, in the order they are added.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const FLOW_COLUMNS = [
		'flow_run'  => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'flow_node' => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'flow_step' => [Types::INTEGER, ['notnull' => false]],
	];

	/**
	 * Add the attribution columns and the run index.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The modified schema, or null when nothing changed.
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_audit_trails') === false) {
			return $schema;
		}

		$table = $schema->getTable('openregister_audit_trails');

		// Every column is added independently and guarded on its own presence.
		// A single "if the first column is missing, add all three" guard is the
		// shape that leaves a half-migrated table permanently half-migrated
		// after one interrupted upgrade.
		$changed = $this->addMissingColumns(table: $table, columns: self::FLOW_COLUMNS);

		$changed = $this->addRunIndex(table: $table) || $changed;

		if ($changed === false) {
			return $schema;
		}

		$output->info('Added flow_run / flow_node / flow_step and idx_audit_flow_run to openregister_audit_trails');

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add the run index when it is missing.
	 *
	 * The run direction ("what did this run touch") is the one that needs
	 * help; the object direction is already served by the existing
	 * object_uuid index. No composite until a query asks for one: a
	 * speculative index on this table is a write cost on every audited
	 * mutation forever (ADR-009).
	 *
	 * @param object $table The audit trail table (an ITable or a Doctrine Table).
	 *
	 * @return bool Whether the index was added.
	 *
	 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution
	 */
	private function addRunIndex(object $table): bool {
		if ($table->hasIndex('idx_audit_flow_run') === true) {
			return false;
		}

		$table->addIndex(['flow_run'], 'idx_audit_flow_run');
		return true;
	}//end addRunIndex()

	/**
	 * Add every column of the list that the table does not have yet, in list order.
	 *
	 * Untyped on purpose: Nextcloud 35 hands an ITable, Nextcloud 32-34 a Doctrine Table.
	 *
	 * @param object                                                  $table   The table (ITable or Doctrine Table).
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns Column name to type and options.
	 *
	 * @return bool True when a column was added.
	 */
	private function addMissingColumns(object $table, array $columns): bool {
		$changed = false;
		foreach ($columns as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$changed = true;
		}

		return $changed;
	}//end addMissingColumns()
}//end class
