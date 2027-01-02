<?php

/**
 * One execution of a flow.
 *
 * A run is the durable half of `FlowEngine`. The engine walks a Petri net in
 * memory; without this, a run cannot outlive the request that started it, and
 * five things become impossible: a Wait step, a sub-flow, run history, retry,
 * and executing a flow off the request that triggered it.
 *
 * The marking is what makes resumption work. It is the Petri net's token
 * placement — which places currently hold a token — so a suspended run is
 * restored by handing the stored marking back to `symfony/workflow` rather than
 * by replaying anything.
 *
 * `items` is the data channel at the point the run stopped, so resuming carries
 * the records forward rather than re-deriving them from the subject.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Db\FlowRun\FlowRunFieldTypes;
use OCA\OpenRegister\Db\FlowRun\FlowRunSharedValues;
use OCA\OpenRegister\Service\Flow\FlowRunMode;
use OCA\OpenRegister\Service\Flow\FlowRunOutcomeSummary;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCP\AppFramework\Db\Entity;

/**
 * Class FlowRun
 *
 * @method string|null getUuid()
 * @method void setUuid(?string $uuid)
 * @method string|null getFlowId()
 * @method void setFlowId(?string $flowId)
 * @method integer|null getFlowVersion()
 * @method void setFlowVersion(?int $flowVersion)
 * @method string|null getStatus()
 * @method void setStatus(?string $status)
 * @method array|null getMarking()
 * @method array|null getPlaceItems()
 * @method void setPlaceItems(?array $placeItems)
 * @method integer|null getFirings()
 * @method void setFirings(?int $firings)
 * @method void setMarking(?array $marking)
 * @method array|null getItems()
 * @method void setItems(?array $items)
 * @method array|null getContext()
 * @method void setContext(?array $context)
 * @method array|null getLog()
 * @method void setLog(?array $log)
 * @method string|null getSubjectUuid()
 * @method void setSubjectUuid(?string $subjectUuid)
 * @method array|null getSubjects()
 * @method void setSubjects(?array $subjects)
 * @method string|null getSubjectRegister()
 * @method void setSubjectRegister(?string $subjectRegister)
 * @method string|null getSubjectSchema()
 * @method void setSubjectSchema(?string $subjectSchema)
 * @method string|null getTriggeredBy()
 * @method void setTriggeredBy(?string $triggeredBy)
 * @method string|null getRunAs()
 * @method void setRunAs(?string $runAs)
 * @method string|null getCredentialIdentity()
 * @method void setCredentialIdentity(?string $credentialIdentity)
 * @method string|null getTrigger()
 * @method void setTrigger(?string $trigger)
 * @method string|null getOrganisation()
 * @method void setOrganisation(?string $organisation)
 * @method string|null getError()
 * @method void setError(?string $error)
 * @method DateTime|null getResumeAt()
 * @method void setResumeAt(?DateTime $resumeAt)
 * @method string|null getParentRunUuid()
 * @method void setParentRunUuid(?string $parentRunUuid)
 * @method string|null getCorrelationKey()
 * @method void setCorrelationKey(?string $correlationKey)
 * @method DateTime|null getCreated()
 * @method void setCreated(?DateTime $created)
 * @method DateTime|null getUpdated()
 * @method void setUpdated(?DateTime $updated)
 * @method DateTime|null getFinishedAt()
 * @method void setFinishedAt(?DateTime $finishedAt)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 *
 * @SuppressWarnings(PHPMD.TooManyFields) One property per column of
 * `openregister_flow_runs`. An entity's field count IS its table's column
 * count; "redesigning to keep fields under 15" would mean dropping columns the
 * run needs to be resumable, not simplifying anything.
 */
class FlowRun extends Entity implements JsonSerializable {

	/**
	 * The context key of the steps' resume slots ({@see \OCA\OpenRegister\Service\Flow\FlowResumeState}).
	 */
	public const RESUME_STATE_KEY = 'resumeState';

	/**
	 * The resume slot key of the progress a step that runs in slices keeps.
	 */
	public const PROGRESS_KEY = 'progress';

