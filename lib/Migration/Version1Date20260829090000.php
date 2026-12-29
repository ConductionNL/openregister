<?php

/**
 * Pinned flow definitions, and the run column that points at one.
 *
 * A suspended run resumed against the LIVE definition: `FlowRunAdvancer`
 * re-resolved the flow by id on every pass, so a case parked for a week on a
 * human step came back to whatever the graph had become. ADR-098 Decision 6
 * calls that the programme's highest-risk defect and forbids shipping human
 * task nodes without it — dossiq already ships two.
 *
 * 🔑 THE DEFINITION IS HASH-ADDRESSED, NOT COPIED PER RUN. A flow definition
 * measured 4.3 KB (dossiq's 18-node case flow); a copy on every run of a
 * busy object-created trigger is megabytes of identical JSON. Keying on the
 * canonical hash means an unedited flow stores ONE row no matter how many
 * runs it backs, and an edit stores exactly one more.
 *
 * `flow_uuid` is a plain stamp, not a foreign key, for the same reason
 * `flow_run` is one on the audit trail: deleting a flow must not be blocked
 * by, nor cascade into, the definitions that in-flight runs still need. A
 * definition outliving its flow is the point — that is what lets a run
 * finish against a graph its author has since removed.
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
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create the definition and version stores, and the columns that point at them.
 *
 * The tables and columns are described in flow-version-tables.json. Why they look the way they do:
 *
 * `openregister_flow_defs` is the content store: one row per distinct graph, keyed by its hash.
 *  - `hash` is 64 hex characters, sha256 over the canonical definition. The hash IS the identity:
 *    two flows that happen to hold the same graph share one row, which is correct and costs nothing.
 *  - `definition` is TEXT, not JSON: it is only ever read back whole and decoded in PHP. Nothing
 *    queries inside it, so a JSON type would buy indexing nobody uses and cost portability across
 *    the three databases the fleet supports.
 *  - The UNIQUE index on `hash` is what makes the dedupe real rather than hopeful: two workers
 *    pinning the same unedited flow concurrently race, and the constraint turns that race into a
 *    caught duplicate instead of two rows.
 *
 * `openregister_flow_versions` holds the version rows that NAME those graphs.
 *  - 🔑 THE GRAPH IS NOT COPIED HERE. `definition_hash` POINTS AT a row in `openregister_flow_defs`.
 *    Publishing an unchanged graph therefore stores one short row, not a second copy of the same
 *    nodes; and two versions that happen to hold identical graphs share the content. It also makes
 *    immutability structural rather than promised: a version cannot be edited in place without
 *    becoming a different hash, which is a different row, which the unique index would reject.
 *  - `owner` and `organisation` are copied onto the version rather than read through the flow. The
 *    flow's owner can change after a version is published, and a run pinned to that version must
 *    keep answering "who did this belong to when it was published".
 *  - UNIQUE(flow_uuid, version) makes "version 3 of this flow" a name rather than a hope: two
 *    concurrent publishes cannot both claim N+1. The hot read is "the published version of this
 *    flow", on every dispatch, so (flow_uuid, status) is indexed: one index seek, not a scan of a
 *    flow's whole history.
 *
 * The flow head gets `version` and `lifecycle_status`. 🔴 DELIBERATELY NOT `status`:
 * `openregister_flows` already has a `status` column, and it means the last RUN's outcome. Reusing
 * it for the lifecycle would make "this flow is failed" and "this flow is a draft" the same field.
 *
 * The run pin `openregister_flow_runs.flow_version` is nullable, and it must stay nullable at the
 * SCHEMA level: the column has to exist before the repair step that fills it can run. The repair
 * step then pins every non-terminal run; a terminated run from before the upgrade keeps its null,
 * because inventing a version for history would be a lie about what it executed.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
class Version1Date20260829090000 extends SimpleMigrationStep {

	/**
	 * The file that describes the two stores and the columns that point at them.
	 *
	 * @var string
	 */
	private const TABLES_FILE = __DIR__ . '/flow-version-tables.json';

	/**
	 * Create the definition store and point runs at it.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The modified schema, or null when nothing changed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// 🔑 EACH CALL FIRST, THEN THE OR. Written as `$changed || $this->x()`
		// the short-circuit would SKIP the later step as soon as one reported
		// a change — creating the definition store and silently never adding
		// the columns that point at it.
		$stores  = $this->createStores(schema: $schema);
		$columns = $this->pinColumns(schema: $schema);

		$changed = ($stores === true || $columns === true);
		if ($changed === false) {
			return $schema;
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Create the content store and the version rows that name its graphs, when they are missing.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return boolean Whether anything changed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	private function createStores(ISchemaWrapper $schema): bool {
		$changed = false;
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === true) {
				continue;
			}

			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			$changed = true;
		}

		return $changed;
	}//end createStores()

	/**
	 * Add the columns that point at a version: the flow head, and the run pin.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return boolean Whether anything changed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	private function pinColumns(ISchemaWrapper $schema): bool {
		$changed = false;
		foreach (array_keys((new MigrationData())->read(file: self::TABLES_FILE)['columns']) as $tableName) {
			if ($this->addMissingColumns(schema: $schema, tableName: $tableName) === true) {
				$changed = true;
			}
		}

		return $changed;
	}//end pinColumns()

	/**
	 * Add the columns of one existing table that it does not have yet.
	 *
	 * @param ISchemaWrapper $schema    The schema being changed.
	 * @param string         $tableName The table to extend; nothing happens when it is absent.
	 *
	 * @return boolean Whether anything changed.
	 */
	private function addMissingColumns(ISchemaWrapper $schema, string $tableName): bool {
		if ($schema->hasTable($tableName) === false) {
			return false;
		}

		$table   = $schema->getTable($tableName);
		$changed = false;
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['columns'][$tableName] as $column => [$type, $options]) {
			if ($table->hasColumn($column) === true) {
				continue;
			}

			$table->addColumn($column, $type, $options);
			$changed = true;
		}

		return $changed;
	}//end addMissingColumns()
}//end class
