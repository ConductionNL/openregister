<?php

/**
 * OpenRegister TransitionEngine
 *
 * Action-based sugar over the lifecycle annotation. Looks up the
 * transition by action name, mutates the lifecycle field, saves through
 * the standard ObjectService path (so all the existing validation,
 * eventing, and audit machinery runs unchanged), and dispatches the
 * typed ObjectTransitionedEvent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;
use InvalidArgumentException;
use RuntimeException;

/**
 * Apply named lifecycle transitions and report which actions are
 * available from the object's current state.
 *
 * Not declared `final`: TransitionControllerTest doubles this class, and
 * the controller injects it by concrete type. If sealing is reintroduced,
 * extract an interface for the controller to depend on first.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) The third lifecycle mode
 * (`provider`) is what carried this past the 1000-line threshold. The three
 * modes answer one question and share one published contract, so splitting
 * them across classes would duplicate `TransitionInputs::publish()` and let the
 * shape a client reads drift per mode, which is the failure this change exists to
 * avoid. Graph-mode derivation is the extractable block if the class grows
 * again; it is left alone here so the provider change stays readable as a
 * diff.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) The lifecycle modes still share
 * their entry points here while the CouplingBetweenObjects work of #16983
 * moves their jobs into classes of their own; the count drops with each move.
 */
class TransitionEngine implements TransitionEngineInterface {
	/**
	 * App-config key opting an instance into the documented slug contract.
	 *
	 * Default 'yes' (#4075); 'no' keeps the ids. See {@see TransitionEventScope::of()}.
	 *
	 * @var string
	 */
	public const SLUG_CONTRACT_FLAG = TransitionEventScope::SLUG_CONTRACT_FLAG;

	/**
	 * Reads and saves the object.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Resolves the object's schema and its lifecycle.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * The edges mode: transitions read off the object's definition, and their verdicts.
	 *
	 * @var LifecycleEdgeMode
	 */
	private readonly LifecycleEdgeMode $edges;

	/**
	 * Applies a named transition once the engine has opened the write boundary.
	 *
	 * @var TransitionApplier
	 */
	private readonly TransitionApplier $applier;

	/**
	 * The parts the engine hands its jobs to.
	 *
	 * @var TransitionEngineParts
	 */
	private readonly TransitionEngineParts $parts;

	/**
	 * Names the transition for the listeners and wraps the automatic-transition pass.
	 *
	 * @var LifecycleWriteBoundary
	 */
	private readonly LifecycleWriteBoundary $writeBoundary;

