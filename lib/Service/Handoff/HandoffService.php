<?php

/**
 * OpenRegister Handoff Service
 *
 * The OR-owned semantic-object-handoff engine (ADR-051, ADR-022 exclusivity).
 * Executes a handoff declared via the `x-openregister-handoff` dialect by
 * resolving the installed schema implementing the target kind
 * ({@see \OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface}, filtered to schemas
 * with a COMPLETE `handoffContract` binding), creating the target object
 * through the normal `ObjectService` write path under the CALLER's RBAC,
 * linking `handoff` provenance both ways, writing one immutable audit row per
 * side, and applying the declared `onSuccess.set` source update — all inside
 * one database transaction so a handoff either fully happens or leaves no
 * partial state. A typed {@see \OCA\OpenRegister\Event\HandoffExecutedEvent}
 * is dispatched post-commit (ADR-041).
 *
 * Degradation: `hide` (default) surfaces a machine-readable
 * `handoff-provider-unavailable` error; `queue` parks the request in
 * `oc_openregister_handoff_queue` (WebhookLog durable pattern) and drains it
 * when a provider appears, re-evaluating RBAC as the original requester.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\HandoffExecutedEvent;
use OCA\OpenRegister\Event\HandoffExecutedSource;
use OCA\OpenRegister\Event\HandoffExecutedTarget;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\AppPrincipalContext;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\WriteCause;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffRequest;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffSourceRef;

/**
 * Execute declared semantic-object handoffs on top of SemanticTypeResolver.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The engine deliberately
 *   composes the shipped OR capabilities (resolver, object write path,
 *   relations, audit, queue, events) rather than reimplementing any of them.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Requirement: HandoffService executes conversions on top of SemanticTypeResolver)
 */
class HandoffService implements HandoffServiceInterface {

	/**
	 * Reserved relation type prefix for handoff provenance keys in the
	 * object relations map: `handoff:<id>:handed-off-to` on the source and
	 * `handoff:<id>:originated-from` on the target.
	 *
	 * @var string
	 */
	public const RELATION_PREFIX = 'handoff';

	/**
	 * Audit action written on both sides of an executed handoff.
	 *
	 * @var string
	 */
	public const AUDIT_EXECUTED = 'handoff.executed';

	/**
	 * Audit action written when a queue-mode handoff is parked.
	 *
	 * @var string
	 */
	public const AUDIT_QUEUED = 'handoff.queued';

	/**
	 * Audit action written when a parked handoff is drained.
	 *
	 * @var string
	 */
	public const AUDIT_DEQUEUED = 'handoff.dequeued';

	/**
	 * The contract binding helpers over the providers.
	 *
	 * @var HandoffBindings
	 */
	private readonly HandoffBindings $bindings;

	/**
	 * The compensation steps over the object access and ledger.
	 *
	 * @var HandoffCompensator
	 */
	private readonly HandoffCompensator $compensator;

	/**
	 * The provenance relation writer.
	 *
	 * @var HandoffProvenanceWriter
	 */
	private readonly HandoffProvenanceWriter $provenanceWriter;

	/**
	 * The audit row writer.
	 *
	 * @var HandoffAuditWriter
	 */
	private readonly HandoffAuditWriter $auditWriter;

	/**
	 * The availability list of one source object.
	 *
	 * @var HandoffAvailability
	 */
	private readonly HandoffAvailability $availability;

	/**
	 * The queue-mode parking of a handoff without a provider.
	 *
	 * @var HandoffParking
	 */
	private readonly HandoffParking $parking;

	/**
	 * The drain of parked queue entries.
	 *
	 * @var HandoffQueueDrainer
	 */
	private readonly HandoffQueueDrainer $drainer;