	/**
	 * Statuses a run can hold.
	 *
	 * `suspended` is the one the engine did not previously have: the run is
	 * mid-graph, waiting for a timer or a child run, and will be resumed. It is
	 * deliberately distinct from `stopped`, which is terminal.
	 */
	public const STATUS_QUEUED = 'queued';

	public const STATUS_RUNNING = 'running';

	public const STATUS_SUSPENDED = 'suspended';

	public const STATUS_COMPLETED = 'completed';

	public const STATUS_STOPPED = 'stopped';

	public const STATUS_DEAD_LETTER = 'dead_letter';

	public const STATUS_FAILED = 'failed';

	/**
	 * Waiting for a person to allow the delegation this run needs.
	 *
	 * DISTINCT FROM `suspended`, on purpose. A suspended run is waiting on a
	 * timer, a child run or a webhook — machinery, which arrives or does not.
	 * This one is waiting on a DECISION BY A NAMED HUMAN, and the difference is
	 * the whole reason it gets its own state: an operator asking "why is this
	 * stuck" must be answered "waiting for X to allow Y to act as them" from the
	 * run itself, not from correlating a run against a grant table nobody thought
	 * to look at.
	 *
	 * Folding it into `suspended` would also put it in front of the resume
	 * sweeps, which resume on a clock. A consent has no `resume_at` — asking
	 * again in five minutes is not how a person decides — so it would land in
	 * the abandoned-signal reaper and be failed as if nobody had answered, while
	 * the prompt was still sitting unread in somebody's inbox.
	 *
	 * @var string
	 */
	public const STATUS_AWAITING_CONSENT = 'awaiting_consent';

	/**
	 * Statuses from which a run will never advance on its own.
	 *
	 * @var array<int, string>
	 */
	public const TERMINAL = [
		self::STATUS_COMPLETED,
		self::STATUS_STOPPED,
		self::STATUS_DEAD_LETTER,
		self::STATUS_FAILED,
	];

	/**
	 * Statuses a run will still advance from — the complement of TERMINAL.
	 *
	 * This is what "currently running" means to a person watching a dashboard.
	 * `running` on its own is nearly useless as a filter: a run holds it only
	 * while a worker pass is executing it, so a poll almost always misses it,
	 * while `queued` and `suspended` are where a live run actually waits.
	 *
	 * @var array<int, string>
	 */
	public const ACTIVE = [
		self::STATUS_QUEUED,
		self::STATUS_RUNNING,
		self::STATUS_SUSPENDED,
		// ACTIVE, not terminal. A parked run is still going to happen — it is
		// waiting on an answer, and one answer releases it. Omitting it here
		// would hide it from every "currently running" surface, which is exactly
		// where somebody would go to find out why their work has not run.
		self::STATUS_AWAITING_CONSENT,
	];

	/**
	 * Public identifier for this run.
	 *
	 * @var string|null
	 */
	protected ?string $uuid = null;

	/**
	 * The flow this run executes.
	 *
	 * @var string|null
	 */
	protected ?string $flowId = null;

	/**
	 * The flow version this run is pinned to.
	 *
	 * 🔴 THIS ALONE DECIDES WHICH GRAPH THE RUN WALKS. The advancer resolves
	 * flow + this number to a version row, and that row to an immutable
	 * definition. It is never re-read from the flow's head and never advanced
	 * to a newer version, because the run's marking, its taken decisions and
	 * its log all belong to the version it started on.
	 *
	 * Nullable at the type level only so the column can exist before the
	 * repair step fills it. A run that can still move and has no version is a
	 * defect, not a supported state — the advancer fails it by name.
	 *
	 * @var integer|null
	 */
	protected ?int $flowVersion = null;

	/**
	 * Current lifecycle status.
	 *
	 * @var string|null
	 */
	protected ?string $status = null;

	/**
	 * The Petri-net marking — which places hold a token.
	 *
	 * @var array|null
	 */
	protected ?array $marking = null;

