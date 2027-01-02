<?php

/**
 * PurgePhantomMigratedFlows — removes rows the flow migration should never have written.
 *
 * 🔴 WHAT WENT WRONG, MEASURED.
 *
 * {@see MigrateRegisterFlowsToTable} asked `ObjectService::findAll()` for
 * `['register' => 'flows', 'schema' => 'flow']` at the TOP LEVEL of the config.
 * `prepareFindAllConfig()` reads `$config['filters']['register']` and
 * `$config['filters']['schema']` and no other key, so both were inert: the read
 * was never scoped and ran against whatever `$currentRegister` / `$currentSchema`
 * the SHARED ObjectService instance was still carrying.
 *
 * `saveObject()` sets that context and never restores it — `find()` puts it back
 * in a `finally`, `saveObject()` has no such block — and
 * `ImportCredentialBrokerRegister` runs four repair steps ahead of the migration,
 * saving `credential_broker_register.json`'s two example objects through it. So
 * the migration inherited `credential-broker` / `brokeredcredential` and copied
 * both examples into `openregister_flows`.
 *
 * The rows it left behind have empty nodes, empty edges, no trigger, no trigger
 * schema and `_owner` = `__system__` — which is only what OpenRegister stamps on
 * a sessionless write, not a convention for a shipped flow. They cost twice:
 * they are listed forever as flows that can never run, and they were read as
 * precedent by a later diagnosis that nearly copied `owner=__system__` into
 * another app's shipped flow declarations.
 *
 * 🔴 DELETING ROWS IS IRREVERSIBLE, SO THE PREDICATE IS PROOF, NOT A HEURISTIC.
 *
 * A row is removed only when ALL of the following hold:
 *
 *   1. it is owned by `openregister` — the only `app` value the migration writes;
 *   2. it is disabled;
 *   3. `nodes` is empty AND `edges` is empty — nothing to walk;
 *   4. `trigger`, `triggerRegister`, `triggerSchema` and `cron` are all empty —
 *      nothing that could ever start it;
 *   5. it has never been dispatched: no `lastRunUuid`, no `lastRunAt`, no
 *      `lastRunStatus`, and zero rows in `openregister_flow_runs`;
 *   6. and — the provenance proof — its uuid still resolves to a register object
 *      whose schema is NOT `flow`. That is the defect's signature: the row is a
 *      copy of something that was never a flow.
 *
 * (1)–(5) establish that the row cannot run and never has. (6) establishes that
 * it is this defect's artefact rather than somebody's empty draft. Only the
 * conjunction deletes.
 *
 * 🔴 WHAT IT DELIBERATELY SPARES, and reports instead:
 *
 *   - any flow with one node or one edge, whatever else is missing;
 *   - any flow naming a trigger, trigger register/schema or cron — including a
 *     graph-less draft someone is part-way through authoring;
 *   - any enabled flow, whatever its shape;
 *   - any flow with run history, even a single terminal run;
 *   - any flow owned by another app;
 *   - AND the ambiguous case: an unrunnable shell whose uuid resolves to nothing,
 *     or to a real `flow` object. Its source may have been deleted since, or it
 *     may be a genuine empty draft, and the two are indistinguishable from here.
 *     Reported by uuid, never removed. Erring toward keeping an unrunnable row is
 *     recoverable; erring the other way is not.
 *
 * Idempotent: a second run finds nothing left to match and reports zero.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Flow\FlowColumns;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Repair\Support\PhantomFlowSources;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Removes non-flow rows the mis-scoped flow migration copied into the flow table.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 *
 * @psalm-suppress UnusedClass Instantiated by the NC repair framework (appinfo/info.xml).
 */
class PurgePhantomMigratedFlows implements IRepairStep {
	/**
	 * The only `app` value MigrateRegisterFlowsToTable writes.
	 *
	 * Scoping to it spares every flow another app owns without having to reason
	 * about that app's conventions at all.
	 *
	 * @var string
	 */
	private const MIGRATED_APP = 'openregister';

	/**
	 * The schema slug a real flow definition lives under.
	 *
	 * @var string
	 */
	private const FLOW_SCHEMA = 'flow';

	/**
	 * Page size for the table walk.
	 *
	 * @var int
	 */
	private const PAGE = 200;

	/**
	 * Reads and removes rows in the flow table.
	 *
	 * @var FlowMapperInterface
	 */
	private readonly FlowMapperInterface $flowMapper;

	/**
	 * Proves a row has never been dispatched.
	 *
	 * @var FlowRunMapperInterface
	 */
	private readonly FlowRunMapperInterface $flowRunMapper;

	/**
	 * Traces a row back to the object (and its schema) it was copied from.
	 *
	 * @var MigratedFlowOrigins
	 */
	private readonly MigratedFlowOrigins $origins;