	/**
	 * Wire the engine against the shipped OR capabilities it composes.
	 *
	 * @param HandoffObjectAccess $objects The source and target objects, under the caller's RBAC.
	 * @param HandoffProviders $providers The provider schema of a kind and the data mapping onto it.
	 * @param HandoffLedger $ledger The audit rows, the queue, the transaction and the log.
	 * @param HandoffRequesters $requesters The acting user, the requester lookup, notifications and events.
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
		private readonly HandoffProviders $providers,
		private readonly HandoffLedger $ledger,
		private readonly HandoffRequesters $requesters,
	) {
		$this->bindings = new HandoffBindings(providers: $providers);
		$this->compensator = new HandoffCompensator(objects: $objects, providers: $providers, ledger: $ledger);
		$this->provenanceWriter = new HandoffProvenanceWriter(objects: $objects, providers: $providers);
		$this->auditWriter = new HandoffAuditWriter(objects: $objects, providers: $providers, ledger: $ledger);
		$this->availability = new HandoffAvailability(objects: $objects, ledger: $ledger, bindings: $this->bindings, handoffs: $this);
		$this->parking = new HandoffParking(ledger: $ledger, requesters: $requesters);
		$this->drainer = new HandoffQueueDrainer(
			providers: $providers,
			ledger: $ledger,
			requesters: $requesters,
			auditWriter: $this->auditWriter,
			handoffs: $this
		);
	}//end __construct()

	/**
	 * Report handoff availability for one object: every declared handoff with
	 * its state — `available` (naming the resolved provider schema),
	 * `unavailable` (machine-readable reason for the "provider not installed"
	 * UI copy), or `queued` (a parked queue-mode entry exists).
	 *
	 * The object is loaded through `ObjectService::find()` under the caller's
	 * RBAC (read guard, ADR-005).
	 *
	 * @param HandoffSourceRef $ref The register and schema (slug or id) and the object id/uuid.
	 *
	 * @return array<int, array<string, mixed>> One availability record per declared handoff.
	 *
	 * @throws \Exception When the object cannot be read by the caller.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: Handoff REST surface)
	 */
	#[\Override]
	public function listAvailability(HandoffSourceRef $ref): array {
		return $this->availability->of(source: $this->loadSource(ref: $ref));
	}//end listAvailability()

