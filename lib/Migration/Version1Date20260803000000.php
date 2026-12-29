<?php

/**
 * Creates the flow-definition table.
 *
 * Runs, links and state were already native tables; only the definition was an
 * OpenRegister object. That asymmetry is what forced the `IFlowResolver`
 * indirection — its whole purpose was to paper over "flows live in a different
 * register per app". One native store removes both the indirection and the
 * per-app duplication (hermiq's `agentflow` register, its own resolver, its own
 * executor).
 *
 * The columns, in flows-table.json, and why they are shaped as they are:
 * - `app` is the owning Nextcloud app id. It is the per-app scoping key that
 *   replaces "one register+schema per app": OpenConnector lists
 *   `app = openconnector`, OpenRegister lists everything.
 * - `nodes`, `edges` and `limits` hold the graph itself, plus the ceilings that
 *   make a walk provably terminate (`maxNodes` / `maxIterations`), carried over
 *   from hermiq's `agentflow`, which is the only flow store that had them.
 * - `retention_days` is a per-flow retention override, in days. NULL means
 *   "follow the admin setting", and must stay NULL rather than being
 *   materialised to the current default, otherwise a later change to that
 *   default would silently skip every flow created before it.
 * - `audit_enabled` and `oversight_enabled` are per-hop auditing and the
 *   oversight gate: engine-wide behaviour, but optional. Both follow the
 *   retention convention: NULL means "inherit the administrator setting", so
 *   changing the instance default moves every flow that has not deliberately
 *   opted out of it. They are separate flags because they trade off
 *   differently. Auditing is write volume (one AuditTrail entry per node, per
 *   run) and is therefore off by default. Oversight is a safety rail, because
 *   it is what stops a running flow when the kill switch is thrown, and is
 *   therefore on by default.
 * - `owner` is the identity a run is attributed to and executes as, because a
 *   trigger fires with no acting user. A flow with no owner MUST NOT dispatch,
 *   and `owner` is never defaulted to an empty, system or admin owner.
 * The indexes serve, in order: the index surface, one app's flows newest first
 * (`or_flow_app_idx`); the trigger matcher's hot read of enabled flows for one
 * event (`or_flow_trigger_idx`, where `enabled` leads because a disabled flow
 * must never be considered); and organisation scoping, since every query is
 * organisation-scoped (`or_flow_org_idx`).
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds `openregister_flows`.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class Version1Date20260803000000 extends SimpleMigrationStep {
	/**
	 * The openregister_flows table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/flows-table.json';

	/**
	 * Create the flow-definition table.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null when nothing changed.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_flows') === true) {
			$output->info(message: 'openregister_flows already exists, skipping...');
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_flows');

		$output->info(message: 'Created openregister_flows table');

		return $schema;
	}//end changeSchema()
}//end class
