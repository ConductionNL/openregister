<?php

/**
 * Migration adding `run_as` to `oc_openregister_flow_runs`, and backfilling it.
 *
 * Part of the `or-delegated-identity` change (ADR-099). A run has been answering
 * two questions with one column: `triggered_by` records WHO CAUSED the run
 * (provenance, immutable) and was simultaneously being read to decide WHOSE
 * RIGHTS its steps execute with (authorization, re-evaluated at every resume).
 * Those have different lifetimes and, for a scheduled run, different answers —
 * the cause is a schedule and the acting identity is a person.
 *
 * `run_as` becomes the sole authorization subject. `triggered_by` keeps its
 * meaning and is never read for access again.
 *
 * Data-preserving and idempotent. The backfill sets `run_as = triggered_by` for
 * every existing row, which reproduces today's behaviour exactly: the value the
 * nodes were already authorizing against becomes the value they will authorize
 * against. No run changes what it may do as a result of this migration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds `run_as` to the flow-runs table and backfills it from `triggered_by`.
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */
class Version1Date20260824120000 extends SimpleMigrationStep {

	/**
	 * The table being altered.
	 *
	 * @var string
	 */
	private const TABLE = 'openregister_flow_runs';

	/**
	 * declareOnFlow() outcome: runAs was declared and the flow written back.
	 *
	 * @var string
	 */
	private const FLOW_DECLARED = 'declared';

	/**
	 * declareOnFlow() outcome: a schedule trigger lacks runAs and there is no owner to promote.
	 *
	 * @var string
	 */
	private const FLOW_UNDECLARABLE = 'undeclarable';