	/**
	 * Load a source object under the caller's RBAC (read guard, ADR-005).
	 *
	 * @param HandoffSourceRef $ref The source object as the caller names it.
	 *
	 * @return ObjectEntity The source object.
	 *
	 * @throws HandoffException When the object does not exist.
	 * @throws \Exception       When the object cannot be read by the caller.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is a request-wide frame stack every writer shares by design; an injected instance would split it.
	 */
	private function loadSource(HandoffSourceRef $ref): ObjectEntity {
		$source = (new WriteCause())->asLookup(fn () => $this->objects->objectService->find(
			id: $ref->id,
			options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema)
		));
		if ($source === null) {
			throw new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'Object not found.');
		}

		return $source;
	}//end loadSource()

	/**
	 * Execute a declared handoff on a source object (or park it, queue mode).
	 *
	 * Flow (design.md): load source under caller RBAC → read declared entry →
	 * resolve provider (complete-binding filter) → degrade (hide 409 / queue
	 * 202) → RBAC pre-check create on target → evaluate mapping → all-or-
	 * nothing execution {create target, `onSuccess.set` through the
	 * lifecycle-aware write path, then provenance relations both ways + one
	 * audit row per side in a DB transaction; failures compensate by removing
	 * the target and restoring the source} → event dispatch afterwards.
	 *
	 * @param string $register The source register slug or id.
	 * @param string $schema The source schema slug or id.
	 * @param string $id The source object id/uuid.
	 * @param string $handoffId The declared handoff entry id.
	 * @param bool $deferred True when draining a parked queue entry.
	 * @param string|null $correlationId Correlation id to reuse (queue drain); minted when null.
	 *
	 * @return array<string, mixed> `{status: executed, target: {...}, correlationId}` or `{status: parked, queueEntry: {...}}`.
	 *
	 * @throws HandoffException For not-declared / provider-unavailable (hide mode).
	 * @throws NotAuthorizedException When the caller lacks write-on-source or create-on-target.
	 * @throws \Exception Underlying write-path errors (surfaced after rollback).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Successful request-to-case handoff)
	 *
	 * @deprecated Use handoff() with a HandoffRequest; execute() leaves in the next major release.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A published signature callers pass by name; splitting it breaks consumers.
	 */
	#[\Override]
	public function execute(
		string $register,
		string $schema,
		string $id,
		string $handoffId,
		bool $deferred = false,
		?string $correlationId = null,
	): array {
		$source = new HandoffSourceRef(register: $register, schema: $schema, id: $id);
		$correlationId = ($correlationId ?? Uuid::v4()->toRfc4122());
		return $this->handoff(request: new HandoffRequest(source: $source, handoffId: $handoffId, deferred: $deferred, correlationId: $correlationId));
	}//end execute()

	/**
	 * Execute one declared handoff: the typed form of {@see execute()} and {@see executeAsApp()}.
	 *
	 * A request without an app runs for the current user, exactly as {@see execute()}.
	 * A request that names an app is an unattended run: the caller must act as that app
	 * for an organisation, as {@see executeAsApp()} requires, and it never drains a parked
	 * queue entry.
	 *
	 * @param HandoffRequest $request The source, the handoff entry, the queue flag, the correlation id and the app.
	 *
	 * @return array<string, mixed> `{status: executed, target: {...}, correlationId}` or `{status: parked, queueEntry: {...}}`.
	 *
	 * @throws NotAuthorizedException When an unattended run's caller does not act as its app, or it is deferred.
	 * @throws HandoffException       For not-declared / provider-unavailable.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppPrincipalContext is a request-wide static scope by design.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-an-unattended-handoff-runs-as-the-app-that-declared-it
	 */
	#[\Override]
	public function handoff(HandoffRequest $request): array {
		$appId = $request->appId;
		if ($appId === null) {
			return $this->run(request: $request);
		}

		if (AppPrincipalContext::current() !== $appId || (new OrganisationContext())->current() === null) {
			$message = 'An unattended handoff must run inside ObjectService::runForOrganisationAsApp() as app "%s".';
			throw new NotAuthorizedException(message: sprintf($message, $appId));
		}

		if ($request->deferred === true) {
			throw new NotAuthorizedException(message: 'An unattended handoff does not drain a parked queue entry.');
		}

		return AppPrincipalContext::run($appId, fn (): array => $this->run(request: $request), ['read', 'create', 'update']);
	}//end handoff()

	/**
	 * Execute a declared handoff unattended, as the app that declared it.
	 *
	 * For an automated intake (an inbound webhook, a connector adapter) that has
	 * no user. The caller must already act for an organisation as this app, inside
	 * `ObjectService::runForOrganisationAsApp($appId, $organisation, ...)`; no
	 * request can open that scope. Three explicit opt-ins decide, and each is
	 * audited:
	 *
	 * 1. the source schema's handoff entry names the app: `"unattended": {"app": "<appId>"}`;
	 * 2. the source schema's `read` and `update` rules name `app:<appId>`;
	 * 3. the provider schema's `create` rule names `app:<appId>`.
	 *
	 * Nothing else is widened: the system scope is never used, the organisation
	 * filter always applies, and a missing provider is never parked (nobody would
	 * drain it), so `whenUnavailable: queue` answers provider-unavailable here.
	 * Both audit rows carry the actor `app:<appId>`.
	 *
	 * @param string           $appId     The declaring app's id.
	 * @param HandoffSourceRef $source    The source object: its register, schema and id.
	 * @param string           $handoffId The declared handoff entry id.
	 *
	 * @return array<string, mixed> `{status: executed, target: {...}, correlationId}`.
	 *
	 * @throws NotAuthorizedException When the caller does not act as this app for an organisation,
	 *                                the entry does not name the app, or a rule does not admit it.
	 * @throws HandoffException       For not-declared / provider-unavailable.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppPrincipalContext is a request-wide static scope by design.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-an-unattended-handoff-runs-as-the-app-that-declared-it
	 */
	#[\Override]
	public function executeAsApp(string $appId, HandoffSourceRef $source, string $handoffId): array {
		return $this->handoff(
			request: new HandoffRequest(
				source: $source,
				handoffId: $handoffId,
				deferred: false,
				correlationId: Uuid::v4()->toRfc4122(),
				appId: $appId
			)
		);
	}//end executeAsApp()

	/**
	 * Refuse an unattended run whose handoff entry does not name the acting app.
	 *
	 * @param HandoffPlan $plan The plan.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the entry does not declare an unattended run for the app.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-an-unattended-handoff-runs-as-the-app-that-declared-it
	 */
	private function assertDeclaredForApp(HandoffPlan $plan): void {
		$appId = $plan->request->appId;
		if ($appId === null) {
			return;
		}

		$unattended = ($plan->entry['unattended'] ?? null);
		if (is_array($unattended) === true && ($unattended['app'] ?? null) === $appId) {
			return;
		}

		throw new NotAuthorizedException(
			message: sprintf('Handoff "%s" does not declare an unattended run for app "%s".', $plan->request->handoffId, $appId)
		);
	}//end assertDeclaredForApp()

	/**
	 * Run one handoff request: the flow documented on {@see self::execute()}.
	 *
	 * @param HandoffRequest $request The request.
	 *
	 * @return array<string, mixed> The executed or parked result.
	 *
	 * @throws HandoffException For not-declared / provider-unavailable (hide mode).
	 * @throws NotAuthorizedException When the caller lacks write-on-source or create-on-target.
	 * @throws \Exception Underlying write-path errors (surfaced after rollback).
	 */
	private function run(HandoffRequest $request): array {
		// 1-2. Load the source under the caller's RBAC (read) and read the declared entry.
		$plan = $this->checkedPlan(request: $request);

		// 3. Resolve the provider (complete-binding filter on the resolver result).
		$provider = $this->bindings->resolveProvider(kindUri: $plan->kindUri(), consumingRegisterId: (int)$plan->source->getRegister());
		if ($provider === null) {
			return $this->parking->park(plan: $plan);
		}

		$handoff = $this->createTarget(plan: $plan, provider: $provider);
		if ($handoff === null) {
			// An orphaned provider schema cannot receive objects — same degradation path.
			return $this->parking->park(plan: $plan);
		}

		return $this->completeRun(run: $handoff);
	}//end run()

	/**
	 * Create the target object in the provider schema's register (steps 4 to 6a of {@see self::run()}).
	 *
	 * The caller's create permission on the provider schema is checked once its
	 * register is known and before any write, so a refusal is a typed 403.
	 *
	 * @param HandoffPlan $plan     The plan.
	 * @param Schema      $provider The resolved provider schema.
	 *
	 * @return HandoffRun|null The plan and the created target object; null when the provider schema has no register.
	 *
	 * @throws NotAuthorizedException When the caller may not create on the provider schema.
	 */
	private function createTarget(HandoffPlan $plan, Schema $provider): ?HandoffRun {
		$targetRegister = $this->providers->semanticTypeResolver->findRegisterForSchema(schema: $provider);
		if ($targetRegister === null) {
			return null;
		}

		// 4. RBAC pre-check: create on the resolved target schema, as the caller — typed 403 before any write.
		$this->objects->permissionHandler->checkPermission(schema: $provider, action: 'create');

		// 5. Evaluate the mapping and translate contract fields → provider properties via the binding.
		$targetData = $this->targetData(plan: $plan, provider: $provider);

		// 6. All-or-nothing execution. A single wrapping DB transaction is NOT
		// possible here: ObjectService::saveObject issues best-effort probe
		// queries that may fail and be swallowed by design (e.g. cross-schema
		// magic-table COUNTs), and on PostgreSQL ANY failed statement aborts
		// an open caller-managed transaction (SQLSTATE 25P02) — verified live.
		// Instead: (a) the target create is atomic within OR's own write path;
		// (b) the onSuccess source update runs next, compensated by deleting
		// the created target on failure; (c) provenance relations + audit rows
		// — plain mapper writes on known tables — run inside one real DB
		// transaction, compensated by target delete + source revert on
		// failure. Observable contract holds: a failed handoff leaves no
		// target, no relation, no handoff audit row, and no source mutation.
		$target = $this->objects->objectService->saveObject(
			object: $targetData,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $targetRegister, schema: $provider))
		);

		return new HandoffRun(plan: $plan, target: new HandoffTarget(object: $target, register: $targetRegister, schema: $provider));
	}//end createTarget()

	/**
	 * Finish a handoff whose target exists: `onSuccess.set`, provenance and audit, then the event.
	 *
	 * @param HandoffRun $run The plan and the created target object.
	 *
	 * @return array<string, mixed> The executed result.
	 *
	 * @throws \Throwable A write failure, after compensation.
	 */
	private function completeRun(HandoffRun $run): array {
		$sourceSnapshot = $run->plan->source->getObject();
		$this->applyOnSuccessOrCompensate(run: $run);
		$this->recordProvenance(run: $run, sourceSnapshot: $sourceSnapshot);

		// 7. Post-commit: dispatch the ADR-041 event (a throwing listener can never roll back the handoff).
		$this->dispatchExecuted(run: $run);

		return $this->executedResult(run: $run);
	}//end completeRun()

	/**
	 * Check write permission on the source, as the calling user (never escalate).
	 *
	 * @param HandoffPlan $plan The plan (source and its schema).
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not update the source.
	 */
	private function assertSourceWritable(HandoffPlan $plan): void {
		$this->objects->permissionHandler->checkPermission(
			schema: $plan->sourceSchema,
			action: 'update',
			options: new PermissionCheckOptions(objectOwner: $plan->source->getOwner(), object: $plan->source)
		);
	}//end assertSourceWritable()

	/**
	 * Apply `onSuccess.set` to the source; on failure remove the created target and rethrow.
	 *
	 * @param HandoffRun $run The plan and the created target object.
	 *
	 * @return void
	 *
	 * @throws \Throwable The original failure, after compensation.
	 */
	private function applyOnSuccessOrCompensate(HandoffRun $run): void {
		try {
			(new HandoffSourceUpdate(objects: $this->objects))->applyOnSuccess(plan: $run->plan);
		} catch (\Throwable $e) {
			$this->compensator->compensate(target: $run->target);
			throw $e;
		}
	}//end applyOnSuccessOrCompensate()

	/**
	 * The `executed` result of a completed handoff.
	 *
	 * @param HandoffRun $run The plan and the created target object.
	 *
	 * @return array<string, mixed> Status, correlation id and the target reference.
	 */
	private function executedResult(HandoffRun $run): array {
		$target = $run->target->object;

		return [
			'status' => 'executed',
			'correlationId' => $run->plan->request->correlationId,
			'target' => [
				'register' => (int)$target->getRegister(),
				'schema' => (int)$target->getSchema(),
				'uuid' => (string)$target->getUuid(),
			],
		];
	}//end executedResult()

	/**
	 * The plan, once the entry is declared for the asking app and the source is writable.
	 *
	 * @param HandoffRequest $request The request.
	 *
	 * @return HandoffPlan The request with its source, source schema and declared entry.
	 *
	 * @throws HandoffException When the object does not exist, declares no such handoff or may not be handed off.
	 */
	private function checkedPlan(HandoffRequest $request): HandoffPlan {
		$plan = $this->plan(request: $request);
		$this->assertDeclaredForApp(plan: $plan);
		$this->assertSourceWritable(plan: $plan);

		return $plan;
	}//end checkedPlan()

	/**
	 * Load the source and its schema and read the declared entry the request names.
	 *
	 * @param HandoffRequest $request The request.
	 *
	 * @return HandoffPlan The request with its source, source schema and declared entry.
	 *
	 * @throws HandoffException When the object does not exist or declares no such handoff.
	 */
	private function plan(HandoffRequest $request): HandoffPlan {
		$source = $this->loadSource(ref: $request->source);
		$sourceSchema = $this->objects->schemaMapper->find(id: (string)$source->getSchema());

		// The declared entry — `handoff-not-declared` when absent.
		$entry = $this->declaredHandoff(schema: $sourceSchema, handoffId: $request->handoffId);
		if ($entry === null) {
			throw $this->notDeclared(schema: $sourceSchema, handoffId: $request->handoffId);
		}

		return new HandoffPlan(request: $request, source: $source, sourceSchema: $sourceSchema, entry: $entry);
	}//end plan()

	/**
	 * The `handoff-not-declared` refusal.
	 *
	 * @param Schema $schema    The source schema.
	 * @param string $handoffId The requested handoff id.
	 *
	 * @return HandoffException
	 */
	private function notDeclared(Schema $schema, string $handoffId): HandoffException {
		return new HandoffException(
			errorCode: HandoffException::NOT_DECLARED,
			message: sprintf(
				'Schema "%s" declares no handoff with id "%s".',
				(string)($schema->getSlug() ?? $schema->getId()),
				$handoffId
			)
		);
	}//end notDeclared()

	/**
	 * Evaluate the declared mapping and translate it onto the provider's properties.
	 *
	 * @param HandoffPlan $plan     The plan.
	 * @param Schema      $provider The resolved provider schema.
	 *
	 * @return array<string, mixed> The target object data.
	 */
	private function targetData(HandoffPlan $plan, Schema $provider): array {
		$provenance = $this->bindings->buildProvenance(source: $plan->source, sourceSchema: $plan->sourceSchema);
		$contractData = $this->providers->mappingEvaluator->evaluate(
			mapping: (array)($plan->entry['mapping'] ?? []),
			source: new HandoffMappingSource(data: $plan->source->getObject(), provenance: $provenance)
		);

		return $this->bindings->translateThroughBinding(
			fieldMap: $this->bindings->bindingFieldMap(provider: $provider, kindUri: $plan->kindUri()),
			contractData: $contractData
		);
	}//end targetData()

	/**
	 * Write the provenance relations and audit rows in one DB transaction;
	 * on failure roll back, remove the target and restore the source.
	 *
	 * @param HandoffRun           $run            The plan and the created target object.
	 * @param array<string, mixed> $sourceSnapshot The source data before `onSuccess.set`.
	 *
	 * @return void
	 *
	 * @throws \Throwable The original failure, after rollback and compensation.
	 */
	private function recordProvenance(HandoffRun $run, array $sourceSnapshot): void {
		$this->ledger->db->beginTransaction();
		try {
			$this->provenanceWriter->writeProvenanceRelations(run: $run);
			$this->auditWriter->writeAuditRows(run: $run);

			$this->ledger->db->commit();
		} catch (\Throwable $e) {
			$this->ledger->db->rollBack();
			$this->compensator->compensate(target: $run->target, restore: $this->sourceRestore(plan: $run->plan, sourceSnapshot: $sourceSnapshot));
			throw $e;
		}//end try
	}//end recordProvenance()

	/**
	 * How to put the source back as it was before `onSuccess.set`.
	 *
	 * @param HandoffPlan          $plan           The plan (source and its register/schema references).
	 * @param array<string, mixed> $sourceSnapshot The source data before `onSuccess.set`.
	 *
	 * @return HandoffSourceRestore The source, its snapshot and its register/schema references.
	 */
	private function sourceRestore(HandoffPlan $plan, array $sourceSnapshot): HandoffSourceRestore {
		return new HandoffSourceRestore(
			source: $plan->source,
			snapshot: $sourceSnapshot,
			registerRef: $plan->request->source->register,
			schemaRef: $plan->request->source->schema
		);
	}//end sourceRestore()

	/**
	 * Dispatch the ADR-041 handoff-executed event.
	 *
	 * @param HandoffRun $run The plan and the created target object.
	 *
	 * @return void
	 */
	private function dispatchExecuted(HandoffRun $run): void {
		$plan = $run->plan;
		$this->requesters->eventDispatcher->dispatchTyped(
			new HandoffExecutedEvent(
				source: $this->executedSource(plan: $plan),
				target: new HandoffExecutedTarget(semanticType: $plan->kindUri(), object: $this->objectRef(object: $run->target->object)),
				request: $plan->request
			)
		);
	}//end dispatchExecuted()

	/**
	 * The source side of the handoff-executed event.
	 *
	 * @param HandoffPlan $plan The plan (source and its schema).
	 *
	 * @return HandoffExecutedSource The source app, reference and label.
	 */
	private function executedSource(HandoffPlan $plan): HandoffExecutedSource {
		return new HandoffExecutedSource(
			app: (string)($plan->sourceSchema->getApplication() ?? ''),
			object: $this->objectRef(object: $plan->source),
			label: $plan->source->getName()
		);
	}//end executedSource()

	/**
	 * The register/schema/uuid reference of an object.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return ObjectRef The reference.
	 */
	private function objectRef(ObjectEntity $object): ObjectRef {
		return new ObjectRef(
			register: (int)$object->getRegister(),
			schema: (int)$object->getSchema(),
			id: (string)$object->getUuid()
		);
	}//end objectRef()

	/**
	 * Drain parked queue entries whose kind now resolves to a provider.
	 *
	 * Runs each entry AS THE RECORDED REQUESTING USER (impersonation via the
	 * same user-session mechanics OR background jobs use), re-evaluating RBAC
	 * at drain time: a requester who lost create permission gets a
	 * `failed-permission` entry + a notification — the queue is never a
	 * privilege-escalation time capsule.
	 *
	 * @param string|null $kindUri Drain only entries parked for this kind (null = all parked kinds).
	 *
	 * @return array{drained: int, failed: int, skipped: int} Drain summary.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: No provider installed, queue mode)
	 */
	#[\Override]
	public function drainParked(?string $kindUri = null): array {
		return $this->drainer->drain(kindUri: $kindUri);
	}//end drainParked()

	/**
	 * All `x-openregister-handoff` entries declared on a schema.
	 *
	 * @param Schema $schema The source schema.
	 *
	 * @return array<int, array<string, mixed>> The declared entries (empty when none).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: `x-openregister-handoff` declarative dialect)
	 */
	#[\Override]
	public function declaredHandoffs(Schema $schema): array {
		$configuration = ($schema->getConfiguration() ?? []);
		$annotation = ($configuration['x-openregister-handoff'] ?? null);
		if (is_array($annotation) === false) {
			return [];
		}

		$entries = [];
		foreach ($annotation as $entry) {
			if ($this->isSingleObjectEntry(entry: $entry) === true) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}//end declaredHandoffs()

	/**
	 * Whether an annotation entry is a single-object handoff: an object with an id and no `aggregate` block.
	 *
	 * Aggregate entries run only through HandoffAggregateService; offering one here would run it against one member.
	 *
	 * @param mixed $entry The raw entry.
	 *
	 * @return bool True when this service may list and run it.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	private function isSingleObjectEntry(mixed $entry): bool {
		return is_array($entry) === true && is_string($entry['id'] ?? null) === true && isset($entry['aggregate']) === false;
	}//end isSingleObjectEntry()

	/**
	 * One declared handoff entry by id, or null.
	 *
	 * @param Schema $schema The source schema.
	 * @param string $handoffId The entry id.
	 *
	 * @return array<string, mixed>|null The entry, or null when not declared.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Execute endpoint on an object whose schema declares no handoffs)
	 */
	private function declaredHandoff(Schema $schema, string $handoffId): ?array {
		foreach ($this->declaredHandoffs(schema: $schema) as $entry) {
			if (($entry['id'] ?? null) === $handoffId) {
				return $entry;
			}
		}

		return null;
	}//end declaredHandoff()
}//end class