	/**
	 * The items sitting on each marked place, `place => items`. Written by
	 * the same transaction as the marking so a marking can never name a
	 * place whose items were not written; null for a run that predates the
	 * column, which then seeds from the flat `items` on first read.
	 *
	 * @var array|null
	 */
	protected ?array $placeItems = null;

	/**
	 * Committed firings across ALL streams and passes — the durable input to
	 * the transition ceiling, incremented inside each firing's commit.
	 *
	 * @var int|null
	 */
	protected ?int $firings = 0;

	/**
	 * The item list as it stood when the run last stopped.
	 *
	 * @var array|null
	 */
	protected ?array $items = null;

	/**
	 * Run-level metadata handed to every step.
	 *
	 * @var array|null
	 */
	protected ?array $context = null;

	/**
	 * Append-only per-step trace.
	 *
	 * @var array|null
	 */
	protected ?array $log = null;

	/**
	 * UUID of the object the run is about.
	 *
	 * @var string|null
	 */
	protected ?string $subjectUuid = null;

	/**
	 * The objects this run DECLARES it is working with, by role.
	 *
	 * 🔴 DECLARED, NOT DERIVED. The audit already answers "what did this run
	 * write", and that cannot serve this purpose: a case flow READS a case it
	 * never writes, WRITES a task and a document it does not consider subjects,
	 * and may write one object at three steps for three reasons. The derived
	 * list is too much and too little at once — and decisively it carries no
	 * ROLE, so `attachTo: case` has no name to address.
	 *
	 * 🔑 ON THE RUN ROW, NOT IN A RESUME SLOT. Slots are per node, and a
	 * three-week approval must wake up still knowing what its case is.
	 *
	 * Shape: `{"case": {"uuid": …, "register": …, "schema": …, "recordedAt": …}}`.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	protected ?array $subjects = null;

	/**
	 * Register slug of the subject object.
	 *
	 * @var string|null
	 */
	protected ?string $subjectRegister = null;

	/**
	 * Schema slug of the subject object.
	 *
	 * @var string|null
	 */
	protected ?string $subjectSchema = null;

	/**
	 * The user whose action started this run — PROVENANCE, not authorization.
	 *
	 * Answers "who caused this". It is immutable once written and MUST NOT be
	 * consulted to decide access: see {@see $runAs}, which answers the other
	 * question. Conflating the two is what let a scheduled run execute as
	 * whoever happened to author the flow.
	 *
	 * @var string|null
	 */
	protected ?string $triggeredBy = null;

	/**
	 * The user whose RIGHTS this run executes with — the authorization subject.
	 *
	 * The only value an access decision reads. It differs from
	 * {@see $triggeredBy} whenever the cause is not a person: a scheduled run is
	 * caused by a schedule and acts as the user its trigger node declares.
	 *
	 * Resolved when the run is queued and RE-RESOLVED at every resume, because
	 * rights are a property of the moment work runs, not of the moment it was
	 * requested. A run parked for three weeks must answer to the rights its
	 * subject holds on resumption.
	 *
	 * Never null on a queued run: a dispatch that cannot resolve one is refused
	 * rather than recorded, so the failure names the missing identity once
	 * instead of surfacing as a per-node permission error later.
	 *
	 * @var string|null
	 */
	protected ?string $runAs = null;

	/**
	 * The user whose credentials this run's steps resolve as.
	 *
	 * Separate from `triggeredBy` and `runAs` on purpose: a flow in `owner`
	 * mode LENDS its owner's credential, and only a third field keeps that
	 * attributable after the fact (shared-credentials-and-flows, design D4).
	 * Resolved once, at queue time; null on runs queued before this column.
	 *
	 * @var string|null
	 */
	protected ?string $credentialIdentity = null;

	/**
	 * What started the run (an event id, `manual`, `nc-flow`, `sub-flow`).
	 *
	 * @var string|null
	 */
	protected ?string $trigger = null;

	/**
	 * Owning organisation.
	 *
	 * @var string|null
	 */
	protected ?string $organisation = null;

	/**
	 * Failure message, when the run did not complete.
	 *
	 * @var string|null
	 */
	protected ?string $error = null;