	/**
	 * Constructor.
	 *
	 * @param TransitionEngineServices $services The subjects, the dispatch, the platform, the access guard
	 *                                           and the string-type restorer.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(TransitionEngineServices $services) {
		$subjects = $services->subjects;
		$dispatch = $services->dispatch;
		$platform = $services->platform;
		$this->objectService = $subjects->objectService;
		$this->schemaMapper = $subjects->catalog->schemas();
		$this->writeBoundary = $dispatch->writeBoundary;
		$this->parts = new TransitionEngineParts(services: $services, loadSchema: $this->loadSchema(...));
		$this->edges = new LifecycleEdgeMode(
			resolver: $dispatch->edgeResolver,
			verdicts: $dispatch->edgeVerdicts,
			userSession: $platform->userSession,
			inputs: $this->parts->inputs
		);
		$this->applier = new TransitionApplier(
			services: $services,
			parts: $this->parts,
			loadSchema: $this->loadSchema(...),
			annotationFor: $this->lifecycleAnnotationFor(...)
		);
	}//end __construct()


	/**
	 * Apply a named transition to an object.
	 *
	 * When the transition declares `inputs`, the (optional) `$data` payload is
	 * validated against that allowlist and the accepted values are merged into
	 * the SAME write that flips the lifecycle field — so pre-save listeners
	 * (ObjectUpdatingEvent) observe the status change and the inputs together,
	 * and the normal schema validation / readOnly enforcement applies to them.
	 *
	 * @param string $objectId Object id/uuid/slug.
	 * @param string $action Transition action name.
	 * @param array<string, mixed> $data Optional input values for the transition's declared `inputs`.
	 * @param IUser|null $actor The user the move is made as, for the permission checks, the
	 *                          lifecycle guards and the audit entry; null for the session user.
	 *                          A bulk job passes the user who started it, since its worker
	 *                          may hold no session user or another one. The move runs
	 *                          through ObjectService::runAs(), so every reader of the session
	 *                          user agrees on who acts; nothing is granted.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @throws RuntimeException When the object/schema/transition is missing,
	 *                          the action is not allowed from the current
	 *                          state, or the underlying save is rejected.
	 * @throws NotAuthorizedException When the caller lacks `update` permission
	 *                          on the object.
	 * @throws InvalidTransitionInputException When `$data` contains a key the
	 *                          transition does not declare, or a `required`
	 *                          input is absent or empty-string.
	 * @throws \Exception When the save path refuses the merged write — schema
	 *                          validation, readOnly enforcement or a vetoing
	 *                          hook ({@see HookStoppedException}) — exactly as
	 *                          it would refuse any other object write.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function transition(string $objectId, string $action, array $data = [], ?IUser $actor = null): ObjectEntity {
		// OPEN THE AUTOMATIC-TRANSITION BOUNDARY around the whole transition,
		// not around its save: this transition's own `ObjectTransitionedEvent`
		// is dispatched after the save returns, and a listener must see the
		// named move before any automatic move that followed from it. Leaving
		// the OUTERMOST boundary drains, so the entity answered here is the one
		// the last automatic move produced, when there was one.
		$command = new TransitionCommand(objectId: $objectId, submission: new TransitionSubmission(action: $action, data: $data));
		$move = fn (): ObjectEntity => $this->writeBoundary->around(
			write: fn (): ObjectEntity => $this->applier->apply(command: $command)
		);
		if ($actor === null) {
			return $move();
		}

		// The whole move, automatic moves after it included, as the actor
		// (records-bulk-transition D-1).
		return $this->objectService->runAs($actor, $move);
	}//end transition()

	/**
	 * Apply a named transition as the system, after the calling app approved the caller itself.
	 *
	 * For app code whose own check has already decided the session user may
	 * make this move, on an object that user holds no right on. learniq's
	 * course evaluation answer is the case that asked for it: the learner may
	 * submit their answer because learniq found their open invitation, but no
	 * learner may read or update response rows, and granting them that only
	 * to let the transition pass was an access hole (DECISIONS row 63).
	 *
	 * WHAT IS SKIPPED, and nothing more: OpenRegister's own read check on the
	 * subject (the find runs without RBAC and without the organisation
	 * filter), its `update` check on the subject, and RBAC and the
	 * organisation filter on the save that flips the lifecycle field.
	 *
	 * WHAT STILL RUNS: everything the transition itself declares. The save
	 * still dispatches ObjectUpdatingEvent, so the lifecycle validator still
	 * refuses an undeclared move, still applies the transition's
	 * `authorization` and `condition`, and still runs its `requires` guard
	 * with the session user (the real caller, never "system"). The declared
	 * `actions[]` and the transitioned event run as for any transition, with
	 * the real caller as their user.
	 *
	 * WHAT IS RECORDED: the audit row keeps the real caller as its user and
	 * carries `transitionAsSystem: {app}` in its change set, and an info line
	 * names the app, the caller, the object and the action.
	 *
	 * 🔴 NOT REACHABLE FROM THE HTTP API. This is a separate method, not a
	 * flag on transition(), so no request parameter can select it, and no
	 * controller calls it (TransitionEngineAsSystemTest pins that structurally).
	 * Call it only after your own code has checked the caller; never pass a
	 * decision a client made.
	 *
	 * @param string $objectId Object id/uuid/slug.
	 * @param string $action Transition action name.
	 * @param string $app The id of the app taking responsibility for the caller check.
	 * @param array<string, mixed> $data Optional input values for the transition's declared `inputs`.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @throws InvalidArgumentException When `$app` is empty.
	 * @throws RuntimeException As transition() does, including a guard refusal.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function transitionAsSystem(string $objectId, string $action, string $app, array $data = []): ObjectEntity {
		$command = new TransitionCommand(objectId: $objectId, submission: new TransitionSubmission(action: $action, data: $data));
		return $this->transitionApprovedBy(command: $command, app: $app);
	}//end transitionAsSystem()

	/**
	 * Apply a named transition as the system, for transitionAsSystem() only.
	 *
	 * Private, so no controller and no other class can reach the system path
	 * except through {@see transitionAsSystem()}.
	 *
	 * @param TransitionCommand $command The object id, the action and its input values.
	 * @param string $app The id of the app taking responsibility for the caller check.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @throws InvalidArgumentException When `$app` is empty.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function transitionApprovedBy(TransitionCommand $command, string $app): ObjectEntity {
		$app = trim($app);
		if ($app === '') {
			throw new InvalidArgumentException('A transition run as the system must name the app that approved the caller.');
		}

		return $this->writeBoundary->around(
			write: fn (): ObjectEntity => $this->applier->apply(command: $command, asSystemFor: $app)
		);
	}//end transitionApprovedBy()














	/**
	 * List actions whose `from` includes the object's current lifecycle value.
	 *
	 * @param string $objectId Object id/uuid/slug.
	 *
	 * Every entry carries the transition's declared `inputs` in the contract's
	 * own shape (`[{field, required}]`), EMPTY rather than absent when the
	 * transition declares none: empty is the positive statement "this
	 * transition accepts no payload", which is exactly what the allowlist in
	 * {@see resolveTransitionInputs()} enforces.
	 *
	 * Three modes answer this question. A static `transitions` map is read
	 * here; a `provider` tag delegates to the app that owns the state
	 * machine; a `graph` block derives moves from FK-scoped siblings. Static
	 * wins over both delegating modes wherever more than one is declared.
	 *
	 * @return list<array{action:string,to:string,requires:?string,description:?string,inputs:list<array{field:string,required:bool,label?:string,options?:list<array{value:string,label:string}>}>,label?:string,blocked?:bool}>
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) RBAC check + missing-object guard + annotation-absent
	 * guard + per-transition from/requires/description checks each add one branch; none can be removed
	 * without losing safety or fidelity.
	 * @SuppressWarnings(PHPMD.NPathComplexity)      RBAC check + missing-object guard + annotation-absent
	 * guard + per-transition from/requires/description checks each add one branch; none can be removed
	 * without losing safety or fidelity.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-available-actions-response-must-publish-each-actions-declared-inputs
	 */
	#[\Override]
	public function availableActions(string $objectId): array {
		$object = $this->parts->subjects->find(objectId: $objectId);

		$schema = $this->loadSchema(object: $object);
		if ($schema === null) {
			return [];
		}

		// Only callers with `read` permission on the object can enumerate
		// available actions — the response would otherwise leak the
		// object's current lifecycle state to anyone who could guess the id.
		$this->assertMayReadActions(schema: $schema, object: $object, objectId: $objectId);

		$annotation = $this->lifecycleAnnotationFor(schema: $schema, object: $object);
		if ($annotation === null) {
			return [];
		}

		return $this->actionsFromAnnotation(annotation: $annotation, object: $object);
	}//end availableActions()

