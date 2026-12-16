<?php

/**
 * The flow surface apps consume.
 *
 * This is to flows what `ObjectService` is to objects: the one entry point an
 * app uses, so no app needs its own flow service, controller or store (ADR-022).
 * Every method here is REQUEST-facing and organisation-scoped. Engine-internal
 * resolution — the queue worker loading a flow it was handed the id of, the
 * trigger matcher listing candidates — goes through `FlowMapper` directly,
 * because those paths run with no session and must not be forced through a
 * scoping check they can never satisfy.
 *
 * Keeping the two apart is deliberate: a single service that took an "internal"
 * flag would make the guard opt-out, and an opt-out guard is one forgotten
 * argument away from being no guard.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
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

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Db\Flow\FlowShares;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Exception\FlowRunRefused;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;
use InvalidArgumentException;
use RuntimeException;

/**
 * Reads, writes and runs flows on behalf of a request.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The service is the single seam
 * between the flow API and the five stores a flow touches — flows, runs, steps,
 * state and the resolvers — plus the advancer that executes one. Splitting it to
 * satisfy the count would only move the same collaborators behind a facade that
 * itself depends on all of them.
 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Every constructor parameter is
 * an injected collaborator; Nextcloud's container wires them by type.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) delete() and deleteStored() are
 * one cascade with and without the caller check; an example set removing the
 * flow it wrote has no caller to check. Moving the cascade out would split one
 * flow's delete over two classes.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class FlowService implements FlowServiceInterface {
	/**
	 * The app id a flow is attributed to when the caller names none.
	 *
	 * @var string
	 */
	private const DEFAULT_APP = 'openregister';

	/**
	 * The webhook secrets the last save generated, handed out once.
	 *
	 * @var array<string, array{address: string, secret: string}>
	 */
	private array $issuedWebhookSecrets = [];

	/**
	 * The client-editable string fields and their setters, in apply order.
	 *
	 * Part of the allowlist that IS the security boundary — see
	 * {@see applyEditableFields()}.
	 *
	 * @var array<string, string>
	 */
	private const EDITABLE_STRING_FIELDS = [
		'name' => 'setName',
		'description' => 'setDescription',
		'trigger' => 'setTrigger',
		'triggerRegister' => 'setTriggerRegister',
		'triggerSchema' => 'setTriggerSchema',
		'cron' => 'setCron',
		'executionMode' => 'setExecutionMode',
		'notes' => 'setNotes',
		'comment' => 'setComment',
		'applicationSlug' => 'setApplicationSlug',
	];

	/**
	 * The client-editable array fields and their setters, in apply order.
	 *
	 * @var array<string, string>
	 */
	private const EDITABLE_ARRAY_FIELDS = [
		'nodes' => 'setNodes',
		'edges' => 'setEdges',
		'limits' => 'setLimits',
	];

	/**
	 * Constructor.
	 *
	 * @param FlowDefinitionStore $definitions The flow table and the trigger index derived from its nodes.
	 * @param FlowRunDispatch $dispatch The run queue and executor, the inline advancer and the run authorization.
	 * @param FlowDeletionSweep $sweep The runs, step rows and carried state a deleted flow takes with it.
	 * @param FlowServicePlatform $platform The acting user, the log and the lazy service lookup.
	 */
	public function __construct(
		private readonly FlowDefinitionStore $definitions,
		private readonly FlowRunDispatch $dispatch,
		private readonly FlowDeletionSweep $sweep,
		private readonly FlowServicePlatform $platform,
	) {
	}//end __construct()

	/**
	 * Who is asking, and which flows are theirs.
	 *
	 * Stateless: every answer is read from the session and the flow table at
	 * the moment it is asked, so a fresh reader per question answers the same.
	 *
	 * @return FlowCaller
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function caller(): FlowCaller {
		return new FlowCaller(mapper: $this->definitions->mapper, platform: $this->platform);
	}//end caller()

	/**
	 * List the caller's flows, newest first.
	 *
	 * @param string|null $app Restrict to one owning app id.
	 * @param string|null $applicationSlug Restrict to one OpenBuild virtual-app slug.
	 * @param boolean|null $enabled Restrict to enabled or disabled flows.
	 * @param integer $limit Page size.
	 * @param integer $offset Page offset.
	 *
	 * @return array<int, Flow> The flows visible to the caller.
	 *
	 * Kept for its callers (FlowController, other apps); delegates to listFlows().
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function findAll(?string $app=null, ?string $applicationSlug=null, ?bool $enabled=null, int $limit=100, int $offset=0): array {
		$filters = ['app' => $app, 'applicationSlug' => $applicationSlug, 'enabled' => $enabled];
		return $this->listFlows(query: new ListQuery(limit: $limit, offset: $offset, filters: $filters));
	}//end findAll()

	/**
	 * List the caller's flows in their active organisation, newest first.
	 *
	 * @param ListQuery $query The page, and the `app`, `applicationSlug` and `enabled` filters (each null for any).
	 *
	 * @return array<int, Flow> The flows visible to the caller.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function listFlows(ListQuery $query): array {
		$organisation = $this->caller()->activeOrganisation();
		if ($organisation === null) {
			// No resolvable tenant means no flows, never every tenant's flows.
			return [];
		}

		return $this->definitions->mapper->findAllFlows(
			selection: $this->listSelection(filters: $query->filters, organisation: $organisation),
			query: new ListQuery(limit: $query->limit, offset: ($query->offset ?? 0))
		);
	}//end listFlows()

	/**
	 * The selection a listing reads: the filters, the tenant and the caller as viewer.
	 *
	 * @param array<string, mixed> $filters      The `app`, `applicationSlug` and `enabled` filters (each null for any).
	 * @param string               $organisation The caller's active organisation.
	 *
	 * @return FlowSelection The selection.
	 */
	private function listSelection(array $filters, string $organisation): FlowSelection {
		return new FlowSelection(
			app: $filters['app'] ?? null,
			applicationSlug: $filters['applicationSlug'] ?? null,
			organisation: $organisation,
			enabled: $filters['enabled'] ?? null,
			viewer: $this->runAuthorization()->viewer()
		);
	}//end listSelection()

	/**
	 * Count the flows visible to the caller.
	 *
	 * @param string|null $app Restrict to one owning app id.
	 * @param string|null $applicationSlug Restrict to one OpenBuild virtual-app slug.
	 *
	 * @return integer The number of matching flows.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function count(?string $app = null, ?string $applicationSlug = null): int {
		$organisation = $this->caller()->activeOrganisation();
		if ($organisation === null) {
			return 0;
		}

		$selection = new FlowSelection(
			app: $app,
			applicationSlug: $applicationSlug,
			organisation: $organisation,
			viewer: $this->runAuthorization()->viewer()
		);
		return $this->definitions->mapper->countFlows(selection: $selection);
	}//end count()

	/**
	 * Load one flow the caller is allowed to see.
	 *
	 * A flow the caller may not see raises the SAME exception as a flow that
	 * does not exist. Distinguishing them would turn every read into an oracle
	 * for enumerating other tenants' flow ids.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow The flow.
	 *
	 * @throws DoesNotExistException When no such flow exists, or it is not the caller's.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function find(string $uuid): Flow {
		$flow = $this->definitions->mapper->findByUuid($uuid);

		if ($flow->belongsTo($this->caller()->activeOrganisation()) === false) {
			throw new DoesNotExistException('No such flow');
		}

		// Owner, a share, or an administrator (shared-credentials-and-flows,
		// group 6). Same exception again: an unshared flow is not an oracle.
		$viewer = $this->runAuthorization()->viewer();
		if ($viewer !== null && $viewer->sees(flow: $flow) === false) {
			throw new DoesNotExistException('No such flow');
		}

		return $flow;
	}//end find()

	/**
	 * Replace who a flow is shared with. Owner or administrator only (design D8).
	 *
	 * REPLACE rather than add/remove, like the credential shares: one
	 * idempotent write, and revoking is a PUT without that principal.
	 *
	 * @param string $uuid    The flow uuid.
	 * @param mixed  $entries The new share list as sent.
	 *
	 * @return Flow The stored flow.
	 *
	 * @throws DoesNotExistException When the caller cannot see the flow.
	 * @throws FlowEditRefused When the caller sees it but does not own it.
	 * @throws \InvalidArgumentException When the list or an entry is malformed.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	#[\Override]
	public function updateShares(string $uuid, mixed $entries): Flow {
		$flow = $this->find(uuid: $uuid);
		$this->assertEditable(flow: $flow);

		$flow->applyShares(FlowShares::normalise(entries: $entries));
		$flow->setUpdated(new DateTime());

		return $this->definitions->mapper->update($flow);
	}//end updateShares()

	/**
	 * Replace the author's pinned step output on the flow's draft.
	 *
	 * The body is a map of step (node) id to the item list that step stands
	 * for in a dry run. An empty map or null clears every pin. A key that names
	 * no step of the flow, a value that is not a list or a record, or a map
	 * over {@see FlowDraftPins::MAX_BYTES} refuses the whole write rather than
	 * storing part of it. Pins never reach a live run: only the dry run reads
	 * them.
	 *
	 * @param string $uuid The flow uuid.
	 * @param mixed  $pins The new pin map as sent.
	 *
	 * @return Flow The stored flow.
	 *
	 * @throws DoesNotExistException When the caller cannot see the flow.
	 * @throws FlowEditRefused When the caller sees it but may not edit it.
	 * @throws \InvalidArgumentException When the map or an entry is malformed.
	 *
	 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
	 */
	#[\Override]
	public function updatePins(string $uuid, mixed $pins): Flow {
		$flow = $this->find(uuid: $uuid);
		$this->assertEditable(flow: $flow);

		$flow->setPins(FlowDraftPins::normalise(pins: $pins, nodes: ($flow->getNodes() ?? [])));
		$flow->setUpdated(new DateTime());

		return $this->definitions->mapper->update($flow);
	}//end updatePins()

	/**
	 * The flows shared with the caller, not their own, newest first.
	 *
	 * Organisation scoping still applies, so a share never crosses a tenant.
	 *
	 * @param ListQuery $query The page.
	 *
	 * @return array<int, Flow>
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	#[\Override]
	public function sharedWithCaller(ListQuery $query): array {
		$organisation = $this->caller()->activeOrganisation();
		$viewer       = ($this->runAuthorization()->viewer() ?? $this->adminAsViewer());
		if ($organisation === null || $viewer === null) {
			return [];
		}

		return $this->definitions->mapper->findAllFlows(
			selection: new FlowSelection(organisation: $organisation, viewer: $viewer, sharedOnly: true),
			query: new ListQuery(limit: $query->limit, offset: ($query->offset ?? 0))
		);
	}//end sharedWithCaller()

	/**
	 * An administrator's own viewer, for "shared with me", where seeing everything is not the question.
	 *
	 * @return FlowViewer|null Null without a session.
	 */
	private function adminAsViewer(): ?FlowViewer {
		$uid = $this->caller()->actingUser();
		if ($uid === null || $uid === '') {
			return null;
		}

		return new FlowViewer(uid: $uid, groupIds: $this->sessionGroupIds(), seesUnowned: false);
	}//end adminAsViewer()

	/**
	 * The groups of the signed-in user, none without a session or when they cannot be read.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function sessionGroupIds(): array {
		$user = $this->platform->userSession->getUser();
		if ($user === null) {
			return [];
		}

		try {
			return $this->platform->container->get(FlowAccess::class)->groupIdsOf(user: $user);
		} catch (\Throwable $e) {
			return [];
		}
	}//end sessionGroupIds()

	/**
	 * Refuse unless the caller may change this flow: owner or administrator.
	 *
	 * A share grants read or run, never edit (shared-credentials-and-flows,
	 * design D4 and D8), so a recipient who can open the flow cannot save,
	 * delete, publish or re-share it, nor switch its `credentialIdentity`.
	 *
	 * @param Flow $flow The flow, already found (so visible).
	 *
	 * @return void
	 *
	 * @throws FlowEditRefused When the caller may not change it.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	#[\Override]
	public function assertEditable(Flow $flow): void {
		$viewer = $this->runAuthorization()->viewer();
		if ($viewer !== null && $viewer->mayEdit(flow: $flow) === false) {
			throw new FlowEditRefused();
		}
	}//end assertEditable()

	/**
	 * The run decision, which also answers who may see a flow.
	 *
	 * @return FlowRunAuthorization
	 */
	private function runAuthorization(): FlowRunAuthorization {
		return ($this->dispatch->runAuthorization ?? new FlowRunAuthorization());
	}//end runAuthorization()

	/**
	 * Refuse unless this caller may run THIS flow.
	 *
	 * 🔴 THE CONTROL LIVES HERE BECAUSE THIS IS WHERE THE FLOW IS READ. The
	 * `scope: private` declared on the `flow` schema governs the object store,
	 * which `MigrateRegisterFlowsToTable` drained precisely because nothing
	 * reads it — so a reader of that declaration believed a run answered to the
	 * flow's owner while it answered to `flow.run`, seeded `@authenticated`,
	 * plus an organisation. Put the decision beside `find()` and a run path that
	 * forgets to ask is one that also forgot to resolve the flow, which none of
	 * them can do.
	 *
	 * @param Flow $flow The flow being run.
	 *
	 * @return void
	 *
	 * @throws FlowRunRefused When the caller may not run it.
	 *
	 * @spec openspec/changes/flow-runs-honour-their-declaration/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function assertRunnable(Flow $flow): void {
		$authorization = $this->runAuthorization();

		$verdict = $authorization->verdictFor(flow: $flow);
		if ($verdict === FlowRunAuthorization::ALLOWED) {
			return;
		}

		throw new FlowRunRefused(
			verdict: $verdict,
			message: $authorization->messageFor(verdict: $verdict)
		);
	}//end assertRunnable()

	/**
	 * Make the CALLING user the flow's owner — the adoption seam.
	 *
	 * An imported flow deliberately arrives `enabled=false, owner=null`
	 * ({@see \OCA\OpenRegister\Listener\SchemaFlowImportListener}): a schema
	 * save is not a person volunteering to run a graph, and
	 * `Flow::canDispatch()` fails closed on the missing owner. That design is
	 * right — but until this method existed it had no counterpart: `owner` is
	 * not among `applyEditableFields()`'s allowlist (correctly, so a payload
	 * cannot hand a flow to an arbitrary uid), no occ command sets it, and the
	 * only route from "shipped" to "runnable" on a live instance was raw SQL.
	 * "Inert until somebody makes it theirs" needs a deliberate act to exist.
	 *
	 * The owner is ALWAYS the caller, never a uid from a request body —
	 * adoption is a volunteering, and volunteering somebody else defeats the
	 * reason ownership exists. A flow already owned by another user is refused
	 * rather than taken over: a silent takeover would re-point whose identity
	 * existing subscriptions run as, which is the exact move the import path
	 * refuses on upgrade. Adopting a flow one already owns is idempotent.
	 *
	 * Enabling stays SEPARATE, deliberately: publishing answers "which graph",
	 * adoption answers "whose identity", enabling answers "may it run" — and
	 * collapsing the last two would make viewing a shipped flow's checkbox a
	 * consent to run it.
	 *
	 * The adoption is audited out loud (who, which flow, when) at info level:
	 * an ownership change is the fact an operator reads back after a run did
	 * something surprising.
	 *
	 * @param Flow $flow The flow to adopt — already loaded through `find()`,
	 *                   so the organisation guard has been applied.
	 *
	 * @return Flow The stored flow, now owned by the caller.
	 *
	 * @throws FlowAdoptionRefused When there is no acting user, or the flow
	 *                             already belongs to someone else.
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function adopt(Flow $flow): Flow {
		$uid = $this->caller()->actingUser();
		if ($uid === null) {
			throw new FlowAdoptionRefused(
				reason: FlowAdoptionRefused::REASON_NO_ACTING_USER,
				message: 'Adopting a flow makes YOU its owner, so it needs a signed-in user.'
			);
		}

		if ($this->alreadyAdoptedBy(flow: $flow, uid: $uid) === true) {
			return $flow;
		}

		$flow->setOwner($uid);
		$flow->setUpdated(new DateTime());
		$stored = $this->definitions->mapper->update($flow);
		$this->logAdoption(stored: $stored, uid: $uid);

		return $stored;
	}//end adopt()

	/**
	 * Whether the flow already belongs to this user; refused when it belongs to someone else.
	 *
	 * @param Flow   $flow The flow to adopt.
	 * @param string $uid  The adopting user.
	 *
	 * @return bool True when it is already theirs, false when it has no owner.
	 *
	 * @throws FlowAdoptionRefused When another user owns it.
	 */
	private function alreadyAdoptedBy(Flow $flow, string $uid): bool {
		$current = trim((string)($flow->getOwner() ?? ''));
		if ($current === '' || $current === $uid) {
			return $current === $uid;
		}

		throw new FlowAdoptionRefused(
			reason: FlowAdoptionRefused::REASON_ALREADY_OWNED,
			message: sprintf('This flow already belongs to "%s". Adoption is not a takeover.', $current)
		);
	}//end alreadyAdoptedBy()

	/**
	 * Audit an adoption out loud: who, which flow.
	 *
	 * @param Flow   $stored The adopted flow as stored.
	 * @param string $uid    The new owner.
	 *
	 * @return void
	 */
	private function logAdoption(Flow $stored, string $uid): void {
		$this->platform->logger->info(
			message: '[FlowService] Flow "' . (string)$stored->getUuid() . '" ("' . (string)$stored->getName()
				. '", app "' . (string)$stored->getApp() . '") was ADOPTED by "' . $uid
				. '": it now has an owner and will dispatch once enabled.',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => (string)$stored->getUuid(),
				'adoptedBy' => $uid,
				'previousOwner' => null,
			]
		);
	}//end logAdoption()

	/**
	 * Create or update a flow.
	 *
	 * `owner` and `organisation` are SERVER-STAMPED on create and never taken
	 * from the payload. They are ownership of the DEFINITION — who may edit this
	 * flow and which tenant it belongs to — and accepting a client-supplied one
	 * would let an author hand their flow to another tenant, or claim another
	 * user's. For the same reason an update carries the stored owner forward
	 * rather than re-reading it from the request.
	 *
	 * 🔴 Owner is NOT the identity a triggered run executes as. It was, and
	 * ADR-099 removed that: whose rights a run uses now comes from its TRIGGER
	 * node, because authoring a flow is not consent to unattended execution as
	 * the author. Do not restore the old reading — it is the reason a scheduled
	 * run could act as somebody who never asked.
	 *
	 * A CREATE is refused outright when either cannot be resolved. See
	 * flowToSave(): a flow with no organisation belongs to nobody and can never
	 * be listed, found, edited or run again, so accepting the write only buys a
	 * silent orphan.
	 *
	 * Trigger nodes are validated here, before the write — see
	 * {@see FlowTriggerValidator}. Connectivity still only WARNS, per `flow-engine`.
	 *
	 * @param array<string, mixed> $data The flow's fields.
	 * @param string|null $uuid The flow to update, or null to create.
	 *
	 * @return Flow The stored flow.
	 *
	 * @throws DoesNotExistException When updating a flow that is not the caller's,
	 *                               or creating one with no owner / organisation.
	 * @throws \InvalidArgumentException When a trigger node rejects its own config.
	 * @throws FlowLifecycleRefused When the definition changes and the head is not a draft.
	 * @throws FlowEditRefused When the caller sees the flow through a share but does not own it.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function save(array $data, ?string $uuid = null): Flow {
		$flow = $this->flowToSave(data: $data, uuid: $uuid);

		// 🔴 THE GRAPH BEFORE THE WRITE, captured while the entity still holds
		// what is stored. `applyEditableFields()` mutates it in place, so
		// reading afterwards would compare the incoming graph with itself and
		// the refusal would never fire.
		$before = $this->stateBeforeEdit(flow: $flow, uuid: $uuid);

		$this->applyEditableFields(flow: $flow, data: $data);
		(new FlowTriggerValidator($this->platform->container, $this->platform->logger))->validate(flow: $flow);
		// Incoming-webhook triggers (flow-calendar-and-webhook-triggers): a
		// token on every node, nothing secret in the document, and the
		// rotation asks taken off before the graph is compared.
		$webhooks = $this->webhookSecrets();
		$rotate = ($webhooks?->stamp(flow: $flow) ?? []);

		$this->guardChange(flow: $flow, before: $before);

		$flow->setUpdated(new DateTime());

		$stored = $this->persistFlow(flow: $flow, uuid: $uuid);
		$this->issuedWebhookSecrets = ($webhooks?->provision(flow: $stored, rotate: $rotate) ?? []);

		// 🔑 THE TRIGGER SET FOLLOWS THE PUBLISHED VERSION, NOT THE HEAD. This
		// used to re-derive from whatever was just saved, which under
		// versioning would subscribe a DRAFT's trigger nodes and unsubscribe
		// the published version's — the opposite of both rules. Deriving from
		// the published version is also what keeps an `enabled` toggle working
		// while a draft is open.
		$this->definitions->triggerIndex->reindex(flow: $stored);

		return $stored;
	}//end save()

	/**
	 * What an edit is compared with: the stored graph's signature, and the stored document on an update.
	 *
	 * @param Flow        $flow The flow as loaded, before any field is applied.
	 * @param string|null $uuid The flow uuid, or null on create.
	 *
	 * @return array{graph: string, document: array<string, mixed>|null} The state before the edit.
	 */
	private function stateBeforeEdit(Flow $flow, ?string $uuid): array {
		$document = null;
		if (($uuid ?? '') !== '') {
			$document = self::documentOf(flow: $flow);
		}

		return ['graph' => $this->graphSignature(flow: $flow), 'document' => $document];
	}//end stateBeforeEdit()

	/**
	 * Refuse a definition change the lifecycle or the caller's rights do not allow.
	 *
	 * @param Flow                                                      $flow   The flow with the edit applied.
	 * @param array{graph: string, document: array<string, mixed>|null} $before The state before the edit.
	 *
	 * @return void
	 *
	 * @throws FlowLifecycleRefused When the definition changes and the head is not a draft.
	 */
	private function guardChange(Flow $flow, array $before): void {
		$graphChanged = ($this->graphSignature(flow: $flow) !== $before['graph']);

		// A published version is immutable. Only a DEFINITION change is
		// refused, deliberately: renaming a flow, editing its description or
		// switching it off are not changes to the process, and refusing them
		// would make a published flow unmanageable rather than merely
		// uneditable.
		if ($graphChanged === true) {
			(new FlowLifecycleGuard(
				$this->platform->container->get(FlowNodePreflight::class),
				$this->platform->logger
			))->refuseEditUnlessDraft(
				flowId: (string)$flow->getUuid(),
				state: $flow->getLifecycleStatus()
			);
		}

		// A step that needs a right (send-email first of all) is put in a flow
		// only by someone who holds it. FlowController checks before it calls
		// here; this covers every other caller (the MCP tool among them). A
		// metadata edit (name, enabled) is not authoring and passes.
		if ($before['document'] === null || $graphChanged === true) {
			$this->assertCallerMayAuthor(document: self::documentOf(flow: $flow), stored: $before['document']);
		}
	}//end guardChange()

	/**
	 * The webhook address and secret store, or null where the container has none
	 * (several tests build this service by hand). Without it a webhook node gets
	 * no address, so it cannot be called: it fails closed.
	 *
	 * @return FlowWebhookSecrets|null
	 */
	private function webhookSecrets(): ?FlowWebhookSecrets {
		try {
			$secrets = $this->platform->container->get(FlowWebhookSecrets::class);
		} catch (Throwable $e) {
			return null;
		}

		if ($secrets instanceof FlowWebhookSecrets) {
			return $secrets;
		}

		return null;
	}//end webhookSecrets()

	/**
	 * Refuse unless the caller may author every step of the new and the stored document.
	 *
	 * Also the check for flow writes outside save() (a federated bundle install).
	 * Where the container has no node-rights guard (several tests build this
	 * service by hand) a document with steps cannot be judged, so it is refused.
	 *
	 * @param array<string, mixed>      $document The document being stored (`nodes`, `edges`).
	 * @param array<string, mixed>|null $stored   The stored document being changed, or null.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the caller lacks.
	 * @throws RuntimeException When there is no guard to judge a document with steps.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	#[\Override]
	public function assertCallerMayAuthor(array $document, ?array $stored=null): void {
		try {
			$guard = $this->platform->container->get(FlowNodeRightsGuardInterface::class);
		} catch (Throwable $e) {
			$guard = null;
		}

		if ($guard instanceof FlowNodeRightsGuardInterface) {
			$guard->assertCallerMayAuthor(document: $document, stored: $stored);
			return;
		}

		if (self::hasSteps(document: $document) === true || self::hasSteps(document: ($stored ?? [])) === true) {
			throw new RuntimeException('The steps of this flow cannot be checked against the node rights; refusing to store it.');
		}
	}//end assertCallerMayAuthor()

	/**
	 * A flow's graph as a document.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{nodes: array, edges: array}
	 */
	private static function documentOf(Flow $flow): array {
		return ['nodes' => ($flow->getNodes() ?? []), 'edges' => ($flow->getEdges() ?? [])];
	}//end documentOf()

	/**
	 * Whether a document holds any typed step, on its nodes or its edges.
	 *
	 * @param array<string, mixed> $document The document.
	 *
	 * @return bool
	 */
	private static function hasSteps(array $document): bool {
		foreach (['nodes', 'edges'] as $list) {
			foreach ((array)($document[$list] ?? []) as $entry) {
				if (is_array($entry) === true && trim((string)($entry['type'] ?? '')) !== '') {
					return true;
				}
			}
		}

		return false;
	}//end hasSteps()

	/**
	 * The webhook secrets the last save generated, by node id; a second call answers none.
	 *
	 * @return array<string, array{address: string, secret: string}>
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#scenario-the-secret-is-shown-once-and-can-be-rotated
	 */
	#[\Override]
	public function issuedWebhookSecrets(): array {
		$issued = $this->issuedWebhookSecrets;
		$this->issuedWebhookSecrets = [];

		return $issued;
	}//end issuedWebhookSecrets()

	/**
	 * A value that changes exactly when the flow's definition changes.
	 *
	 * Compared, not stored. Only the four keys that make up the graph are
	 * included — the same four `FlowDefinitionPin` pins — so that metadata
	 * edits do not read as definition edits.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return string The signature.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	private function graphSignature(Flow $flow): string {
		return (string)json_encode([
			'nodes' => ($flow->getNodes() ?? []),
			'edges' => ($flow->getEdges() ?? []),
			'limits' => ($flow->getLimits() ?? []),
			'executionMode' => (string)($flow->getExecutionMode() ?? Flow::MODE_ASYNC),
		]);
	}//end graphSignature()



	/**
	 * Insert a new flow, or update the existing one.
	 *
	 * Extracted from `save()` so the create/update branch is expressed as two
	 * returns rather than an if/else — the `ElseExpression` rule is on in
	 * phpmd.xml, and the alternatives were worse: assigning in both arms of an
	 * `if`/`if` leaves `$stored` possibly-undefined for Psalm and PHPStan, and a
	 * ternary trips the `Inline IF statements are not allowed` sniff in
	 * phpcs.xml. It takes the uuid rather than a boolean so it does not
	 * introduce a `BooleanArgumentFlag` finding in place of the one it removes.
	 *
	 * @param Flow $flow The flow to write.
	 * @param string|null $uuid The flow being updated, or null/empty to create.
	 *
	 * @return Flow The stored flow, as the mapper returned it.
	 */
	private function persistFlow(Flow $flow, ?string $uuid): Flow {
		if (($uuid ?? '') === '') {
			return $this->definitions->mapper->insert($flow);
		}

		return $this->definitions->mapper->update($flow);
	}//end persistFlow()

	/**
	 * The flow a save() will write to: a fresh one, or the caller's existing one.
	 *
	 * `owner` and `organisation` are stamped from the server here and are not in
	 * `applyEditableFields`'s allowlist, so a create cannot claim another user's
	 * identity by putting `owner` in the payload.
	 *
	 * @param array<string, mixed> $data The incoming fields.
	 * @param string|null $uuid The flow uuid, or null to create.
	 *
	 * @return Flow The flow to apply fields to.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function flowToSave(array $data, ?string $uuid): Flow {
		if (($uuid ?? '') !== '') {
			// Goes through find(), so an update to a flow the caller cannot see
			// is refused with the same "no such flow" as a missing one; one they
			// can see through a share is refused as not theirs.
			$flow = $this->find(uuid: $uuid);
			$this->assertEditable(flow: $flow);

			return $flow;
		}

		return $this->newFlowFor(app: (string)($data['app'] ?? self::DEFAULT_APP));
	}//end flowToSave()

	/**
	 * A fresh flow stamped with the caller as owner and their active organisation.
	 *
	 * @param string $app The owning app id.
	 *
	 * @return Flow The new, unsaved flow.
	 *
	 * @throws DoesNotExistException When the caller has no owner or organisation.
	 */
	private function newFlowFor(string $app): Flow {
		['owner' => $owner, 'organisation' => $organisation] = $this->caller()->ownership();

		// REFUSE rather than stamp nulls. `Flow::belongsTo()` is fail-closed on
		// both sides, so a flow with no organisation belongs to nobody: it does
		// not appear in index(), find() refuses it, and it can never be run or
		// edited again. Accepting the write produced a permanent orphan and
		// reported success — the caller had no way to tell that from a flow
		// that saved. index() and count() already refuse a null organisation;
		// this is the same rule on the write side, where it costs more.
		//
		// It also holds the invariant the run side depends on: a flow is where
		// a scheduled or event-fired run gets its identity from, so a flow
		// without one makes every run it fires unattributable.
		if ($owner === null || $organisation === null) {
			throw new DoesNotExistException(
				'A flow needs a signed-in owner and an active organisation; refusing to create one that belongs to nobody.'
			);
		}

		$flow = new Flow();
		$flow->setUuid($this->newUuid());
		$flow->setCreated(new DateTime());
		$flow->setApp($app);
		$flow->setOwner($owner);
		$flow->setOrganisation($organisation);

		return $flow;
	}//end newFlowFor()

	/**
	 * Copy the client-editable fields onto a flow.
	 *
	 * The allowlist IS the security boundary: `owner`, `organisation`, `uuid`
	 * and the timestamps are deliberately absent, so no payload can reach them.
	 * Only keys actually present are touched, so a partial update does not null
	 * the fields it omitted.
	 *
	 * @param Flow $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function applyEditableFields(Flow $flow, array $data): void {
		$data = self::withNormalisedComment(data: $data);

		self::applyStringFields(flow: $flow, data: $data);
		self::applyArrayFields(flow: $flow, data: $data);

		if (array_key_exists('enabled', $data) === true) {
			$flow->setEnabled((bool)$data['enabled']);
		}

		if (array_key_exists('credentialIdentity', $data) === true) {
			$this->applyCredentialIdentity(flow: $flow, value: $data['credentialIdentity']);
		}

		$this->applyInheritableSettings(flow: $flow, data: $data);

	}//end applyEditableFields()

	/**
	 * Set whose credentials the flow's runs resolve as. The OWNER alone may change it.
	 *
	 * Stricter than editing: not even an administrator may flip somebody
	 * else's flow to `owner`, because that would lend the owner's credential
	 * on their behalf (design D4). Sending the current value is not a change.
	 *
	 * @param Flow  $flow  The flow being saved.
	 * @param mixed $value `runner`, `owner`, or null for the default.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the value is neither.
	 * @throws FlowEditRefused When somebody other than the owner changes it.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	private function applyCredentialIdentity(Flow $flow, mixed $value): void {
		$value ??= Flow::CREDENTIAL_IDENTITY_RUNNER;
		if ($value !== Flow::CREDENTIAL_IDENTITY_RUNNER && $value !== Flow::CREDENTIAL_IDENTITY_OWNER) {
			throw new InvalidArgumentException('credentialIdentity must be "runner" or "owner".');
		}

		if ($value === $flow->effectiveCredentialIdentity()) {
			return;
		}

		$owner = trim((string)$flow->getOwner());
		if ($owner === '' || $owner !== $this->caller()->actingUser()) {
			throw new FlowEditRefused(message: 'Only the owner of this flow can change whose credentials its runs use.');
		}

		$flow->setCredentialIdentity($value);
	}//end applyCredentialIdentity()

	/**
	 * The payload with a definition file's `$comment` carried over to `comment`.
	 *
	 * A flow authored as a definition file carries its rationale under the
	 * top-level `$comment` key — the JSON-Schema convention for "a human
	 * wrote this, no reader should interpret it". That key cannot be a
	 * column name, so it is normalised here rather than at every call site.
	 *
	 * `comment` wins when both are present: the explicit API field is a
	 * deliberate write, `$comment` is whatever the file happened to carry.
	 *
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return array<string, mixed> The fields, normalised.
	 */
	private static function withNormalisedComment(array $data): array {
		if (array_key_exists('$comment', $data) === true && array_key_exists('comment', $data) === false) {
			$data['comment'] = $data['$comment'];
		}

		return $data;
	}//end withNormalisedComment()

	/**
	 * Apply the present string fields: null is stored, anything else stringified.
	 *
	 * @param Flow                 $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 */
	private static function applyStringFields(Flow $flow, array $data): void {
		foreach (self::EDITABLE_STRING_FIELDS as $key => $setter) {
			if (array_key_exists($key, $data) === false) {
				continue;
			}

			$value = $data[$key];
			if ($value === null) {
				$flow->$setter(null);
				continue;
			}

			$flow->$setter((string)$value);
		}
	}//end applyStringFields()

	/**
	 * Apply the present array fields: null becomes an empty array, a scalar a one-element array.
	 *
	 * @param Flow                 $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 */
	private static function applyArrayFields(Flow $flow, array $data): void {
		foreach (self::EDITABLE_ARRAY_FIELDS as $key => $setter) {
			if (array_key_exists($key, $data) === true) {
				$flow->$setter((array)($data[$key] ?? []));
			}
		}
	}//end applyArrayFields()

	/**
	 * Apply the three settings a flow may inherit from the administrator default.
	 *
	 * An explicit null is meaningful here — it is how a flow returns to following
	 * the instance default — so null is STORED rather than skipped, and each
	 * value is tested for null BEFORE casting. `(int) null` and `(bool) null`
	 * would quietly turn "inherit the default" into a hard 0/false on the row,
	 * which reads identically to a deliberate choice.
	 *
	 * @param Flow $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function applyInheritableSettings(Flow $flow, array $data): void {
		$inheritable = [
			'retentionDays' => ['setRetentionDays', static fn ($value): int => max(1, (int)$value)],
			'auditEnabled' => ['setAuditEnabled', static fn ($value): bool => (bool)$value],
		];

		foreach ($inheritable as $key => [$setter, $cast]) {
			if (array_key_exists($key, $data) === true) {
				$flow->$setter(self::castUnlessNull(value: $data[$key], cast: $cast));
			}
		}

	}//end applyInheritableSettings()

	/**
	 * A value cast for storage, or null kept as null so the flow follows the default.
	 *
	 * @param mixed    $value The incoming value.
	 * @param callable $cast  The cast for a non-null value.
	 *
	 * @return mixed The value to store.
	 */
	private static function castUnlessNull(mixed $value, callable $cast): mixed {
		if ($value === null) {
			return null;
		}

		return $cast($value);
	}//end castUnlessNull()

	/**
	 * Delete a flow the caller owns.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When no such flow exists, or it is not the caller's.
	 * @throws FlowLifecycleRefused When a run of the flow has not finished.
	 * @throws FlowEditRefused When the caller sees it through a share but does not own it.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function delete(string $uuid): void {
		$flow = $this->find(uuid: $uuid);
		$this->assertEditable(flow: $flow);
		if ($this->sweep->runs->hasActiveRun(flowId: (string)$flow->getUuid()) === true) {
			$this->platform->logger->info(
				message: '[FlowService] Refused to delete flow ' . $flow->getUuid() . ': a run has not finished',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			throw new FlowLifecycleRefused(reason: FlowLifecycleRefused::REASON_RUNS_IN_FLIGHT, flowId: (string)$flow->getUuid());
		}

		$this->deleteStored(flow: $flow);

	}//end delete()

	/**
	 * Delete a stored flow with its trigger rows, runs, state and versions,
	 * without asking whose it is. For callers that already decided they may,
	 * such as an example set removing the flow it wrote.
	 *
	 * @param Flow $flow The stored flow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-flows
	 */
	#[\Override]
	public function deleteStored(Flow $flow): void {
		$uuid = (string)$flow->getUuid();
		$this->definitions->mapper->delete($flow);

		// Drop the flow's trigger rows too. An orphaned row is read on every
		// matching object event and names a flow that can no longer be loaded,
		// so it costs a failed lookup per event, forever.
		$this->definitions->triggerIndex->forget(flowUuid: $uuid);

		$this->sweepHistory(uuid: $uuid);

	}//end deleteStored()

	/**
	 * Remove a deleted flow's runs, steps, state and versions; a failure is logged, never thrown.
	 *
	 * @param string $uuid The deleted flow's uuid.
	 *
	 * @return void
	 */
	private function sweepHistory(string $uuid): void {
		// The execution history goes with the trigger rows, by the same reasoning. `flow_runs` and
		// `flow_state` key on the flow UUID, so once the flow row is gone every
		// one of those rows is unreachable through any read path the app has —
		// there is no endpoint that lists or deletes a run except by its flow.
		// Left behind they are pure landfill: measured on the dev instance,
		// 493 runs across 80 already-deleted flows, plus 4 state rows.
		//
		// Steps are removed BEFORE nothing else can name them: `deleteByFlow()`
		// returns the run uuids precisely because `flow_run_steps` keys on the
		// run, not the flow, so dropping the runs first would strand the steps
		// with no way left to find them.
		try {
			$this->deleteRuns(uuid: $uuid);
			$this->sweep->state->deleteByFlow(flowId: $uuid);

			// 🔴 AND ITS VERSION ROWS, for exactly the same reason — I added
			// the table and did not extend this cascade, so every deleted flow
			// left its versions behind. Measured on the dev instance: 38
			// orphans, and no way to reach them, since every read is by flow.
			//
			// Safe precisely BECAUSE the runs went first: a version row exists
			// so an in-flight run can resolve the graph it was pinned to, and
			// this method has just deleted every run of this flow. Nothing can
			// still be pinned to them.
			//
			// `openregister_flow_defs` is deliberately NOT touched. It is
			// content-addressed and SHARED — two flows holding the same graph
			// share one row — so deleting by flow would pull a definition out
			// from under an unrelated flow's version.
			$this->platform->container->get(FlowVersionMapperInterface::class)->deleteByFlow(flowUuid: $uuid);
		} catch (Throwable $e) {
			// The flow itself is already gone, so this must not turn a
			// successful delete into an error the caller has to retry — a retry
			// would 404 on the flow and never reach this cascade anyway.
			$this->platform->logger->warning(
				message: '[FlowService] Deleted flow ' . $uuid . ' but could not sweep its history: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end sweepHistory()

	/**
	 * Remove a flow's runs, each run's steps first so none is stranded.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return void
	 */
	private function deleteRuns(string $uuid): void {
		$runUuids = $this->sweep->runs->deleteByFlow(flowId: $uuid);
		foreach ($runUuids as $runUuid) {
			$this->sweep->steps->deleteByRun(runUuid: $runUuid);
		}
	}//end deleteRuns()

	/**
	 * Queue a manual run of a flow the caller owns.
	 *
	 * A manual run is attributed to the ACTING user rather than the flow's
	 * owner: the caller is present and authenticated, so there is a real
	 * identity to run as, and using the stored owner instead would let anyone
	 * who can reach the flow borrow that owner's privileges. `canDispatch()`
	 * governs the other direction — a trigger firing with nobody present.
	 *
	 * @param string $uuid The flow uuid.
	 * @param array<string, mixed> $subject `{uuid, register, schema}` of the object.
	 * @param array<string, mixed> $context Run-level metadata.
	 * @param boolean $sync Execute inline and return the finished run.
	 * @param string $trigger The dispatch trigger recorded on the run.
	 *
	 * `$trigger` is what the version pin reads to decide whether this run may
	 * walk a DRAFT. `FlowRunVersionPin::TRIGGER_TEST` is the interactive
	 * draft test run — the one documented exception to "a draft cannot back a
	 * run" (see `FlowPublishedGraph::overlayOnto`). Every other trigger
	 * requires a published version, which is the point of versioning.
	 *
	 * @return FlowRun The queued run, or the finished run when $sync is true.
	 *
	 * @throws DoesNotExistException When no such flow exists, or it is not the caller's.
	 * @throws FlowDeadEnd When a node's token has nowhere to go, so the run is refused.
	 * @throws FlowLifecycleRefused When the trigger requires a published version and there is none.
	 * @throws FlowRunRefused When the caller may not run this flow (no owner, not theirs).
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $sync chooses WHO advances the
	 * run, not what running means: the same run row is queued either way, and
	 * synchronously this method simply advances it itself instead of leaving it
	 * for the cron worker. Two methods would be two names for one operation.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function run(string $uuid, array $subject=[], array $context=[], bool $sync=false, string $trigger=Flow::TRIGGER_MANUAL): FlowRun {
		return $this->runFlow(uuid: $uuid, options: new FlowRunOptions(subject: $subject, context: $context, sync: $sync, trigger: $trigger));
	}//end run()

	/**
	 * Queue a run of a flow the caller owns, as run() describes it.
	 *
	 * The flow is resolved in the caller's organisation and the owner check runs
	 * before anything is queued.
	 *
	 * @param string         $uuid    The flow uuid.
	 * @param FlowRunOptions $options The subject, run metadata, whether to wait, and the trigger.
	 *
	 * @return FlowRun The queued run, or the finished run when the caller waits.
	 *
	 * @throws DoesNotExistException When no such flow exists, or it is not the caller's.
	 * @throws FlowRunRefused When the caller may not run this flow (no owner, not theirs).
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function runFlow(string $uuid, FlowRunOptions $options): FlowRun {
		$flow = $this->find(uuid: $uuid);
		$this->assertRunnable(flow: $flow);

		return $this->start(flow: $flow, options: $options);
	}//end runFlow()

	/**
	 * Run a flow on behalf of a declared action whose right the caller already holds.
	 *
	 * For the system-held flow inline `steps` are lowered to
	 * ({@see \OCA\OpenRegister\Service\ObjectAction\ObjectActionStepsFlow}).
	 * That flow has no owner and belongs to no person, so the owner check in
	 * {@see assertRunnable()} would refuse everyone: the action's own right on
	 * the subject, checked by the caller before this, is the authorisation
	 * (ADR-023). The run still executes as the acting user, so every write
	 * inside it is checked against their rights.
	 *
	 * @param string         $uuid    The flow uuid.
	 * @param FlowRunOptions $options The subject (`{uuid, register, schema}`), run-level metadata, whether to
	 *                                execute inline, and the trigger (manual for an action).
	 *
	 * @return FlowRun The queued run, or the finished run when the options ask for a sync run.
	 *
	 * @throws DoesNotExistException When no such flow exists.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-inline-steps-are-a-straight-line-lowered-to-the-one-flow-engine
	 */
	public function runForAction(string $uuid, FlowRunOptions $options): FlowRun {
		return $this->start(flow: $this->definitions->mapper->findByUuid($uuid), options: $options);
	}//end runForAction()

	/**
	 * Queue a run of a flow already resolved and authorised, attributed to the
	 * acting user, and advance it inline when the caller asked to wait.
	 *
	 * @param Flow           $flow    The flow to run.
	 * @param FlowRunOptions $options The subject, run metadata, whether to wait, and the trigger.
	 *
	 * @return FlowRun The queued run, or the finished run when the caller waits.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function start(Flow $flow, FlowRunOptions $options): FlowRun {
		$run = $this->dispatch->runner->queueRun(
			flowId: (string)$flow->getUuid(),
			options: new FlowRunQueueOptions(
				subject: $options->subject,
				trigger: $options->trigger,
				context: $options->context,
				user: $this->caller()->actingUser()
			)
		);

		if ($options->sync === false) {
			return $run;
		}

		// Queue FIRST, then advance the queued row — never execute instead of
		// queueing. The run record is what the retry endpoint, the run log and
		// every observability surface read; a synchronous run that skipped it
		// would execute invisibly and leave a person who pressed Run with
		// nothing to look at afterwards.
		//
		// `rethrow: true` because this call is answering a request ABOUT this
		// run: a caller who asked to wait has earned the error. The worker
		// swallows for the opposite reason — one bad run must not stop a queue.
		return $this->dispatch->advancer->advance(run: $run, rethrow: true);
	}//end start()

	/**
	 * Mint a v4 uuid.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function newUuid(): string {
		$data = random_bytes(16);
		$data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
		$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
	}//end newUuid()
}//end class
