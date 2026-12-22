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
use OCA\OpenRegister\Db\Flow\FlowShares;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Exception\FlowRunRefused;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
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
	 * The checks a save runs around its write.
	 *
	 * @var FlowSaveChecks
	 */
	private readonly FlowSaveChecks $saveChecks;

	/**
	 * Constructor.
	 *
	 * @param FlowDefinitionStore $definitions The flow table and the trigger index derived from its nodes.
	 * @param FlowRunDispatch $dispatch The run queue and executor, the inline advancer and the run authorization.
	 * @param FlowDeletionSweep $sweep The runs, step rows and carried state a deleted flow takes with it.
	 * @param FlowServicePlatform $platform The acting user, the log and the lazy service lookup.
	 * @param FlowDraftPins $pins The shape check of the pinned step output a draft keeps.
	 */
	public function __construct(
		private readonly FlowDefinitionStore $definitions,
		private readonly FlowRunDispatch $dispatch,
		private readonly FlowDeletionSweep $sweep,
		private readonly FlowServicePlatform $platform,
		private readonly FlowDraftPins $pins=new FlowDraftPins(),
	) {
		$this->saveChecks = new FlowSaveChecks(platform: $platform);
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
	 * The caller's active organisation, or null when none resolves.
	 *
	 * @return string|null The organisation uuid.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-import-matches-a-flow-by-uuid-then-by-app-and-slug
	 */
	public function activeOrganisation(): ?string {
		return $this->caller()->activeOrganisation();
	}//end activeOrganisation()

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
	 * @param array<string, mixed> $filters      The `app`, `applicationSlug`, `enabled`, `slug` and `configuration`
	 *                                           filters (each null for any).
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
			viewer: $this->dispatch->authorization()->viewer(),
			slug: $filters['slug'] ?? null,
			configuration: $filters['configuration'] ?? null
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
			viewer: $this->dispatch->authorization()->viewer()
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
		$viewer = $this->dispatch->authorization()->viewer();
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

		$flow->setPins($this->pins->normalise(pins: $pins, nodes: ($flow->getNodes() ?? [])));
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
		$shared       = new FlowSharedViewer(platform: $this->platform, uid: $this->caller()->actingUser());
		$viewer       = ($this->dispatch->authorization()->viewer() ?? $shared->viewer());
		if ($organisation === null || $viewer === null) {
			return [];
		}

		return $this->definitions->mapper->findAllFlows(
			selection: new FlowSelection(organisation: $organisation, viewer: $viewer, sharedOnly: true),
			query: new ListQuery(limit: $query->limit, offset: ($query->offset ?? 0))
		);
	}//end sharedWithCaller()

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
		$viewer = $this->dispatch->authorization()->viewer();
		if ($viewer !== null && $viewer->mayEdit(flow: $flow) === false) {
			throw new FlowEditRefused();
		}
	}//end assertEditable()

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
		$authorization = $this->dispatch->authorization();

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
		$adoption = new FlowAdoption(mapper: $this->definitions->mapper, logger: $this->platform->logger);

		return $adoption->adopt(flow: $flow, uid: $this->caller()->actingUser());
	}//end adopt()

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
		$before = $this->saveChecks->stateBeforeEdit(flow: $flow, uuid: $uuid);

		$this->applyEditableFields(flow: $flow, data: $data);
		(new FlowIdentity(mapper: $this->definitions->mapper))->settleSlug(flow: $flow, requested: (trim((string)($data['slug'] ?? '')) !== ''));
		(new FlowTriggerValidator($this->platform->container, $this->platform->logger))->validate(flow: $flow);
		// An expression inside {{ }} would be written out as literal text.
		(new FlowTemplateExpressionCheck())->check(nodes: ($flow->getNodes() ?? []));
		// Incoming-webhook triggers (flow-calendar-and-webhook-triggers): a
		// token on every node, nothing secret in the document, and the
		// rotation asks taken off before the graph is compared.
		$webhooks = $this->saveChecks->webhookSecrets();
		$rotate = ($webhooks?->stamp(flow: $flow) ?? []);

		$this->saveChecks->guardChange(flow: $flow, before: $before);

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
		$this->saveChecks->assertCallerMayAuthor(document: $document, stored: $stored);
	}//end assertCallerMayAuthor()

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

		return (new NewFlowStamp(caller: $this->caller()))->create(
			app: (string)($data['app'] ?? self::DEFAULT_APP),
			uuid: (new FlowIdentity(mapper: $this->definitions->mapper))->requestedUuid(data: $data)
		);
	}//end flowToSave()

	/**
	 * Copy the client-editable fields onto a flow (see FlowEditableFields: the allowlist is the security boundary).
	 *
	 * @param Flow                 $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function applyEditableFields(Flow $flow, array $data): void {
		(new FlowEditableFields(actingUser: fn (): ?string => $this->caller()->actingUser()))->apply(flow: $flow, data: $data);
	}//end applyEditableFields()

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

		(new FlowHistorySweep(sweep: $this->sweep, platform: $this->platform))->sweep(uuid: $uuid);

	}//end deleteStored()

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

		return (new FlowRunLauncher(dispatch: $this->dispatch, user: $this->caller()->actingUser()))->start(flow: $flow, options: $options);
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
		$flow = $this->definitions->mapper->findByUuid($uuid);

		return (new FlowRunLauncher(dispatch: $this->dispatch, user: $this->caller()->actingUser()))->start(flow: $flow, options: $options);
	}//end runForAction()

}//end class