	/**
	 * The actions a lifecycle annotation offers on an object the caller may read.
	 *
	 * @param array<string, mixed> $annotation The schema's lifecycle annotation.
	 * @param ObjectEntity         $object     The object the actions are asked for.
	 *
	 * @return list<array<string, mixed>> The actions, in the shape availableActions() returns.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function actionsFromAnnotation(array $annotation, ObjectEntity $object): array {
		$field = (string)($annotation['field'] ?? ($annotation['property'] ?? ''));
		$transitions = (array)($annotation['transitions'] ?? []);

		// Static transitions take precedence. When no non-empty static map is
		// declared, fall through to the delegating modes in declaration order:
		// `provider` (the app answers) before `graph` (FK-scoped siblings at
		// runtime). Mode selection & precedence: a schema that declares a
		// static map keeps it, whatever else it says, so an annotation that
		// grows a second mode never silently loses the transitions it had.
		if ($transitions === []) {
			$delegated = $this->delegatedActions(annotation: $annotation, object: $object);
			if ($delegated !== null) {
				return $delegated;
			}
		}

		$data = $object->getObject();
		$available = $this->parts->staticMode->actions(transitions: $transitions, current: (string)($data[$field] ?? ''));

		return $this->edges->withVerdicts(annotation: $annotation, available: $available, object: $data);
	}//end actionsFromAnnotation()

	/**
	 * Refuse a caller without `read` permission on the object.
	 *
	 * The actions response would otherwise leak the object's current
	 * lifecycle state to anyone who could guess the id.
	 *
	 * @param Schema       $schema   The object's schema.
	 * @param ObjectEntity $object   The object.
	 * @param string       $objectId The id the caller asked for, as named in the refusal.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the session user may not read the object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function assertMayReadActions(Schema $schema, ObjectEntity $object, string $objectId): void {
		if ($this->mayReadActions(schema: $schema, object: $object) === false) {
			throw new NotAuthorizedException(
				message: sprintf(
					'You do not have permission to read object "%s".',
					$objectId
				)
			);
		}
	}//end assertMayReadActions()


	/**
	 * Whether the session user may read the object (RBAC), and so enumerate its actions.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object whose actions are listed.
	 *
	 * @return bool
	 */
	private function mayReadActions(Schema $schema, ObjectEntity $object): bool {
		return $this->parts->permission->may(schema: $schema, object: $object, action: 'read');
	}//end mayReadActions()