	/**
	 * When a suspended run becomes eligible to resume.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $resumeAt = null;

	/**
	 * The run that started this one, for sub-flows.
	 *
	 * @var string|null
	 */
	protected ?string $parentRunUuid = null;

	/**
	 * The business key an await-signal step is waiting to be told about,
	 * populated at suspension and cleared when the run leaves suspension
	 * (flow-approval-consolidation design D-7). Indexed, so a signal
	 * addressed by key resolves without a JSON scan.
	 *
	 * @var string|null
	 */
	protected ?string $correlationKey = null;

	/**
	 * Creation timestamp.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $created = null;

	/**
	 * Last-modified timestamp.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $updated = null;

	/**
	 * When the run reached a terminal status; stored once, null for a run that finished before the column existed.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $finishedAt = null;

	/**
	 * Constructor: declare field types so the mapper hydrates them correctly.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowRunFieldTypes is the entity's own column-type table, split out of
	 *                                       this class; Nextcloud builds entities with `new`, so nothing can be injected.
	 */
	public function __construct() {
		foreach (FlowRunFieldTypes::types() as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}
	}//end __construct()

	/**
	 * Set a field; the place items keep equal large values once, however they arrived.
	 *
	 * Reading the row decodes `placeItems` from JSON, which would give every item
	 * its own copy of a record an explode step kept for all of them. The stored
	 * column holds such a value once ({@see FlowRunSharedValues::packed()}); a
	 * string from the row is unpacked here.
	 *
	 * @param string $name The field.
	 * @param array  $args The value, first.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	#[\Override]
	protected function setter(string $name, array $args): void {
		parent::setter(name: $name, args: $args);
		if ($name !== 'placeItems' || is_array($this->placeItems) === false) {
			return;
		}

		$values = new FlowRunSharedValues();
		$placeItems = $this->placeItems;
		if (is_string($args[0] ?? null) === true) {
			$placeItems = $values->unpacked(placeItems: $placeItems);
		}

		$this->placeItems = $values->shared(placeItems: $placeItems);
	}//end setter()

	/**
	 * Whether this run has finished for good.
	 *
	 * @return boolean True when no further progress is possible.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function isTerminal(): bool {
		return in_array($this->status, self::TERMINAL, true);
	}//end isTerminal()

	/**
	 * How many item writes failed in this run, over every write step (sub-flows included).
	 *
	 * A run can complete while some of its writes failed; a consumer that advances
	 * an incremental cursor on completion must hold it back when this is above zero.
	 *
	 * @return integer The number of failed writes.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function failedWrites(): int {
		$summary = (new FlowRunOutcomeSummary())->summarize(log: ($this->log ?? []));

		return (int)($summary['outcomes'][FlowWriteOutcomes::FAILED] ?? 0);
	}//end failedWrites()

	/**
	 * Whether this run's unresolved subject should fall back to its payload
	 * snapshot instead of being treated as a resolution failure.
	 *
	 * Restricted to the `object.deleted` trigger: it is the one lifecycle
	 * event whose subject can never be re-resolved by design, since the
	 * object is already gone by the time any run reaches it. Every other
	 * trigger's unresolved subject is a genuine resolution failure — a
	 * sub-flow fan-out child queued against an object that is deleted before
	 * the queued run executes, for instance, must still fail rather than
	 * silently continue on stale data. {@see
	 * \OCA\OpenRegister\Service\Flow\FlowRunAdvancer} and {@see
	 * \OCA\OpenRegister\Service\Flow\FlowTriggerService} both gate their
	 * fallback on this one predicate so the two cannot drift.
	 *
	 * Checks for the `payload` key's presence rather than a non-empty value:
	 * once scoped to `object.deleted`, a key that is merely present but
	 * technically empty is still a deliberate snapshot from
	 * {@see \OCA\OpenRegister\Listener\FlowTriggerListener}, not an absent one.
	 *
	 * @return boolean True when this run's trigger is `object.deleted` and its
	 *                  context carries a payload snapshot.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function hasDeletedSubjectSnapshot(): bool {
		if ($this->trigger !== 'object.deleted') {
			return false;
		}

		return array_key_exists('payload', (array)($this->context ?? []));
	}//end hasDeletedSubjectSnapshot()

	/**
	 * How this run ended, as a reader should take it.
	 *
	 * `stopped` covers two ends: a clean End step, which is how a well-formed
	 * flow finishes, and an oversight check closing the gate. The stop's log
	 * entry tells them apart: a check names itself in `checkId`. A clean End
	 * reads as `completed`; every other run reads as its status.
	 *
	 * @return string The outcome, from the status vocabulary.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-says-how-it-ended
	 */
	public function getOutcome(): string {
		$status = (string)$this->status;
		if ($status !== self::STATUS_STOPPED) {
			return $status;
		}

		$stops = array_filter(
			($this->log ?? []),
			static fn (mixed $entry): bool => (($entry['status'] ?? '') === self::STATUS_STOPPED)
		);
		$vetoes = array_filter($stops, static fn (array $entry): bool => empty($entry['checkId']) === false);
		if ($stops === [] || $vetoes !== []) {
			return $status;
		}

		return self::STATUS_COMPLETED;
	}//end getOutcome()