	/**
	 * Constructor.
	 *
	 * @param PhantomFlowSources $sources The flow tables and the origin tracer.
	 * @param LoggerInterface    $logger  Records every removal and every spared ambiguity.
	 */
	public function __construct(
		PhantomFlowSources $sources,
		private readonly LoggerInterface $logger,
	) {
		$this->flowMapper = $sources->stores->flowMapper;
		$this->flowRunMapper = $sources->stores->flowRunMapper;
		$this->origins = $sources->origins;
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Remove non-flow rows copied into the flow table by the mis-scoped flow migration';
	}//end getName()

	/**
	 * Walk the flow table and remove only what is provably this defect's artefact.
	 *
	 * Never throws: a failure here must not take an upgrade down, and a row left
	 * in place is the safe direction anyway.
	 *
	 * @param IOutput $output Output interface for status messages.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$purge = new PhantomFlowPurgeRun();

		try {
			// Read every candidate BEFORE deleting any: the walk pages by
			// offset, and a page of deletions would slide the next rows under
			// the offset already passed, so they would never be seen.
			foreach (iterator_to_array($this->migratedFlows(), false) as $flow) {
				$this->triage(flow: $flow, purge: $purge);
			}
		} catch (Throwable $e) {
			$this->logger->warning('[PurgePhantomMigratedFlows] aborted: ' . $e->getMessage());
			$output->warning('Phantom-flow purge stopped early: ' . $e->getMessage());
		}//end try

		// 🔴 THE COUNTS AND THE SPARED UUIDS, ALWAYS. A destructive step that
		// says only "done" cannot be told from one that matched nothing, and the
		// reported rows are the ones a human has to look at — naming them here is
		// the whole point of not deleting them.
		$purge->announce(output: $output);
	}//end run()

	/**
	 * Decide one candidate row: skip it, report it, or hand it to the provenance proof.
	 *
	 * @param Flow                $flow  The candidate row.
	 * @param PhantomFlowPurgeRun $purge The progress of this purge.
	 *
	 * @return void
	 */
	private function triage(Flow $flow, PhantomFlowPurgeRun $purge): void {
		if ($this->isUnrunnableShell(flow: $flow) === false) {
			return;
		}

		if ($this->hasEverRun(flow: $flow) === true) {
			$purge->report(line: (string)$flow->getUuid() . ' (unrunnable, but it has run history)');
			return;
		}

		$this->removeIfCopiedFromAnotherSchema(flow: $flow, purge: $purge);
	}//end triage()

	/**
	 * Remove a never-run shell only when it provably came from a non-flow object.
	 *
	 * @param Flow                $flow  The unrunnable, never-dispatched row.
	 * @param PhantomFlowPurgeRun $purge The progress of this purge.
	 *
	 * @return void
	 */
	private function removeIfCopiedFromAnotherSchema(Flow $flow, PhantomFlowPurgeRun $purge): void {
		$uuid         = (string)$flow->getUuid();
		$sourceSchema = $this->sourceSchemaSlug(uuid: $uuid);
		if ($sourceSchema === null) {
			$purge->report(line: $uuid . ' (unrunnable, but no source object to identify it by)');
			return;
		}

		if ($sourceSchema === self::FLOW_SCHEMA) {
			$purge->report(line: $uuid . ' (unrunnable, but it really is a flow object — an empty draft)');
			return;
		}

		$this->removePhantom(flow: $flow, sourceSchema: $sourceSchema);
		$purge->countRemoval();
	}//end removeIfCopiedFromAnotherSchema()

	/**
	 * Delete a row proven to be a copy of a non-flow object, and say so.
	 *
	 * @param Flow   $flow         The row to delete.
	 * @param string $sourceSchema The slug of the schema the row was copied from.
	 *
	 * @return void
	 */
	private function removePhantom(Flow $flow, string $sourceSchema): void {
		$this->flowMapper->delete($flow);
		$this->logger->warning(
			'[PurgePhantomMigratedFlows] removed ' . (string)$flow->getUuid()
			. ': an unrunnable, never-dispatched copy of a `' . $sourceSchema . '` object'
		);
	}//end removePhantom()

	/**
	 * Every flow this migration could have written, page by page.
	 *
	 * @return iterable<int, Flow> The candidate rows.
	 */
	private function migratedFlows(): iterable {
		$offset = 0;

		while (true) {
			$page = $this->migratedPage(offset: $offset);

			if (empty($page) === true) {
				return;
			}

			yield from $page;

			if (count($page) < self::PAGE) {
				return;
			}

			$offset += self::PAGE;
		}
	}//end migratedFlows()

	/**
	 * One page of the flows the migration wrote.
	 *
	 * @param int $offset Where the page starts.
	 *
	 * @return array The flows of that page; fewer than a page at the end.
	 */
	private function migratedPage(int $offset): array {
		return $this->flowMapper->findAllFlows(
			selection: new FlowSelection(columns: new FlowColumns(app: self::MIGRATED_APP)),
			query: new ListQuery(limit: self::PAGE, offset: $offset)
		);
	}//end migratedPage()