	/**
	 * declareOnFlow() outcome: nothing to declare on this flow.
	 *
	 * @var string
	 */
	private const FLOW_SKIPPED = 'skipped';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $connection Used for the post-schema backfill.
	 */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}//end __construct()

	/**
	 * Add the `run_as` column.
	 *
	 * Nullable at the schema level even though a queued run must always carry a
	 * value. The invariant is enforced where it can produce a useful message —
	 * `FlowRunService::queue()` refuses an unattributable dispatch by name — and
	 * a NOT NULL constraint here would instead fail the migration itself on any
	 * legacy row the backfill could not resolve, turning a data question into an
	 * upgrade outage.
	 *
	 * @param IOutput $output The migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The altered schema, or null when nothing changed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $options is part of the base signature.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/* @var ISchemaWrapper $schema The schema wrapper. */
		$schema = $schemaClosure();

		if ($schema->hasTable(self::TABLE) === false) {
			$output->info('[or-delegated-identity] ' . self::TABLE . ' does not exist; nothing to alter.');
			return $schema;
		}

		$this->addRunAsColumn(table: $schema->getTable(self::TABLE));

		return $schema;
	}//end changeSchema()

	/**
	 * Add the nullable `run_as` column when the table lacks it.
	 *
	 * @param mixed $table The flow-runs table: Doctrine's Table before Nextcloud 35, ITable from 35 on.
	 *
	 * @return void
	 */
	private function addRunAsColumn(mixed $table): void {
		if ($table->hasColumn('run_as') === true) {
			return;
		}

		$table->addColumn('run_as', Types::STRING, [
			'notnull' => false,
			'length' => 64,
			'default' => null,
		]);
	}//end addRunAsColumn()

	/**
	 * Backfill `run_as` from `triggered_by`.
	 *
	 * Runs after the schema change so the column exists. Only rows where
	 * `run_as` is still null are touched, which makes a re-run a no-op rather
	 * than an overwrite — a repeated migration must not clobber an identity a
	 * later resume already re-resolved.
	 *
	 * Rows whose `triggered_by` is also null are left null and REPORTED. They
	 * cannot be resolved here: there is no correct identity to invent, and
	 * guessing one would be the exact defect this change exists to remove. Such
	 * a run fails closed the next time it is touched, which is the intended
	 * outcome.
	 *
	 * @param IOutput $output The migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array $options Migration options.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $schemaClosure and $options are part of the base signature.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->backfillRunAs(output: $output);
		$unresolved = $this->unresolvedRuns();
		$this->declareScheduleIdentities(output: $output);
		$this->reportUnresolved(output: $output, unresolved: $unresolved);
	}//end postSchemaChange()

	/**
	 * Copy `triggered_by` into `run_as` on every run that has no `run_as` yet, and say how many.
	 *
	 * @param IOutput $output The migration output.
	 *
	 * @return void
	 */
	private function backfillRunAs(IOutput $output): void {
		// Raw SQL, not the query builder. `set()` would need the second argument
		// wrapped to be read as a COLUMN rather than a bound literal, and the
		// silent-failure mode of getting that wrong is that every row's run_as
		// becomes the string "triggered_by" — which would then be an
		// unresolvable identity on every existing run. The neighbouring
		// migration (Version1Date20260818230000) records the same lesson from
		// the other direction: a builder mutation there no-opped through a
		// successful, error-free run.
		$backfilled = $this->connection->executeStatement(
			'UPDATE `*PREFIX*' . self::TABLE . '` SET `run_as` = `triggered_by` '
			. 'WHERE `run_as` IS NULL AND `triggered_by` IS NOT NULL'
		);

		$output->info(
			sprintf('[or-delegated-identity] backfilled run_as on %d flow run(s) from triggered_by.', $backfilled)
		);
	}//end backfillRunAs()

	/**
	 * Count the runs that still carry no `run_as` after the backfill.
	 *
	 * @return int The number of unattributed runs.
	 */
	private function unresolvedRuns(): int {
		// Report what could not be resolved rather than leaving it silent. A
		// count of zero here is the expected result and is worth printing: it is
		// the difference between "no unattributed runs" and "the query never
		// ran".
		$result = $this->connection->executeQuery(
			'SELECT COUNT(*) FROM `*PREFIX*' . self::TABLE . '` WHERE `run_as` IS NULL'
		);
		$unresolved = (int)$result->fetchOne();
		$result->closeCursor();

		return $unresolved;
	}//end unresolvedRuns()

	/**
	 * Say that every run is attributed, or warn about the runs that are not.
	 *
	 * @param IOutput $output     The migration output.
	 * @param int     $unresolved The number of unattributed runs.
	 *
	 * @return void
	 */
	private function reportUnresolved(IOutput $output, int $unresolved): void {
		if ($unresolved === 0) {
			$output->info('[or-delegated-identity] every flow run carries an authorization subject.');
			return;
		}

		$output->warning(
			sprintf(
				'[or-delegated-identity] %d flow run(s) in %s carry neither triggered_by nor run_as. '
				. 'They are left unattributed deliberately — no identity can be inferred for them — and will '
				. 'fail closed if resumed. Inspect them before re-enabling anything that resumes old runs.',
				$unresolved,
				self::TABLE
			)
		);
	}//end reportUnresolved()

	/**
	 * Declare, on each existing schedule trigger, the identity it already runs as.
	 *
	 * 🔴 THIS IS A CUTOVER, NOT A FALLBACK, AND THE DIFFERENCE IS THE POINT.
	 *
	 * Until now a scheduled run took its identity from `flow.owner`, resolved
	 * implicitly at fire time. ADR-099 removes that, because authoring a flow is
	 * not consent to unattended execution as its author. But removing it without
	 * writing down what it was resolving to would stop every existing scheduled
	 * flow dead: measured on this instance, 3 flows carry a schedule trigger and
	 * none declares an identity, yet they account for 2968 of 4045 runs — they
	 * are Hydra's own dispatcher, sequencer and lock reaper, firing constantly.
	 *
	 * So this writes the CURRENT behaviour into the node as an explicit
	 * declaration: `runAs` becomes the flow's owner, once, recorded, visible in
	 * the editor and changeable there. After this migration nothing resolves an
	 * identity implicitly — the fallback is gone, and a NEW schedule trigger must
	 * declare one or fail to save.
	 *
	 * The distinction matters because the two are easy to confuse: a fallback
	 * keeps answering forever for flows nobody has looked at, while a one-time
	 * cutover makes a previously invisible decision auditable and leaves it where
	 * a human can see and revoke it.
	 *
	 * Flows whose owner is itself null are left undeclared and reported. There is
	 * no identity to promote, and inventing one is the defect this change exists
	 * to remove.
	 *
	 * @param IOutput $output The migration output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function declareScheduleIdentities(IOutput $output): void {
		['declared' => $declared, 'undeclarable' => $undeclarable] = $this->declareOnFlows();

		$output->info(
			sprintf(
				'[or-delegated-identity] declared runAs on the schedule trigger of %d flow(s), '
				. 'preserving the identity they already ran as.',
				$declared
			)
		);

		$this->reportUndeclarable(output: $output, undeclarable: $undeclarable);
	}//end declareScheduleIdentities()

	/**
	 * Declare `runAs` on every flow with nodes, counting the flows written back and naming the ones that cannot be.
	 *
	 * @return array{declared: int, undeclarable: list<string>} The count declared and the uuids left undeclarable.
	 */
	private function declareOnFlows(): array {
		$outcomes = ['declared' => 0, 'undeclarable' => []];
		foreach ($this->flowRowsWithNodes() as $row) {
			$outcome = $this->declareOnFlow(row: $row);
			$outcomes['declared'] += (int)($outcome === self::FLOW_DECLARED);
			if ($outcome === self::FLOW_UNDECLARABLE) {
				$outcomes['undeclarable'][] = (string)$row['uuid'];
			}
		}

		return $outcomes;
	}//end declareOnFlows()

	/**
	 * Every flow row that has a node list: its id, uuid, owner and nodes.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function flowRowsWithNodes(): array {
		$result = $this->connection->executeQuery(
			'SELECT `id`, `uuid`, `owner`, `nodes` FROM `*PREFIX*openregister_flows` '
			. 'WHERE `nodes` IS NOT NULL'
		);
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end flowRowsWithNodes()

	/**
	 * Warn about the flows whose schedule trigger still declares no identity, when there are any.
	 *
	 * @param IOutput      $output       The migration output.
	 * @param list<string> $undeclarable The uuids of those flows.
	 *
	 * @return void
	 */
	private function reportUndeclarable(IOutput $output, array $undeclarable): void {
		if ($undeclarable === []) {
			return;
		}

		$output->warning(
			sprintf(
				'[or-delegated-identity] %d flow(s) carry a schedule trigger but no owner to promote, so their '
				. 'trigger still declares no identity and they will refuse to fire: %s. '
				. 'Open each in the flow editor and name the user it should run as.',
				count($undeclarable),
				implode(', ', $undeclarable)
			)
		);
	}//end reportUndeclarable()

	/**
	 * Declare `runAs` on the schedule triggers of one flow row and write it back.
	 *
	 * The row always carries `owner`, because the query selects it; a null owner
	 * reads as '' and so as a flow with no identity to promote.
	 *
	 * @param array $row One row of the flows query: id, uuid, owner and nodes.
	 *
	 * @return string FLOW_DECLARED when the flow was written back, FLOW_UNDECLARABLE
	 *                when it has an undeclared schedule trigger and no owner, else FLOW_SKIPPED.
	 */
	private function declareOnFlow(array $row): string {
		$nodes = json_decode((string)$row['nodes'], true);
		if (is_array($nodes) === false) {
			return self::FLOW_SKIPPED;
		}

		$owner = trim((string)$row['owner']);
		if ($this->declareOnScheduleNodes(nodes: $nodes, owner: $owner) === true) {
			$this->writeNodes(flowId: $row['id'], nodes: $nodes);
			return self::FLOW_DECLARED;
		}

		if ($owner === '' && $this->hasUndeclaredScheduleTrigger(nodes: $nodes) === true) {
			return self::FLOW_UNDECLARABLE;
		}

		return self::FLOW_SKIPPED;
	}//end declareOnFlow()

	/**
	 * Write a flow's node list back.
	 *
	 * @param mixed $flowId The flow's id, as the flows query returned it.
	 * @param array $nodes  The node list to store.
	 *
	 * @return void
	 */
	private function writeNodes(mixed $flowId, array $nodes): void {
		$this->connection->executeStatement(
			'UPDATE `*PREFIX*openregister_flows` SET `nodes` = ? WHERE `id` = ?',
			[json_encode($nodes), $flowId]
		);
	}//end writeNodes()

	/**
	 * Write `runAs` onto every schedule trigger in one flow's node list.
	 *
	 * Mutates `$nodes` by reference and reports whether anything changed, so the
	 * caller only writes back flows it actually touched.
	 *
	 * @param array  $nodes The decoded node list, mutated in place.
	 * @param string $owner The uid to promote, or '' when the flow has none.
	 *
	 * @return boolean Whether any node was changed.
	 */
	private function declareOnScheduleNodes(array &$nodes, string $owner): bool {
		if ($owner === '') {
			return false;
		}

		$changed = false;

		foreach ($nodes as $index => $node) {
			if ($this->isUndeclaredScheduleTrigger(node: $node) === false) {
				continue;
			}

			$nodes[$index] = $this->withRunAs(node: $node, owner: $owner);
			$changed       = true;
		}

		return $changed;
	}//end declareOnScheduleNodes()

	/**
	 * A schedule trigger node with `runAs` set to the owner in its config.
	 *
	 * @param array  $node  An undeclared schedule trigger node.
	 * @param string $owner The uid to declare.
	 *
	 * @return array The node with the declaration.
	 */
	private function withRunAs(array $node, string $owner): array {
		$config = $node['config'];

		// A mid-cutover node stores `[]`, which json_decode returns as an
		// empty LIST rather than an empty map. Writing a key into it would
		// re-encode as `{"0":…}`-shaped nonsense, so normalise first.
		if (is_array($config) === false) {
			$config = [];
		}

		$config['runAs'] = $owner;
		$node['config']  = $config;

		return $node;
	}//end withRunAs()

	/**
	 * Whether a node is a schedule trigger that declares no identity.
	 *
	 * @param mixed $node One entry from a flow's node list.
	 *
	 * @return boolean True when it is a schedule trigger without a `runAs`.
	 */
	private function isUndeclaredScheduleTrigger(mixed $node): bool {
		if (is_array($node) === false
			|| ($node['type'] ?? null) !== 'openregister.trigger-schedule'
		) {
			return false;
		}

		$config = ($node['config'] ?? []);
		if (is_array($config) === false) {
			return true;
		}

		return trim((string)($config['runAs'] ?? '')) === '';
	}//end isUndeclaredScheduleTrigger()

	/**
	 * Whether any node in the list is a schedule trigger without an identity.
	 *
	 * Used only to report a flow that cannot be cut over because it has no owner
	 * to promote — so the warning names flows that will actually refuse to fire,
	 * rather than every ownerless flow on the instance.
	 *
	 * @param array $nodes The decoded node list.
	 *
	 * @return boolean True when at least one such node exists.
	 */
	private function hasUndeclaredScheduleTrigger(array $nodes): bool {
		foreach ($nodes as $node) {
			if ($this->isUndeclaredScheduleTrigger(node: $node) === true) {
				return true;
			}
		}

		return false;
	}//end hasUndeclaredScheduleTrigger()
}//end class