	/**
	 * The actions of a delegating mode: `provider` (the app answers) before
	 * `graph` (FK-scoped siblings at runtime). Null when neither is declared.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param ObjectEntity         $object     The object whose actions are listed.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	private function delegatedActions(array $annotation, ObjectEntity $object): ?array {
		$provider = trim((string)($annotation['provider'] ?? ''));
		if ($provider !== '') {
			return $this->parts->providerMode->actions(object: $object, tag: $provider);
		}

		$graph = (array)($annotation['graph'] ?? []);
		if ($graph !== []) {
			$field = (string)($annotation['field'] ?? ($annotation['property'] ?? ''));
			return $this->parts->graphMode->actions(object: $object, graph: $graph, field: $field);
		}

		return null;
	}//end delegatedActions()



	/**
	 * A transition's declared `inputs`, normalised to the contract's shape.
	 *
	 * Null when the schema declares no lifecycle annotation or no static
	 * transition of that name, so a caller can tell "declares nothing" (an
	 * empty list) from "no such transition". Graph-mode schemas declare no
	 * static transitions and therefore answer null for every action; their
	 * derived `move-to-*` actions accept no payload, which is what
	 * {@see availableActions()} publishes for them.
	 *
	 * The second consumer of the contract, next to the write path: a
	 * user-task step that names an action inherits this list as its form,
	 * verbatim, so a schema change and a form change are the same edit.
	 *
	 * @param Schema $schema The schema whose lifecycle declares the transition.
	 * @param string $action The transition action name.
	 *
	 * @return list<array{field:string,required:bool,label?:string,options?:list<array{value:string,label:string}>}>|null Null when undeclared.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 */
	public function declaredInputs(Schema $schema, string $action): ?array {
		$annotation = $this->getLifecycleAnnotation(schema: $schema);
		if ($annotation === null) {
			return null;
		}

		return $this->parts->staticMode->declaredInputs(annotation: $annotation, action: $action);
	}//end declaredInputs()

	/**
	 * Validate a transition `data` payload against the declared `inputs` allowlist.
	 *
	 * A transition may declare `inputs: [{"field": "<propertyName>", "required": true|false}, ...]`
	 * on its `x-openregister-lifecycle.transitions.<action>` block. Only declared
	 * fields are accepted from the payload; anything else is rejected — a
	 * transition with no `inputs` therefore rejects ANY payload, keeping today's
	 * behaviour for schemas that never opted in. The accepted values are NOT
	 * validated here against the property definitions: they are merged into the
	 * carrying object write, so the standard save-path validation (and readOnly
	 * enforcement) applies to them exactly like any other object write.
	 *
	 * Public since the task form became its second caller: a user-task
	 * completion that carries field values runs THIS allowlist over its
	 * payload before writing the subject object, so the form layer never
	 * grows a validator of its own. The signature and the throws are the
	 * write path's, unchanged; a test asserts both callers refuse the same
	 * payloads identically.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 * @param array<string, mixed> $data The caller-supplied payload.
	 * @param string $action The transition action name, for error messages.
	 *
	 * @return array<string, mixed> The accepted field => value pairs to merge into the write.
	 *
	 * @throws InvalidTransitionInputException When `$data` contains an undeclared
	 *                          key, or a `required` input is absent or empty-string.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 */
	public function resolveTransitionInputs(array $inputs, array $data, string $action): array {
		return $this->parts->inputs->accept(inputs: $inputs, submission: new TransitionSubmission(action: $action, data: $data));
	}//end resolveTransitionInputs()


	/**
	 * Load the schema referenced by an object, returning null on failure.
	 *
	 * @param ObjectEntity $object The object whose schema should be resolved.
	 *
	 * @return Schema|null The resolved schema, or null when missing/unresolvable.
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$schemaRef = $object->getSchema();
		if ($schemaRef === null || $schemaRef === '') {
			return null;
		}

		try {
			return $this->schemaMapper->find($schemaRef, _multitenancy: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end loadSchema()

	/**
	 * The lifecycle annotation as it applies to one object.
	 *
	 * In edges mode the object's definition's edges stand in for `transitions`,
	 * so the named move and the available actions are the static path's own
	 * code. No definition, two, or no resolver leave `transitions` empty: no
	 * action is offered and a named move is "not declared". The listeners on
	 * the save path refuse the write with the specific code.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed>|null The annotation, or null when absent.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function lifecycleAnnotationFor(Schema $schema, ObjectEntity $object): ?array {
		return $this->edges->annotationFor(annotation: $this->getLifecycleAnnotation(schema: $schema), object: $object);
	}//end lifecycleAnnotationFor()

	/**
	 * Pull the `x-openregister-lifecycle` annotation off a schema.
	 *
	 * @param Schema $schema The schema to inspect.
	 *
	 * @return array<string, mixed>|null The decoded annotation, or null when absent.
	 */
	private function getLifecycleAnnotation(Schema $schema): ?array {
		$config = ($schema->getConfiguration() ?? []);
		$annotation = ($config['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === true) {
			return $annotation;
		}

		return null;
	}//end getLifecycleAnnotation()
}//end class