	/**
	 * Whether this row has nothing to walk and nothing that could start it.
	 *
	 * Conjuncts (2)–(4) of the predicate in the class docblock. Every one of them
	 * spares something: `enabled` spares a switched-on flow whatever its shape,
	 * the graph pair spares anything with a single node or edge, and the trigger
	 * group spares a graph-less draft that already names how it should start.
	 *
	 * @param Flow $flow The row under test.
	 *
	 * @return boolean True when the row cannot run and cannot be started.
	 */
	private function isUnrunnableShell(Flow $flow): bool {
		if ($flow->getEnabled() === true) {
			return false;
		}

		if (empty($flow->getNodes()) === false || empty($flow->getEdges()) === false) {
			return false;
		}

		return $this->hasNoStarter(flow: $flow);
	}//end isUnrunnableShell()

	/**
	 * Whether nothing on this row names how it should start.
	 *
	 * @param Flow $flow The row under test.
	 *
	 * @return boolean True when trigger, trigger register, trigger schema and cron are all blank.
	 */
	private function hasNoStarter(Flow $flow): bool {
		$starters = [
			$flow->getTrigger(),
			$flow->getTriggerRegister(),
			$flow->getTriggerSchema(),
			$flow->getCron(),
		];

		foreach ($starters as $starter) {
			if ($starter !== null && trim($starter) !== '') {
				return false;
			}
		}

		return true;
	}//end hasNoStarter()

	/**
	 * Whether this flow has ever been dispatched.
	 *
	 * Conjunct (5). Both halves are load-bearing: the `lastRun*` columns are the
	 * flow's own memory of a dispatch, and the run table is the record of one.
	 * A run row can be pruned by retention while the columns survive, and the
	 * columns were only added in a later migration while older run rows remain —
	 * so either alone would miss a flow that has demonstrably run.
	 *
	 * @param Flow $flow The row under test.
	 *
	 * @return boolean True when anything at all says this flow has run.
	 */
	private function hasEverRun(Flow $flow): bool {
		if ($flow->getLastRunUuid() !== null || $flow->getLastRunAt() !== null || $flow->getLastRunStatus() !== null) {
			return true;
		}

		return $this->flowRunMapper->countRunsForFlow((string)$flow->getUuid()) > 0;
	}//end hasEverRun()

	/**
	 * The schema slug of the register object this uuid came from, if any.
	 *
	 * Conjunct (6), the provenance proof. The migration preserves the source
	 * object's uuid and leaves the register rows in place, so the object it was
	 * copied from is still there to be asked. `findMultipleAcrossAllMagicTables()`
	 * is used rather than `ObjectService` on purpose: it takes no register/schema
	 * context, and inheriting a stale one is the bug being repaired.
	 *
	 * @param string $uuid The flow row's uuid.
	 *
	 * @return string|null The source object's schema slug, or null when nothing resolves.
	 */
	private function sourceSchemaSlug(string $uuid): ?string {
		if (trim($uuid) === '') {
			return null;
		}

		$schemaRef = $this->sourceSchemaRef(uuid: $uuid);
		if ($schemaRef === null) {
			return null;
		}

		return $this->schemaSlugOf(uuid: $uuid, schemaRef: $schemaRef);
	}//end sourceSchemaSlug()

	/**
	 * The schema reference of the register object this uuid came from, if any.
	 *
	 * @param string $uuid The flow row's uuid.
	 *
	 * @return string|null The source object's schema reference, or null when nothing resolves.
	 */
	private function sourceSchemaRef(string $uuid): ?string {
		try {
			$objects = $this->origins->objectMapper->findMultipleAcrossAllMagicTables(uuids: [$uuid]);
		} catch (Throwable $e) {
			$this->logger->warning('[PurgePhantomMigratedFlows] could not resolve ' . $uuid . ': ' . $e->getMessage());
			return null;
		}

		$object = ($objects[0] ?? null);
		if ($object === null) {
			return null;
		}

		return $this->schemaRefOf(object: $object);
	}//end sourceSchemaRef()

	/**
	 * An object's schema reference, when it carries one.
	 *
	 * @param ObjectEntity $object The source object.
	 *
	 * @return string|null The schema reference, or null when it is absent or blank.
	 */
	private function schemaRefOf(ObjectEntity $object): ?string {
		$schemaRef = $object->getSchema();
		if ($schemaRef === null || trim((string)$schemaRef) === '') {
			return null;
		}

		return $schemaRef;
	}//end schemaRefOf()

	/**
	 * The slug of the schema a source object points at, if it resolves to one.
	 *
	 * @param string $uuid      The flow row's uuid, for the log line.
	 * @param string $schemaRef The source object's schema reference.
	 *
	 * @return string|null The schema slug, or null when the schema or its slug is missing.
	 */
	private function schemaSlugOf(string $uuid, string $schemaRef): ?string {
		try {
			$schema = $this->origins->schemaMapper->find(id: $schemaRef, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning('[PurgePhantomMigratedFlows] could not resolve schema for ' . $uuid . ': ' . $e->getMessage());
			return null;
		}

		$slug = $schema->getSlug();
		if ($slug === null || trim($slug) === '') {
			return null;
		}

		return $slug;
	}//end schemaSlugOf()
}//end class