	/**
	 * Serialise for a run LIST: everything but the working state, with how it ended.
	 *
	 * `marking`, `placeItems`, `items`, `context` and `log` are left out: a list
	 * row shows none of them, and the log alone holds megabytes per run. The run
	 * itself (`GET /api/flow-runs/{uuid}`) still serves them whole.
	 *
	 * @param string|null $outcome How the run ended, read without its log
	 *                             ({@see FlowRunMapperInterface::outcomeOf()}); null means {@see getOutcome()}.
	 *
	 * @return array<string, mixed> The run as plain data.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function jsonSerializeSummary(?string $outcome=null): array {
		$data = array_diff_key(
			$this->jsonSerialize(),
			// `mode` and `summary` are read from the context and the log, which a listing does not load.
			array_flip(['marking', 'placeItems', 'items', 'context', 'log', 'mode', 'summary'])
		);
		$data['outcome'] = ($outcome ?? $this->getOutcome());

		return $data;
	}//end jsonSerializeSummary()

	/**
	 * Serialise for the API.
	 *
	 * @return array<string, mixed> The run as plain data.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	#[\Override]
	public function jsonSerialize(): array {
		$typed = new TypedFieldsJson();
		$json = array_merge(
			$typed->serialise(fieldTypes: $this->getFieldTypes(), values: get_object_vars($this)),
			$this->defaultedJson()
		);

		return $typed->inserted(json: $json, entriesAfter: ['status' => ['outcome' => $this->getOutcome()]]);
	}//end jsonSerialize()

	/**
	 * The serialised fields that never go out as null, each in its fixed shape.
	 *
	 * `mode` says whether the run executed or was a dry run, and `summary` rolls
	 * the step outcomes of the log up, in total and per step.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-run-rolls-up-the-outcomes-of-its-steps-req-fesr-020
	 *
	 * @return array<string, mixed> The defaulted fields.
	 */
	private function defaultedJson(): array {
		return [
			'marking' => ($this->marking ?? []),
			'firings' => (int)($this->firings ?? 0),
			'items' => ($this->items ?? []),
			'context' => ($this->context ?? []),
			'log' => ($this->log ?? []),
			// 🔴 AN OBJECT, NEVER AN EMPTY ARRAY. `json_encode` turns an empty
			// PHP array into `[]`, so a run that declared nothing served a JSON
			// ARRAY where every populated run serves a MAP — and a typed client
			// cannot read both. Casting keeps the shape one thing: `{}` when
			// nothing is declared, `{"case": …}` when something is. Measured in
			// CI, where the Newman collection read `[]` and could not tell an
			// empty set from a wrong type.
			'subjects' => (object)($this->subjects ?? []),
			'mode' => (new FlowRunMode())->of(context: $this->context),
			'summary' => (new FlowRunOutcomeSummary())->summarize(log: ($this->log ?? [])),
		];
	}//end defaultedJson()
}//end class
