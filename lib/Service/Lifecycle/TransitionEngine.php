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

use OCA\OpenRegister\Lifecycle\LifecycleActionProviderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Exception\LifecycleProviderException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\TransitionGate;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;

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
 * them across classes would duplicate `publishedInputs()` and let the shape
 * a client reads drift per mode, which is the failure this change exists to
 * avoid. Graph-mode derivation is the extractable block if the class grows
 * again; it is left alone here so the provider change stays readable as a
 * diff.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) The two helpers past the threshold
 * (`inputPresentation()`, `publishedOptions()`) shape the published `inputs`
 * contract, and live beside `publishedInputs()` for the reason above: one
 * place decides what a client is told a transition asks for.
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
	 * Dispatches ObjectTransitionedEvent for a committed move.
	 *
	 * @var TransitionAnnouncer
	 */
	private readonly TransitionAnnouncer $announcer;

	/**
	 * Resolves the acting user.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Logger for post-commit listener failures.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Resolves the reader's language for per-language action labels.
	 *
	 * @var IFactory|null
	 */
	private readonly ?IFactory $l10nFactory;

	/**
	 * Resolves a string-or-per-language-map action label to the reader's text.
	 *
	 * @var LifecycleLabelText
	 */
	private readonly LifecycleLabelText $labelText;

	/**
	 * The path rules of the `inputs` allowlist.
	 *
	 * @var TransitionInputPaths
	 */
	private readonly TransitionInputPaths $inputPaths;

	/**
	 * Names the transition for the listeners and wraps the automatic-transition pass.
	 *
	 * @var LifecycleWriteBoundary
	 */
	private readonly LifecycleWriteBoundary $writeBoundary;

	/**
	 * Resolves a provider-mode annotation's provider tag.
	 *
	 * @var LifecycleActionProviderRegistry
	 */
	private readonly LifecycleActionProviderRegistry $providerRegistry;

	/**
	 * The graph-mode forms, side moves and reopen.
	 *
	 * @var GraphMoveCatalogue
	 */
	private readonly GraphMoveCatalogue $graphMoves;

	/**
	 * Reads an edges-mode lifecycle's transitions off the object's definition.
	 *
	 * @var LifecycleEdgeResolver|null
	 */
	private readonly ?LifecycleEdgeResolver $edgeResolver;

	/**
	 * Marks an edges-mode move its guard refuses the reader as blocked.
	 *
	 * @var LifecycleEdgeVerdicts|null
	 */
	private readonly ?LifecycleEdgeVerdicts $edgeVerdicts;

	/**
	 * The access guard every transition passes.
	 *
	 * @var ObjectAccessInterface
	 */
	private readonly ObjectAccessInterface $permissionHandler;

	/**
	 * Puts decoded string-typed values back as text before the save.
	 *
	 * @var StringTypedValuesRestorerInterface|null
	 */
	private readonly ?StringTypedValuesRestorerInterface $stringTypes;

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
		$this->permissionHandler = $services->permissionHandler;
		$this->stringTypes = $services->stringTypes;
		$this->objectService = $subjects->objectService;
		$this->schemaMapper = $subjects->catalog->schemas();
		$this->userSession = $platform->userSession;
		$this->logger = $platform->logger;
		$this->l10nFactory = $platform->l10nFactory;
		$this->inputPaths = new TransitionInputPaths();
		$this->writeBoundary = $dispatch->writeBoundary;
		$this->providerRegistry = $dispatch->providerRegistry;
		$this->edgeResolver = $dispatch->edgeResolver;
		$this->edgeVerdicts = $dispatch->edgeVerdicts;
		$this->graphMoves = new GraphMoveCatalogue();
		$this->labelText = new LifecycleLabelText();
		$this->announcer = $this->announcerFor(services: $services);
	}//end __construct()

	/**
	 * The announcer that dispatches `ObjectTransitionedEvent` after a committed move.
	 *
	 * @param TransitionEngineServices $services The subjects, the dispatch and the platform.
	 *
	 * @return TransitionAnnouncer
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function announcerFor(TransitionEngineServices $services): TransitionAnnouncer {
		$platform = $services->platform;
		return new TransitionAnnouncer(
			eventDispatcher: $services->dispatch->eventDispatcher,
			userSession: $platform->userSession,
			writeBoundary: $services->dispatch->writeBoundary,
			scope: new TransitionEventScope(
				registerMapper: $services->subjects->catalog->registers(),
				schemaMapper: $this->schemaMapper,
				appConfig: $platform->appConfig,
				logger: $platform->logger
			),
			logger: $platform->logger
		);
	}//end announcerFor()

	/**
	 * Dispatch `ObjectTransitionedEvent` without letting a listener undo the write.
	 *
	 * The announcer holds the rule (a listener that throws is logged and never
	 * fails the committed move), the scope and the actor, so a plain save that
	 * moved the object along a declared transition announces it the same way.
	 *
	 * @param ObjectEntity $object The saved object, in its post-transition state.
	 * @param TransitionMove $move The action applied and the states it moved between.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function dispatchTransitioned(ObjectEntity $object, TransitionMove $move): void {
		$this->announcer->announce(object: $object, move: $move);
	}//end dispatchTransitioned()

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
			write: fn (): ObjectEntity => $this->applyTransition(command: $command)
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
			write: fn (): ObjectEntity => $this->applyTransition(command: $command, asSystemFor: $app)
		);
	}//end transitionApprovedBy()

	/**
	 * Resolve the object/schema/annotation a transition acts on, guarding presence and permission.
	 *
	 * Extracted from {@see applyTransition()} to keep its own mode/transition/from-state
	 * branching separate from "can this call proceed at all".
	 *
	 * @param string $objectId Object id/uuid/slug.
	 * @param bool $asSystem True on the system path: skip the read and `update` checks.
	 *
	 * @return array{object: ObjectEntity, schema: Schema, annotation: array<string, mixed>}
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag selects the system path, which
	 * only transitionAsSystem() sets; two copies of this method would drift.
	 */
	private function resolveTransitionSubject(string $objectId, bool $asSystem = false): array {
		$object = $this->findVisibleSubject(objectId: $objectId, asSystem: $asSystem);
		$schema = $this->requireSchema(object: $object);

		// Per-object RBAC: a transition mutates the lifecycle field, so the
		// caller MUST hold `update` permission on this object. Gated explicitly
		// (rather than relying solely on saveObject()'s own RBAC pass) so a
		// denial surfaces as a clear 403 before the annotation lookup runs.
		// On the system path the calling app has made this decision itself
		// (see transitionAsSystem()), so OpenRegister's own check is skipped.
		if ($asSystem === false && $this->callerMayUpdate(object: $object, schema: $schema) === false) {
			throw new NotAuthorizedException(
				message: sprintf(
					'You do not have permission to transition object "%s".',
					$objectId
				)
			);
		}

		$annotation = $this->requireLifecycleAnnotation(schema: $schema, object: $object);

		return ['object' => $object, 'schema' => $schema, 'annotation' => $annotation];
	}//end resolveTransitionSubject()

	/**
	 * The object's schema; throws when it cannot be resolved.
	 *
	 * @param ObjectEntity $object The object to transition.
	 *
	 * @return Schema The schema.
	 *
	 * @throws RuntimeException When the schema cannot be resolved.
	 */
	private function requireSchema(ObjectEntity $object): Schema {
		$schema = $this->loadSchema(object: $object);
		if ($schema === null) {
			throw new RuntimeException('Object schema could not be resolved.');
		}

		return $schema;
	}//end requireSchema()

	/**
	 * Whether the signed-in caller holds `update` permission on the object.
	 *
	 * @param ObjectEntity $object The object to transition.
	 * @param Schema       $schema Its schema.
	 *
	 * @return bool True when the caller may update it.
	 */
	private function callerMayUpdate(ObjectEntity $object, Schema $schema): bool {
		return $this->permissionHandler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'update'))
				->askedBy(userId: $this->userSession->getUser()?->getUID(), objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		);
	}//end callerMayUpdate()

	/**
	 * The schema's lifecycle annotation for this object; throws when the schema declares none.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The lifecycle annotation.
	 *
	 * @throws RuntimeException When the schema has no x-openregister-lifecycle.
	 */
	private function requireLifecycleAnnotation(Schema $schema, ObjectEntity $object): array {
		$annotation = $this->lifecycleAnnotationFor(schema: $schema, object: $object);
		if ($annotation === null) {
			throw new RuntimeException(
				sprintf('Schema "%s" does not declare x-openregister-lifecycle.', (string)$schema->getSlug())
			);
		}

		return $annotation;
	}//end requireLifecycleAnnotation()

	/**
	 * Load the object a lifecycle call acts on, as the CALLER sees it.
	 *
	 * `ObjectService::find()` is RBAC-filtered and refuses an object the caller
	 * may not read in two ways: the id-only cross-table lookup drops the row
	 * and throws OCP's `DoesNotExistException`, and a schema-level read denial
	 * throws `NotAuthorizedException`. Neither is a `RuntimeException`, so the
	 * first escaped `TransitionController` as an HTTP 500 and the second
	 * answered 403, confirming the object exists.
	 *
	 * Both now read as "not found", exactly like an object that is not there.
	 * That is what `GET /api/objects/{register}/{schema}/{id}` answers for an
	 * object the caller cannot see (404 for both, deliberately, so existence
	 * does not leak), and the lifecycle endpoints must not leak what the read
	 * endpoint hides. The `update` denial on an object the caller CAN see stays
	 * a 403 in {@see resolveTransitionSubject()}.
	 *
	 * @param string $objectId Object id/uuid/slug.
	 * @param bool $asSystem True on the system path: read without RBAC and the organisation filter.
	 *
	 * @return ObjectEntity The object, readable by the caller (or by the system, on the system path).
	 *
	 * @throws LifecycleSubjectNotFoundException When the object does not exist
	 *                                           or the caller may not read it.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Set only on the system path, see transitionAsSystem().
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function findVisibleSubject(string $objectId, bool $asSystem = false): ObjectEntity {
		$notFound = sprintf('Object "%s" not found.', $objectId);

		try {
			$object = $this->lookUp(objectId: $objectId, asSystem: $asSystem);
		} catch (DoesNotExistException | NotAuthorizedException $e) {
			throw new LifecycleSubjectNotFoundException(message: $notFound, previous: $e);
		}

		if ($object === null) {
			// A distinct type, still a RuntimeException: the write endpoint has
			// to tell "this object is gone" (404) apart from "this move was
			// refused" (422) and "the provider broke" (502), and those first two
			// shared a status code until this type existed.
			throw new LifecycleSubjectNotFoundException(message: $notFound);
		}

		return $object;
	}//end findVisibleSubject()

	/**
	 * Reads the subject as a lookup, with the caller's rights unless read as the system.
	 *
	 * @param string $objectId The subject's id.
	 * @param bool   $asSystem Whether to read past RBAC and multitenancy.
	 *
	 * @return ObjectEntity|null The subject, or null when the read finds nothing.
	 *
	 * @throws DoesNotExistException When the subject does not exist.
	 * @throws NotAuthorizedException When the caller may not read it.
	 */
	private function lookUp(string $objectId, bool $asSystem): ?ObjectEntity {
		return (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $objectId,
			_rbac: ($asSystem === false),
			_multitenancy: ($asSystem === false)
		));
	}//end lookUp()

	/**
	 * Apply a named transition, without the automatic-transition boundary.
	 *
	 * The whole of the pre-existing `transition()` body, split out so the boundary
	 * wraps it in one place and nothing inside can return past the drain.
	 *
	 * @param TransitionCommand $command The object id, the action and its input values.
	 * @param string|null $asSystemFor The app a system transition runs for, null for an ordinary one.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 */
	private function applyTransition(TransitionCommand $command, ?string $asSystemFor = null): ObjectEntity {
		$asSystem = ($asSystemFor !== null);
		$subject = $this->resolveTransitionSubject(objectId: $command->objectId, asSystem: $asSystem);
		$action = $command->submission->action;
		$run = new TransitionRun(
			request: new TransitionRequest(object: $subject['object'], action: $action, data: $command->submission->data, asSystem: $asSystem),
			annotation: $subject['annotation']
		);
		if ($asSystemFor === null) {
			return $this->applyToSubject(run: $run);
		}

		return $this->applyAsSystemFor(run: $run, app: $asSystemFor);
	}//end applyTransition()

	/**
	 * Apply a transition as the system on behalf of an app, logged.
	 *
	 * OpenRegister's own read and update checks are skipped; the transition's guard still runs.
	 *
	 * @param TransitionRun $run The transition, its subject resolved as the system.
	 * @param string        $app The app the transition runs on behalf of.
	 *
	 * @return ObjectEntity The transitioned object.
	 */
	private function applyAsSystemFor(TransitionRun $run, string $app): ObjectEntity {
		$this->logger->info(
			'[TransitionEngine] Transition run as the system on behalf of an app; '
			. 'OpenRegister\'s own read and update checks were skipped, the transition\'s guard still runs.',
			$this->systemRunContext(run: $run, app: $app)
		);

		return $this->writeBoundary->runningAsSystem(
			approval: new SystemApproval(app: $app, uuid: (string)$run->request->object->getUuid()),
			write: fn (): ObjectEntity => $this->applyToSubject(run: $run)
		);
	}//end applyAsSystemFor()

	/**
	 * The log context of a transition run as the system on behalf of an app.
	 *
	 * @param TransitionRun $run The transition.
	 * @param string        $app The app the transition runs on behalf of.
	 *
	 * @return array<string, mixed>
	 */
	private function systemRunContext(TransitionRun $run, string $app): array {
		return [
			'app' => 'openregister',
			'onBehalfOfApp' => $app,
			'caller' => $this->userSession->getUser()?->getUID(),
			'uuid' => (string)$run->request->object->getUuid(),
			'action' => $run->request->action,
		];
	}//end systemRunContext()

	/**
	 * The object data with the string-typed values the read decoded put back as text.
	 *
	 * The magic-table read decodes a `type: string` value that holds a JSON array or
	 * object (Core's SchemaTypeConverter::convertString()), so a transition that saved the
	 * object as read fed that array to validation, which refused the whole transition
	 * ("should be type 'string or null' but is 'object'"). This is the rule the PATCH
	 * path applies (ObjectService::patchedBody()): only keys the transition did not
	 * write are restored, so an input the caller sent keeps its own validation.
	 * Without a schema (or without the restorer) the data is left as it is, and the refusal stays loud.
	 *
	 * @param TransitionRun        $run        The transition: its object as read, the caller's inputs and the lifecycle field.
	 * @param array<string, mixed> $objectData The data about to be saved.
	 *
	 * @return array<string, mixed> The data to save.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	private function withStringTypesRestored(TransitionRun $run, array $objectData): array {
		$schema = $this->loadSchema(object: $run->request->object);
		if ($schema === null || $this->stringTypes === null) {
			return $objectData;
		}

		// The keys this transition writes: the caller's inputs and the lifecycle field.
		$touched = array_merge((array)$run->request->data, [$run->field() => true]);

		return $this->stringTypes->restoreStringTypedValues(
			data: $objectData,
			properties: array_diff_key($schema->getProperties(), $touched)
		);
	}//end withStringTypesRestored()

	/**
	 * Apply a named transition to a subject already resolved and cleared.
	 *
	 * @param TransitionRun $run The object, the action, its payload and path, and the lifecycle
	 *                           annotation. On the system path the writes skip RBAC and the
	 *                           organisation filter.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyToSubject(TransitionRun $run): ObjectEntity {
		$transitions = (array)($run->annotation['transitions'] ?? []);

		// Static transitions take precedence; a delegating mode answers only
		// when no non-empty static map is declared.
		if ($transitions === []) {
			$delegated = $this->applyDelegatedTransition(run: $run);
			if ($delegated !== null) {
				return $delegated;
			}
		}

		return $this->applyStaticTransition(run: $run);
	}//end applyToSubject()

	/**
	 * Apply the declared static transition: write its target state, save, and announce the move.
	 *
	 * @param TransitionRun $run The object, the action, its payload and path, and the lifecycle annotation.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyStaticTransition(TransitionRun $run): ObjectEntity {
		$spec = $this->declaredStaticTransition(run: $run);
		$move = self::staticMove(run: $run, spec: $spec);

		$objectData = $this->staticMoveData(run: $run, spec: $spec);
		$saved      = $this->saveTransitionedData(request: $run->request, objectData: $objectData);

		$this->dispatchTransitioned(object: $saved, move: $move);

		return $saved;
	}//end applyStaticTransition()

	/**
	 * The move a static transition makes: the action, the state it leaves, and the declared target state.
	 *
	 * Read before the save, so `from` is the object's state as the caller saw it.
	 *
	 * @param TransitionRun        $run  The object, the requested action and the lifecycle annotation.
	 * @param array<string, mixed> $spec The declared static transition.
	 *
	 * @return TransitionMove The move to announce once the object is saved.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function staticMove(TransitionRun $run, array $spec): TransitionMove {
		return new TransitionMove(
			action: $run->request->action,
			from: $run->currentState(),
			to: (string)($spec['to'] ?? '')
		);
	}//end staticMove()

	/**
	 * The object data a static move saves: accepted inputs, then the lifecycle field.
	 *
	 * The payload is validated against the transition's `inputs` allowlist and
	 * the accepted values are merged BEFORE the lifecycle field flips, so the
	 * status write always wins and both land in the same save. The validator
	 * listener re-checks the transition on save; the guard (if any) runs there
	 * too. The read decoded every string-typed value that holds JSON text; the
	 * ones this transition did not touch go back as text before the save validates.
	 *
	 * @param TransitionRun        $run  The object (whose current data the move starts from), the action and its
	 *                                   payload, and the annotation.
	 * @param array<string, mixed> $spec The declared static transition.
	 *
	 * @return array<string, mixed> The data to save.
	 *
	 * @throws InvalidTransitionInputException When the payload holds a key the transition's inputs do not name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function staticMoveData(TransitionRun $run, array $spec): array {
		$field       = $run->field();
		$targetState = (string)($spec['to'] ?? '');

		$objectData = $this->withAcceptedInputs(run: $run, spec: $spec);

		$objectData[$field] = $targetState;

		return $this->withStringTypesRestored(run: $run, objectData: $objectData);
	}//end staticMoveData()

	/**
	 * The declared static transition for the action, refused when the schema does
	 * not declare it or the object's current state is not one it leaves from.
	 *
	 * @param TransitionRun $run The object, the requested action and the lifecycle annotation.
	 *
	 * @return array<string, mixed> The transition's declaration.
	 *
	 * @throws RuntimeException When the action is undeclared or not allowed from the current state.
	 */
	private function declaredStaticTransition(TransitionRun $run): array {
		$spec = self::declaredTransitionSpec(run: $run);
		self::assertLeavesCurrentState(run: $run, spec: $spec);

		return $spec;
	}//end declaredStaticTransition()

	/**
	 * The schema's declaration of the requested action in its static transition map.
	 *
	 * @param TransitionRun $run The requested action and the lifecycle annotation.
	 *
	 * @return array<string, mixed> The transition's declaration.
	 *
	 * @throws RuntimeException When the schema does not declare the action as a transition.
	 */
	private static function declaredTransitionSpec(TransitionRun $run): array {
		$transitions = (array)($run->annotation['transitions'] ?? []);
		$action      = $run->request->action;

		if (isset($transitions[$action]) === false || is_array($transitions[$action]) === false) {
			throw new RuntimeException(
				sprintf('Transition "%s" is not declared on this schema.', $action)
			);
		}

		return $transitions[$action];
	}//end declaredTransitionSpec()

	/**
	 * Refuse a declared transition that does not leave from the object's current state.
	 *
	 * @param TransitionRun        $run  The object and the requested action.
	 * @param array<string, mixed> $spec The declared static transition.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the current state is not one of the transition's `from` states.
	 */
	private static function assertLeavesCurrentState(TransitionRun $run, array $spec): void {
		$currentValue = $run->currentState();
		if (in_array($currentValue, (array)($spec['from'] ?? []), true) === true) {
			return;
		}

		throw new RuntimeException(
			sprintf(
				'Transition "%s" is not allowed from current state "%s".',
				$run->request->action,
				$currentValue
			)
		);
	}//end assertLeavesCurrentState()

	/**
	 * Save the transitioned object data as the session user, naming the action for the listeners.
	 *
	 * @param TransitionRequest    $request    The transition asked for (object, action, system path).
	 * @param array<string, mixed> $objectData The object data with the lifecycle field flipped.
	 *
	 * @return ObjectEntity The saved object.
	 */
	private function saveTransitionedData(TransitionRequest $request, array $objectData): ObjectEntity {
		// Snapshot the session user at the transition boundary and forward it
		// explicitly to the save path, so the @self.folder check uses the SAME
		// identity that authorised this transition. Note this does NOT rescue
		// the null-session case: with no session user $actingUser is null and
		// the downstream check default-denies — as intended (PR #1431 4th-pass).
		$actingUser = $this->userSession->getUser();

		// Name the transition for the listeners. They see only object data and
		// would otherwise pick the first transition with this from/to pair,
		// judging and acting on a twin rather than the action asked for.
		return $this->writeBoundary->declaringAction(
			request: $request,
			write: fn (): ObjectEntity => $this->objectService->saveObject(
				object: $objectData,
				options: self::saveOptions(request: $request, actingUser: $actingUser),
				_rbac: ($request->asSystem === false),
				_multitenancy: ($request->asSystem === false)
			)
		);
	}//end saveTransitionedData()

	/**
	 * The save options for a transitioned object: its own register, schema and uuid, saved as the acting user.
	 *
	 * @param TransitionRequest $request    The requested action and the object.
	 * @param IUser|null        $actingUser The session user snapshotted at the transition boundary.
	 *
	 * @return ObjectSaveOptions The save options.
	 */
	private static function saveOptions(TransitionRequest $request, ?IUser $actingUser): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $request->object->getRegister(), schema: $request->object->getSchema()),
			uuid: $request->object->getUuid(),
			actor: new SaveActor(currentUser: $actingUser)
		);
	}//end saveOptions()

	/**
	 * Apply the transition through a delegating mode, when the annotation declares one.
	 *
	 * Resolves in the SAME order the read path resolves it: `provider` (the
	 * app owns the state machine) before `graph` (FK-scoped siblings at
	 * runtime). The two paths must agree here or a schema can be offered moves
	 * by one mode and judged by another, which is the disagreement a user
	 * meets as a stage that highlights and then fails.
	 *
	 * Answers null when neither mode is declared, which is the caller's signal
	 * to fall through to the static map. Null rather than a boolean flag
	 * because both modes answer with the saved entity, so there is nothing to
	 * return separately.
	 *
	 * @param TransitionRun $run The object, action, payload and path of the move, and the
	 *                           `x-openregister-lifecycle` block.
	 *
	 * @return ObjectEntity|null The saved object, or null when no delegating mode is declared.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyDelegatedTransition(TransitionRun $run): ?ObjectEntity {
		$provider = trim((string)($run->annotation['provider'] ?? ''));
		if ($provider !== '') {
			return $this->applyProviderTransition(run: $run, tag: $provider);
		}

		$graph = (array)($run->annotation['graph'] ?? []);
		if ($graph !== []) {
			return $this->applyGraphTransition(run: $run, graph: new LifecycleGraphBlock(block: $graph, field: $run->field()));
		}

		return null;
	}//end applyDelegatedTransition()

	/**
	 * Hand a provider-mode transition to the app that owns the state machine.
	 *
	 * THE PROVIDER PERFORMS THE WRITE. OpenRegister resolves the tag, hands
	 * over the object, the caller and the payload, and then re-reads. It does
	 * not mutate the lifecycle field itself and it does not call
	 * `saveObject()`. An app whose state machine is data owns more than the
	 * field the status lands in — dossiq's `StatusTransitionService::execute()`
	 * re-evaluates the transition's guards, takes an optimistic version lock,
	 * refuses a closing move that carries no result, writes the status record
	 * and dispatches the transition's side effects. A branch that took a new
	 * value back and saved it would strand every one of those.
	 *
	 * THE ACTION IS NOT RE-DERIVED HERE, deliberately. OpenRegister does not
	 * call `availableActions()` to check the posted action is one that was
	 * published: the provider re-validates with the same reader it answered
	 * the read with, so there is ONE authority. A check here would be a second
	 * derivation, and a second derivation is what eventually disagrees with
	 * the first. For the same reason `$data` is passed through untouched
	 * rather than allowlisted: the `inputs` a client was shown came from the
	 * provider, not from the schema, so the provider is the only thing that
	 * can say whether they were satisfied.
	 *
	 * NO WRITE-BOUNDARY DECLARATION, and not by omission. The static path
	 * calls {@see LifecycleWriteBoundary::declaringAction()} so the lifecycle
	 * listeners judge the named transition rather than the first one sharing
	 * its from/to pair. In provider mode there is no such name to look up: the
	 * annotation carries no `transitions` map, so the listeners have nothing
	 * to match and the declaration would tell them a name they cannot resolve.
	 * Worse, it would claim OpenRegister is applying a named transition to
	 * this uuid through its own save pipeline while in fact the app is writing
	 * — across several objects — and it would hold that claim open for the
	 * whole app call rather than around one save, which is precisely the
	 * widened frame `declaringAction()`'s `finally` exists to prevent. The
	 * enforcement the declaration supports has not been lost, it has moved:
	 * the provider re-validates the move itself. That is the difference from
	 * graph mode, which skips the declaration AND has nothing re-checking it,
	 * which is why graph mode is documented as unenforced and this is not.
	 *
	 * The automatic-transition boundary still frames the write: `transition()`
	 * wraps every mode in {@see LifecycleWriteBoundary::around()}, so a
	 * rule-driven move that follows from this one is still drained and still
	 * wins the entity that is answered.
	 *
	 * @param TransitionRun $run The object as it stood before the move, the action, the payload,
	 *                           the path (on the system path the re-read skips RBAC and the
	 *                           organisation filter) and the annotation naming the lifecycle
	 *                           field. The provider performs its own write and its own checks.
	 * @param string $tag The `provider` DI tag off the annotation.
	 *
	 * @return ObjectEntity The object re-read after the provider's write.
	 *
	 * @throws RuntimeException When the provider refuses the move.
	 * @throws LifecycleProviderException When the tag resolves to nothing, resolves to the wrong
	 *                          type, the provider fails unexpectedly, or the object cannot be
	 *                          re-read afterwards.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyProviderTransition(TransitionRun $run, string $tag): ObjectEntity {
		$request = $run->request;
		$from = $run->currentState();
		$report = $this->executeProvider(tag: $tag, request: $request);
		$saved = $this->reReadAfterProvider(tag: $tag, request: $request);

		$this->dispatchTransitioned(
			object: $saved,
			move: new TransitionMove(
				action: $request->action,
				from: $from,
				to: $this->providerTargetState(report: $report, stored: (string)($saved->getObject()[$run->field()] ?? ''))
			)
		);

		return $saved;
	}//end applyProviderTransition()

	/**
	 * Let the provider tagged on the annotation perform the move as the session user.
	 *
	 * @param string            $tag     The `provider` DI tag off the annotation.
	 * @param TransitionRequest $request The object, the action and the payload.
	 *
	 * @return array<string, mixed> The provider's report.
	 *
	 * @throws RuntimeException When the provider refuses the move.
	 * @throws LifecycleProviderException When the provider fails unexpectedly.
	 */
	private function executeProvider(string $tag, TransitionRequest $request): array {
		$provider = $this->providerRegistry->resolve(tag: $tag);

		try {
			return $this->runProvider(provider: $provider, request: $request);
		} catch (RuntimeException $e) {
			// THE APP SPEAKING, in the vocabulary the interface documents, so
			// nothing is wrapped and nothing is reclassified. An ordinary
			// RuntimeException is a refusal and reaches the caller as 422 with
			// the provider's own sentence; a LifecycleProviderException is a
			// declared breakage and reaches it as 502. Both are already the
			// type the controller maps, and rewriting either would turn "the
			// deadline has passed" into "the upstream is down" or the reverse.
			throw $e;
		} catch (Throwable $e) {
			// ANYTHING ELSE IS NOT A REFUSAL. A TypeError or an Error means
			// the provider failed in a way it never planned for, and reporting
			// that as 422 would tell a handler the move was considered and
			// declined when it was never considered at all.
			$this->logProviderFailure(call: ['tag' => $tag, 'request' => $request], failure: $e);
			throw new LifecycleProviderException(
				message: sprintf('Lifecycle provider "%s" could not apply action "%s".', $tag, $request->action),
				code: 0,
				previous: $e
			);
		}//end try
	}//end executeProvider()

	/**
	 * Run the provider as the session user.
	 *
	 * @param LifecycleActionProviderInterface $provider The provider tagged on the annotation.
	 * @param TransitionRequest  $request  The object, the action and the payload.
	 *
	 * @return array<string, mixed> The provider's report.
	 */
	private function runProvider(LifecycleActionProviderInterface $provider, TransitionRequest $request): array {
		$actingUser = $this->userSession->getUser();

		return $provider->execute(
			object: $request->object->getObject(),
			userId: (string)($actingUser?->getUID() ?? ''),
			action: $request->action,
			data: $request->data
		);
	}//end runProvider()

	/**
	 * Log a provider that failed in a way it never planned for.
	 *
	 * @param array{tag: string, request: TransitionRequest} $call    The provider's tag and the request it was given.
	 * @param Throwable                                      $failure What it threw.
	 *
	 * @return void
	 */
	private function logProviderFailure(array $call, Throwable $failure): void {
		$this->logger->error(
			sprintf(
				'Lifecycle provider "%s" failed to apply action "%s" to object "%s": %s',
				$call['tag'],
				$call['request']->action,
				(string)$call['request']->object->getUuid(),
				$failure->getMessage()
			),
			['exception' => $failure]
		);
	}//end logProviderFailure()

	/**
	 * The object re-read after the provider's write, on the request's path.
	 *
	 * @param string            $tag     The `provider` DI tag off the annotation.
	 * @param TransitionRequest $request The object, the action and the path.
	 *
	 * @return ObjectEntity The stored object.
	 *
	 * @throws LifecycleProviderException When the object cannot be read back.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function reReadAfterProvider(string $tag, TransitionRequest $request): ObjectEntity {
		$objectId = (string)$request->object->getUuid();

		// Re-read rather than trust the report: what the client is answered
		// with is the stored object, including whatever the provider's own
		// side effects stamped onto it.
		$saved = (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $objectId,
			_rbac: ($request->asSystem === false),
			_multitenancy: ($request->asSystem === false)
		));
		if ($saved === null) {
			throw $this->unreadableAfterProvider(tag: $tag, request: $request);
		}

		return $saved;
	}//end reReadAfterProvider()

	/**
	 * Logs that the object could not be re-read after the provider's write, and the exception to throw for it.
	 *
	 * @param string            $tag     The `provider` DI tag off the annotation.
	 * @param TransitionRequest $request The object and the action.
	 *
	 * @return LifecycleProviderException The refusal the caller throws.
	 */
	private function unreadableAfterProvider(string $tag, TransitionRequest $request): LifecycleProviderException {
		$this->logger->error(
			sprintf(
				'Lifecycle provider "%s" applied action "%s" but object "%s" could not be re-read.',
				$tag,
				$request->action,
				(string)$request->object->getUuid()
			)
		);
		return new LifecycleProviderException(
			message: sprintf('Lifecycle provider "%s" applied action "%s" but the object could not be read back.', $tag, $request->action)
		);
	}//end unreadableAfterProvider()

	/**
	 * The state a provider moved the object into, for the transitioned event.
	 *
	 * The provider's report MAY name it as `to`, which is the only key
	 * OpenRegister reads off that array. When it does not — dossiq's own
	 * result shape is `status`/`statusRecord`/`dispatchedActions`/`version`,
	 * and returning it verbatim is the point of ignoring the rest — the value
	 * is read off the re-read object's lifecycle field, which is the stored
	 * truth and cannot disagree with what was persisted.
	 *
	 * @param array<string, mixed> $report What the provider answered.
	 * @param string $stored The lifecycle field's value on the object as re-read after the write.
	 *
	 * @return string The target state, empty when neither source names one.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function providerTargetState(array $report, string $stored): string {
		$reported = trim((string)($report['to'] ?? ''));
		if ($reported !== '') {
			return $reported;
		}

		return $stored;
	}//end providerTargetState()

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
		$object = $this->findVisibleSubject(objectId: $objectId);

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

		return $this->actionsFromAnnotation(annotation: $annotation, subject: ['object' => $object, 'schema' => $schema]);
	}//end availableActions()

	/**
	 * The actions a lifecycle annotation offers on an object the caller may read.
	 *
	 * @param array<string, mixed>                        $annotation The schema's lifecycle annotation.
	 * @param array{object: ObjectEntity, schema: Schema} $subject    The object the actions are asked for, and its schema,
	 *                                                                which the transitions' authorization is checked against.
	 *
	 * @return list<array<string, mixed>> The actions, in the shape availableActions() returns.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function actionsFromAnnotation(array $annotation, array $subject): array {
		$object = $subject['object'];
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
		$available = $this->staticActions(transitions: $transitions, at: ['value' => (string)($data[$field] ?? ''), 'schema' => $subject['schema']]);

		return $this->withEdgeVerdicts(annotation: $annotation, available: $available, object: $data);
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
	 * The static-map actions whose `from` holds the current value, in declaration order.
	 *
	 * An edge's label may be a per-language map: the reader's text is published.
	 *
	 * @param array<array-key, mixed> $transitions  The annotation's static `transitions` map.
	 * @param array{value: string, schema: Schema} $at The lifecycle field's current value and the schema the transitions belong to.
	 *
	 * @return list<array<string, mixed>> One published item per available action.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function staticActions(array $transitions, array $at): array {
		$language  = (string)($this->l10nFactory?->findLanguage(appId: 'openregister') ?? '');
		$available = [];
		foreach ($transitions as $action => $spec) {
			if ($this->isOffered(spec: $spec, at: $at) === false) {
				continue;
			}

			$available[] = ['action' => (string)$action] + $this->staticActionItem(spec: $spec, language: $language);
		}

		return $available;
	}//end staticActions()

	/**
	 * Whether a static transition leaves the current value and the caller may make it.
	 *
	 * @param mixed                                $spec The transition's declaration.
	 * @param array{value: string, schema: Schema} $at   The current value and the schema.
	 *
	 * @return bool
	 */
	private function isOffered(mixed $spec, array $at): bool {
		if (is_array($spec) === false || in_array($at['value'], (array)($spec['from'] ?? []), true) === false) {
			return false;
		}

		return $this->callerMayMove(spec: $spec, schema: $at['schema']);
	}//end isOffered()

	/**
	 * Whether the caller satisfies the move's `authorization` list, so the list never offers a move the save would refuse.
	 *
	 * @param array<array-key, mixed> $spec   The static transition's declaration.
	 * @param Schema                  $schema The schema the transition belongs to.
	 *
	 * @return bool True when the move declares no list or the caller satisfies it.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	private function callerMayMove(array $spec, Schema $schema): bool {
		$authorizationList = ($spec['authorization'] ?? null);
		if (is_array($authorizationList) === false || $authorizationList === []) {
			return true;
		}

		return $this->permissionHandler->isTransitionAuthorized(
			gate: new TransitionGate(authorizationList: $authorizationList, schema: $schema),
			userId: $this->userSession->getUser()?->getUID()
		);
	}//end callerMayMove()

	/**
	 * Whether the session user may read the object (RBAC), and so enumerate its actions.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object whose actions are listed.
	 *
	 * @return bool
	 */
	private function mayReadActions(Schema $schema, ObjectEntity $object): bool {
		$callerId = $this->userSession->getUser()?->getUID();

		return $this->permissionHandler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'read'))
				->askedBy(userId: $callerId, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		) !== false;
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
			return $this->deriveProviderActions(object: $object, tag: $provider);
		}

		$graph = (array)($annotation['graph'] ?? []);
		if ($graph !== []) {
			$field = (string)($annotation['field'] ?? ($annotation['property'] ?? ''));
			return $this->deriveGraphActions(object: $object, graph: new LifecycleGraphBlock(block: $graph, field: $field));
		}

		return null;
	}//end delegatedActions()

	/**
	 * One available action of a static transition map, in the published shape, without its action key.
	 *
	 * @param array<string, mixed> $spec     The transition's declaration.
	 * @param string               $language The reader's language.
	 *
	 * @return array<string, mixed>
	 */
	private function staticActionItem(array $spec, string $language): array {
		$item = [
			'to' => (string)($spec['to'] ?? ''),
			'requires' => self::declaredRequires(spec: $spec),
			'description' => $this->declaredDescription(spec: $spec, language: $language),
			'inputs' => $this->publishedInputs(inputs: (array)($spec['inputs'] ?? [])),
		];

		// The schema's own words for the action ("Take up", "Close"): the
		// menu shows this, never the action key.
		$label = $this->labelText->resolve(value: ($spec['label'] ?? null), language: $language);
		if ($label !== '') {
			$item['label'] = $label;
		}

		return $item;
	}//end staticActionItem()

	/**
	 * The action a static transition requires of its caller, null when it declares none.
	 *
	 * @param array<string, mixed> $spec The transition's declaration.
	 *
	 * @return string|null
	 */
	private static function declaredRequires(array $spec): ?string {
		if (isset($spec['requires']) === false) {
			return null;
		}

		return (string)$spec['requires'];
	}//end declaredRequires()

	/**
	 * A static transition's description in the reader's language, null when it declares none.
	 *
	 * @param array<string, mixed> $spec     The transition's declaration.
	 * @param string               $language The reader's language.
	 *
	 * @return string|null
	 */
	private function declaredDescription(array $spec, string $language): ?string {
		if (isset($spec['description']) === false) {
			return null;
		}

		return $this->labelText->resolve(value: $spec['description'], language: $language);
	}//end declaredDescription()

	/**
	 * In edges mode, each listed move its guard refuses the reader comes back blocked with the guard's message.
	 *
	 * Edges mode stands in for provider mode, where the app published a refused
	 * move as blocked itself, so a list reader sees the refusal before the click.
	 *
	 * @param array<string, mixed>       $annotation The lifecycle annotation as it applies to the object.
	 * @param list<array<string, mixed>> $available  The moves as listed.
	 * @param array<string, mixed>       $object     The object payload; the reader is the session user.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function withEdgeVerdicts(array $annotation, array $available, array $object): array {
		if (isset($annotation['edges']) === false || $this->edgeVerdicts === null) {
			return $available;
		}

		$declared = $this->declaredInputsByEdge(annotation: $annotation);
		$userId   = (string)$this->userSession->getUser()?->getUID();
		$question = (new LifecycleEdgeQuestion(object: $object, userId: $userId))->withDeclared(declared: $declared);

		return $this->edgeVerdicts->mark(available: $available, question: $question);
	}//end withEdgeVerdicts()

	/**
	 * The input fields each transition of the annotation declares, by edge id.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 *
	 * @return array<string, list<string>>
	 */
	private function declaredInputsByEdge(array $annotation): array {
		$declared = [];
		foreach ((array)($annotation['transitions'] ?? []) as $action => $spec) {
			$declared[(string)$action] = array_map('strval', array_keys($this->normaliseDeclaredInputs(inputs: (array)($spec['inputs'] ?? []))));
		}

		return $declared;
	}//end declaredInputsByEdge()

	/**
	 * Ask the app for a provider-mode object's available actions.
	 *
	 * Provider mode exists for state machines whose shape is data rather than
	 * schema — a per-object workflow template, a per-case-type status list, a
	 * policy table an administrator edits. OpenRegister does not learn that
	 * model; it resolves the declared tag and asks, exactly as it already
	 * delegates guards and actions.
	 *
	 * Two failure modes are deliberately NOT collapsed into an empty list.
	 * An unresolved tag throws out of the registry, and a provider that
	 * throws while answering is wrapped here. Both reach the controller as
	 * `LifecycleProviderException`, which answers 502: an empty list is a
	 * legitimate answer ("this object offers no moves"), so a silent failure
	 * would be indistinguishable from one and would render as a dead
	 * timeline the client believes is correct.
	 *
	 * @param ObjectEntity $object The object whose actions are being listed.
	 * @param string $tag The `provider` DI tag off the annotation.
	 *
	 * @return list<array{action:string,to:string,requires:?string,description:?string,inputs:list<array{field:string,required:bool,label?:string,options?:list<array{value:string,label:string}>}>,label?:string,blocked?:bool}>
	 *
	 * @throws LifecycleProviderException When the tag resolves to nothing, resolves to the
	 *                          wrong type, or the provider throws while answering.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function deriveProviderActions(ObjectEntity $object, string $tag): array {
		$provider = $this->providerRegistry->resolve(tag: $tag);
		$userId = (string)($this->userSession->getUser()?->getUID() ?? '');

		try {
			$entries = $provider->availableActions(
				object: $object->getObject(),
				userId: $userId
			);
		} catch (Throwable $e) {
			throw $this->listingFailure(call: ['tag' => $tag, 'object' => $object], failure: $e);
		}

		return $this->publishProviderActions(entries: $entries);
	}//end deriveProviderActions()

	/**
	 * Log a provider that failed to list the actions it offers on an object, and wrap what it threw.
	 *
	 * @param array{tag: string, object: ObjectEntity} $call    The provider's tag and the object it was asked about.
	 * @param Throwable                                $failure What it threw.
	 *
	 * @return LifecycleProviderException The exception to throw, with the failure as its previous.
	 */
	private function listingFailure(array $call, Throwable $failure): LifecycleProviderException {
		$this->logger->error(
			sprintf(
				'Lifecycle provider "%s" failed to list actions for object "%s": %s',
				$call['tag'],
				(string)$call['object']->getUuid(),
				$failure->getMessage()
			),
			['exception' => $failure]
		);

		return new LifecycleProviderException(
			message: sprintf('Lifecycle provider "%s" could not list available actions.', $call['tag']),
			previous: $failure
		);
	}//end listingFailure()

	/**
	 * Normalise a provider's answer onto the published action contract.
	 *
	 * `inputs` runs through the SAME {@see publishedInputs()} the static and
	 * graph modes use, so the contract a client reads cannot drift per mode
	 * and a malformed entry is dropped rather than published. An entry that
	 * names no action is skipped, mirroring how a malformed static transition
	 * spec is skipped rather than published half-formed. `label` and
	 * `blocked` are carried through only when the provider set them, so the
	 * response shape of a provider that does not use them is byte-identical
	 * to a static one.
	 *
	 * @param array<int|string, mixed> $entries Whatever the provider returned.
	 *
	 * @return list<array{action:string,to:string,requires:?string,description:?string,inputs:list<array{field:string,required:bool,label?:string,options?:list<array{value:string,label:string}>}>,label?:string,blocked?:bool}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function publishProviderActions(array $entries): array {
		$published = [];
		foreach ($entries as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$item = $this->publishedProviderAction(entry: $entry);
			if ($item !== null) {
				$published[] = $item;
			}
		}

		return $published;
	}//end publishProviderActions()

	/**
	 * One provider entry on the published action contract, or null when it names no action.
	 *
	 * @param array<string, mixed> $entry The provider's entry.
	 *
	 * @return array<string, mixed>|null The published action.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function publishedProviderAction(array $entry): array|null {
		$action = (string)($entry['action'] ?? '');
		if ($action === '') {
			return null;
		}

		$item = [
			'action' => $action,
			'to' => (string)($entry['to'] ?? ''),
			'requires' => self::optionalString(entry: $entry, key: 'requires'),
			'description' => self::optionalString(entry: $entry, key: 'description'),
			'inputs' => $this->publishedInputs(inputs: (array)($entry['inputs'] ?? [])),
		];

		return self::withProviderMarks(entry: $entry, item: $item);
	}//end publishedProviderAction()

	/**
	 * An entry's value under a key as a string, or null when it is not set.
	 *
	 * @param array<string, mixed> $entry The provider's entry.
	 * @param string               $key   The key.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function optionalString(array $entry, string $key): string|null {
		if (isset($entry[$key]) === true) {
			return (string)$entry[$key];
		}

		return null;
	}//end optionalString()

	/**
	 * Carry `label` and `blocked` through, only when the provider set them.
	 *
	 * @param array<string, mixed> $entry The provider's entry.
	 * @param array<string, mixed> $item  The published action so far.
	 *
	 * @return array<string, mixed> The published action.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function withProviderMarks(array $entry, array $item): array {
		if (isset($entry['label']) === true) {
			$item['label'] = (string)$entry['label'];
		}

		if (isset($entry['blocked']) === true) {
			$item['blocked'] = (bool)$entry['blocked'];
		}

		return $item;
	}//end withProviderMarks()

	/**
	 * Derive the candidate transitions for a graph-mode object.
	 *
	 * Reads the parent reference off the object, fetches the ordered sibling
	 * set of the related schema scoped to that parent (through the standard
	 * ObjectService read path, so RBAC + multitenancy apply), locates the
	 * object's current state, and returns the candidate targets permitted by
	 * `allowedMoves`. Terminal states (`finalField` true) are sinks unless
	 * `allowedMoves` is `any`. An orphaned current value (not among the
	 * siblings) recovers to the first sibling. The SAME method backs both
	 * `availableActions()` and the validation inside `transition()`, so a
	 * client can only apply a `move-to-<uuid>` the graph currently offers.
	 *
	 * @param ObjectEntity $object The transitioning object.
	 * @param LifecycleGraphBlock $graph The `graph` block off the annotation and the lifecycle field it drives.
	 *
	 * @return list<array{action:string,to:string,label:string,requires:?string,description:?string,inputs:list<array{field:string,required:bool}>}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function deriveGraphActions(ObjectEntity $object, LifecycleGraphBlock $graph): array {
		return array_map(
			static fn (array $candidate): array => $candidate['published'],
			$this->graphCandidates(object: $object, graph: $graph)
		);
	}//end deriveGraphActions()

	/**
	 * The graph-mode candidates: what each action publishes, writes, and accepts as its form.
	 *
	 * Ordered moves come from the siblings and `allowedMoves`. A declared
	 * `sideMoves` adds moves that set a second field; while a side move holds
	 * its field at true the ordered moves are withheld and only the reversing
	 * side move is offered. A terminal state stays locked out (unless
	 * `allowedMoves` is `any`) except for a declared `reopen`, offered to a
	 * caller holding the action it requires.
	 *
	 * @param ObjectEntity        $object The transitioning object.
	 * @param LifecycleGraphBlock $graph  The `graph` block off the annotation and the lifecycle field it drives.
	 *
	 * @return list<array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function graphCandidates(ObjectEntity $object, LifecycleGraphBlock $graph): array {
		$at = ['graph' => $graph->block, 'field' => $graph->field];
		$data = $object->getObject();
		$siblings = $this->graphSiblings(object: $object, graph: $at['graph']);
		if ($siblings === []) {
			return [];
		}

		$currentUuid = (string)($data[$at['field']] ?? '');
		$currentIndex = self::siblingIndex(siblings: $siblings, uuid: $currentUuid);

		// Orphaned / unset current value → recover-to-start: offer the first
		// sibling only (design decision, Ruben 2026-07-08).
		if ($currentIndex === null) {
			return [$this->graphMoveCandidate(at: $at, sibling: $siblings[0])];
		}

		$at += ['siblings' => $siblings, 'index' => $currentIndex, 'uuid' => $currentUuid, 'data' => $data];
		return $this->candidatesAt(object: $object, at: self::withCurrentSiblingFlags(at: $at));
	}//end graphCandidates()

	/**
	 * The graph position with the current sibling's final flag and allowed moves added.
	 *
	 * @param array<string, mixed> $at The position: graph, field, siblings, index, uuid and data.
	 *
	 * @return array<string, mixed> The position with `final` and `allowed`.
	 */
	private static function withCurrentSiblingFlags(array $at): array {
		$currentData = $at['siblings'][$at['index']]->getObject() ?? [];
		$at['final'] = (bool)($currentData[(string)($at['graph']['finalField'] ?? '')] ?? false);
		$at['allowed'] = (string)($at['graph']['allowedMoves'] ?? '');
		return $at;
	}//end withCurrentSiblingFlags()

	/**
	 * The ordered siblings under the object's parent, or none when it has no parent reference.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $graph  The `graph` block off the lifecycle annotation.
	 *
	 * @return array<int, ObjectEntity> The ordered siblings, empty when there is nothing to scope the graph to.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function graphSiblings(ObjectEntity $object, array $graph): array {
		// No parent reference → nothing to scope the graph to.
		if (self::parentValueOf(graph: $graph, object: $object) === '') {
			return [];
		}

		return $this->fetchOrderedSiblings(graph: $graph, object: $object);
	}//end graphSiblings()

	/**
	 * The object's parent reference, read from the field the graph's `parentFrom` names; empty when absent.
	 *
	 * @param array<string, mixed> $graph  The `graph` block off the lifecycle annotation.
	 * @param ObjectEntity         $object The transitioning object.
	 *
	 * @return string The parent reference.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function parentValueOf(array $graph, ObjectEntity $object): string {
		return (string)($object->getObject()[(string)($graph['parentFrom'] ?? '')] ?? '');
	}//end parentValueOf()

	/**
	 * The index of the sibling with this uuid; null for an empty or unknown uuid.
	 *
	 * @param list<ObjectEntity> $siblings The ordered siblings.
	 * @param string             $uuid     The current value of the lifecycle field.
	 *
	 * @return int|null The index.
	 */
	private static function siblingIndex(array $siblings, string $uuid): ?int {
		if ($uuid === '') {
			return null;
		}

		foreach ($siblings as $i => $sibling) {
			if ((string)$sibling->getUuid() === $uuid) {
				return $i;
			}
		}

		return null;
	}//end siblingIndex()

	/**
	 * The candidates from a located current sibling: locked moves first, else the ordered moves plus the way out.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $at     graph, field, siblings, index, uuid, data, final (bool) and allowed (policy).
	 *
	 * @return list<array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function candidatesAt(ObjectEntity $object, array $at): array {
		$locked = $this->lockedCandidates(object: $object, at: $at);
		if ($locked !== null) {
			return $locked;
		}

		$ordered = [];
		foreach (self::graphTargets(at: $at) as $target) {
			$ordered[] = $this->graphMoveCandidate(at: $at, sibling: $target);
		}

		if ($ordered === [] && in_array($at['allowed'], ['forward', 'adjacent', 'any'], true) === false) {
			return [];
		}

		return array_merge($ordered, $this->exitCandidates(object: $object, at: $at));
	}//end candidatesAt()

	/**
	 * The only moves a locked state offers, or null when the ordered graph applies.
	 *
	 * A terminal state (unless `allowedMoves` is `any`) offers only its reopen;
	 * a side move holding its field freezes the ordered graph and offers only the side moves.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $at     See candidatesAt().
	 *
	 * @return list<array<string, mixed>>|null The locked moves, or null.
	 */
	private function lockedCandidates(ObjectEntity $object, array $at): ?array {
		if ($at['final'] === true) {
			return $this->terminalCandidates(object: $object, at: $at);
		}

		if ($this->graphMoves->frozen(graph: $at['graph'], data: $at['data']) === true) {
			return $this->graphMoves->sideMoveCandidates(graph: $at['graph'], data: $at['data'], current: $at['uuid']);
		}

		return null;
	}//end lockedCandidates()

	/**
	 * The only moves a terminal state offers: its reopen, or null when `allowedMoves` is `any`.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $at     See candidatesAt().
	 *
	 * @return list<array<string, mixed>>|null The reopen moves, or null.
	 */
	private function terminalCandidates(ObjectEntity $object, array $at): ?array {
		// `any` keeps a terminal state on the ordered graph.
		if ($at['allowed'] === 'any') {
			return null;
		}

		return $this->reopenCandidates(object: $object, at: $at);
	}//end terminalCandidates()

	/**
	 * The moves offered next to the ordered ones: a final state's reopen, else the side moves.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $at     See candidatesAt().
	 *
	 * @return list<array<string, mixed>>
	 */
	private function exitCandidates(ObjectEntity $object, array $at): array {
		if ($at['final'] === true) {
			return $this->reopenCandidates(object: $object, at: $at);
		}

		return $this->graphMoves->sideMoveCandidates(graph: $at['graph'], data: $at['data'], current: $at['uuid']);
	}//end exitCandidates()

	/**
	 * Sibling offsets per `allowedMoves` policy (`any` is every other sibling).
	 *
	 * @var array<string, list<int>>
	 */
	private const GRAPH_TARGET_OFFSETS = [
		'forward'  => [1],
		'adjacent' => [-1, 1],
	];

	/**
	 * The siblings `allowedMoves` permits from the current one; empty for an unknown policy.
	 *
	 * @param array<string, mixed> $at The located current sibling: the ordered `siblings`, the current
	 *                                 sibling's `index` and the `allowed` (`allowedMoves`) policy.
	 *
	 * @return list<ObjectEntity>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function graphTargets(array $at): array {
		$siblings     = $at['siblings'];
		$currentIndex = $at['index'];
		$allowed      = $at['allowed'];
		if ($allowed === 'any') {
			return array_values(array_filter($siblings, static fn (int $index): bool => $index !== $currentIndex, ARRAY_FILTER_USE_KEY));
		}

		$targets = [];
		foreach ((self::GRAPH_TARGET_OFFSETS[$allowed] ?? []) as $offset) {
			if (isset($siblings[($currentIndex + $offset)]) === true) {
				$targets[] = $siblings[($currentIndex + $offset)];
			}
		}

		return $targets;
	}//end graphTargets()

	/**
	 * An ordered move to a sibling, with the graph's form when it applies to that move.
	 *
	 * @param array{graph: array<string, mixed>, field: string} $at      The `graph` block off the annotation and the lifecycle field name.
	 * @param ObjectEntity                                    $sibling The target sibling.
	 *
	 * @return array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function graphMoveCandidate(array $at, ObjectEntity $sibling): array {
		$graph       = $at['graph'];
		$field       = $at['field'];
		$siblingData = $sibling->getObject();
		$targetFinal = (bool)($siblingData[(string)($graph['finalField'] ?? '')] ?? false);
		$form = $this->graphMoves->moveForm(graph: $graph, targetFinal: $targetFinal);

		return [
			'published' => $this->graphMoves->withForm(action: $this->buildGraphAction(sibling: $sibling), form: $form),
			'write' => [$field => (string)$sibling->getUuid()],
			'form' => $form,
		];
	}//end graphMoveCandidate()

	/**
	 * The declared reopen out of a terminal state, when the caller holds the action it requires.
	 *
	 * @param ObjectEntity                                                                    $object The object in a terminal state.
	 * @param array{graph: array<string, mixed>, siblings: list<ObjectEntity>, field: string} $at     The graph block, ordered siblings and field.
	 *
	 * @return list<array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function reopenCandidates(ObjectEntity $object, array $at): array {
		$reopen = $this->graphMoves->reopen(graph: $at['graph']);
		if ($reopen === null) {
			return [];
		}

		$target = $this->graphMoves->reopenTarget(target: $reopen['to'], siblings: $at['siblings']);
		if ($target === null || $this->mayReopen(object: $object, requires: $reopen['requires']) === false) {
			return [];
		}

		return [
			[
				'published' => $this->graphMoves->withForm(
					action: $this->reopenAction(target: $target, reopen: $reopen),
					form: $reopen['form']
				),
				'write' => [$at['field'] => (string)$target->getUuid()],
				'form' => $reopen['form'],
			],
		];
	}//end reopenCandidates()

	/**
	 * Whether the caller holds the action a reopen requires on this object; false without a schema.
	 *
	 * @param ObjectEntity $object   The object in a terminal state.
	 * @param string       $requires The action the reopen requires.
	 *
	 * @return bool True when the reopen may be offered.
	 */
	private function mayReopen(ObjectEntity $object, string $requires): bool {
		$schema = $this->loadSchema(object: $object);
		if ($schema === null) {
			return false;
		}

		return $this->permissionHandler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: $requires))
				->askedBy(userId: $this->userSession->getUser()?->getUID(), objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		) !== false;
	}//end mayReopen()

	/**
	 * The published reopen action to a target sibling.
	 *
	 * @param ObjectEntity         $target The sibling the reopen moves to.
	 * @param array<string, mixed> $reopen The declared reopen (`label`, `requires`).
	 *
	 * @return array<string, mixed> The action, before its form is attached.
	 */
	private function reopenAction(ObjectEntity $target, array $reopen): array {
		$published = $this->buildGraphAction(sibling: $target);
		$published['action'] = GraphMoveCatalogue::REOPEN;
		$published['label'] = $reopen['label'];
		$published['requires'] = $reopen['requires'];

		return $published;
	}//end reopenAction()

	/**
	 * Fetch the ordered sibling set for a graph derivation.
	 *
	 * Uses `ObjectService::findAll` (the standard read path) filtered by the
	 * sibling schema and the parent FK, then sorts ascending by `orderField`
	 * with a deterministic UUID tiebreak so derivation never depends on
	 * database row order.
	 *
	 * @param array<string, mixed> $graph  The `graph` block off the annotation.
	 * @param ObjectEntity         $object The transitioning object: its parent reference and its register,
	 *                                     which holds the siblings.
	 *
	 * @return array<int, ObjectEntity> The ordered sibling entities (0-indexed, re-keyed).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function fetchOrderedSiblings(array $graph, ObjectEntity $object): array {
		$query = self::siblingQuery(graph: $graph, object: $object);
		if ($query === null) {
			return [];
		}

		$siblings = $this->objectService->findAll(config: $query);

		return self::sortedByOrder(
			entities: self::objectEntitiesOf(siblings: $siblings),
			orderField: (string)($graph['orderField'] ?? '')
		);
	}//end fetchOrderedSiblings()

	/**
	 * The read that finds a graph's siblings: its schema, under the parent, by order; null when incomplete.
	 *
	 * The read is scoped to the transitioning object's register as well: a
	 * schema alone names no object table, so without the register the read
	 * found no siblings on a real instance and the graph offered nothing.
	 *
	 * @param array<string, mixed> $graph  The `graph` block off the annotation.
	 * @param ObjectEntity         $object The transitioning object: its parent reference, and its register
	 *                                     (none leaves the read unscoped).
	 *
	 * @return array<string, mixed>|null The findAll config.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function siblingQuery(array $graph, ObjectEntity $object): array|null {
		if ((string)($graph['schema'] ?? '') === '' || (string)($graph['parentField'] ?? '') === '') {
			return null;
		}

		return [
			'filters' => self::siblingFilters(graph: $graph, object: $object),
			'sort' => [(string)($graph['orderField'] ?? '') => 'ASC'],
		];
	}//end siblingQuery()

	/**
	 * The filters of the sibling read: the object's register when it has one, the graph's schema and the parent.
	 *
	 * @param array<string, mixed> $graph  The `graph` block off the annotation, with its schema and parent field set.
	 * @param ObjectEntity         $object The transitioning object.
	 *
	 * @return array<string, mixed> The findAll filters.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function siblingFilters(array $graph, ObjectEntity $object): array {
		$filters = [
			'schema' => (string)$graph['schema'],
			(string)$graph['parentField'] => self::parentValueOf(graph: $graph, object: $object),
		];
		$register = (string)$object->getRegister();
		if ($register !== '') {
			$filters = ['register' => $register] + $filters;
		}

		return $filters;
	}//end siblingFilters()

	/**
	 * Keep only ObjectEntity results and re-index.
	 *
	 * @param array<int|string, mixed> $siblings What the read returned.
	 *
	 * @return array<int, ObjectEntity> The entities, 0-indexed.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function objectEntitiesOf(array $siblings): array {
		$entities = [];
		foreach ($siblings as $sibling) {
			if ($sibling instanceof ObjectEntity) {
				$entities[] = $sibling;
			}
		}

		return $entities;
	}//end objectEntitiesOf()

	/**
	 * Deterministic sort (ascending order, UUID tiebreak) — do not rely on
	 * the storage layer's ordering.
	 *
	 * @param array<int, ObjectEntity> $entities   The siblings.
	 * @param string                   $orderField The field holding each sibling's position.
	 *
	 * @return array<int, ObjectEntity> The sorted siblings.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function sortedByOrder(array $entities, string $orderField): array {
		usort(
			$entities,
			function (ObjectEntity $a, ObjectEntity $b) use ($orderField): int {
				$aOrder = (float)($a->getObject()[$orderField] ?? 0);
				$bOrder = (float)($b->getObject()[$orderField] ?? 0);
				if ($aOrder === $bOrder) {
					return strcmp((string)$a->getUuid(), (string)$b->getUuid());
				}

				return ($aOrder <=> $bOrder);
			}
		);

		return $entities;
	}//end sortedByOrder()

	/**
	 * Build a derived graph action envelope for a target sibling.
	 *
	 * @param ObjectEntity $sibling The target sibling to move to.
	 *
	 * A graph-derived action declares no `inputs`, and says so: the key is
	 * present and empty, so a client handles static and graph responses alike.
	 *
	 * @return array{action:string, to:string, label:string, requires:?string, description:?string, inputs:array<int,array{field:string,required:bool}>}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-available-actions-response-must-publish-each-actions-declared-inputs
	 */
	private function buildGraphAction(ObjectEntity $sibling): array {
		$uuid = (string)$sibling->getUuid();

		return [
			'action' => 'move-to-' . $uuid,
			'to' => $uuid,
			'label' => self::siblingLabel(sibling: $sibling),
			'requires' => null,
			'description' => null,
			'inputs' => [],
		];
	}//end buildGraphAction()

	/**
	 * The label of a sibling state: its name, else its data's name or title, else its uuid.
	 *
	 * @param ObjectEntity $sibling The sibling state object.
	 *
	 * @return string The label.
	 */
	private static function siblingLabel(ObjectEntity $sibling): string {
		$name = $sibling->getName();
		if ($name !== null && trim((string)$name) !== '') {
			return (string)$name;
		}

		$data = $sibling->getObject();
		return (string)($data['name'] ?? ($data['title'] ?? (string)$sibling->getUuid()));
	}//end siblingLabel()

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

		$transitions = (array)($annotation['transitions'] ?? []);
		$spec = ($transitions[$action] ?? null);
		if (is_array($spec) === false) {
			return null;
		}

		return $this->publishedInputs(inputs: (array)($spec['inputs'] ?? []));
	}//end declaredInputs()

	/**
	 * The response shape of a declared `inputs` list: `[{field, required}]`,
	 * plus `label` and `options` on an input that declares them.
	 *
	 * Runs the declaration through the SAME normalisation the allowlist uses,
	 * so what a client is told the transition accepts is exactly what the
	 * write path will accept; a malformed entry the allowlist skips is not
	 * published either.
	 *
	 * `label` and `options` only say how to ASK for the value: the words to
	 * put beside the field, and the values to pick from instead of typing
	 * one. They change nothing the allowlist accepts. The value is still
	 * validated by whoever writes it (the save path, or the provider), so an
	 * input that offers choices never becomes a second authority on them.
	 * Both keys are absent on an input that declares neither, so the shape
	 * of an existing declaration is unchanged.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return list<array{field:string,required:bool,label?:string,options?:list<array{value:string,label:string}>}> In declaration order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-available-actions-response-must-publish-each-actions-declared-inputs
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function publishedInputs(array $inputs): array {
		$asked     = $this->inputPresentation(inputs: $inputs);
		$published = [];
		foreach ($this->offeredInputs(inputs: $inputs) as $field => $required) {
			$published[] = array_merge(
				[
					'field' => (string)$field,
					'required' => $required,
				],
				($asked[(string)$field] ?? [])
			);
		}

		return $published;
	}//end publishedInputs()

	/**
	 * The declared inputs the available-actions response offers, with whether each is required.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return array<string, bool> Field name to required, in declaration order, without the unoffered ones.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function offeredInputs(array $inputs): array {
		$unoffered = $this->unofferedInputs(inputs: $inputs);
		$offered   = [];
		foreach ($this->normaliseDeclaredInputs(inputs: $inputs) as $field => $required) {
			if (isset($unoffered[(string)$field]) === false) {
				$offered[$field] = $required;
			}
		}

		return $offered;
	}//end offeredInputs()

	/**
	 * The declared inputs a move accepts but the available actions do not ask for (`offer: false`).
	 *
	 * Such a field is still accepted on the move; a list reader is not asked
	 * for it. A later declaration of the same field replaces an earlier one.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return array<string, true> The unoffered fields.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function unofferedInputs(array $inputs): array {
		$unoffered = [];
		foreach ($inputs as $input) {
			if (self::declaresField(input: $input) === false) {
				continue;
			}

			$field = (string)$input['field'];
			unset($unoffered[$field]);
			if (($input['offer'] ?? true) === false) {
				$unoffered[$field] = true;
			}
		}

		return $unoffered;
	}//end unofferedInputs()

	/**
	 * How each declared input asks for its value: its `label` and `options`.
	 *
	 * Keyed by field name, and a later declaration of the same field replaces
	 * an earlier one, which is how {@see normaliseDeclaredInputs()} treats the
	 * `required` flag of a repeated field too.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return array<string, array{label?: string, options?: list<array{value: string, label: string}>}> The presentation per field.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function inputPresentation(array $inputs): array {
		$presentation = [];
		foreach ($inputs as $input) {
			if (self::declaresField(input: $input) === false) {
				continue;
			}

			$presentation[(string)$input['field']] = $this->askedFor(input: $input);
		}

		return $presentation;
	}//end inputPresentation()

	/**
	 * Whether a declared input is an entry naming a field.
	 *
	 * @param mixed $input The declared input.
	 *
	 * @return bool True when it names a field.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function declaresField(mixed $input): bool {
		return is_array($input) === true && (string)($input['field'] ?? '') !== '';
	}//end declaresField()

	/**
	 * How one input asks for its value: a trimmed non-blank `label`, and its usable `options`.
	 *
	 * @param array<string, mixed> $input The declared input.
	 *
	 * @return array{label?: string, options?: list<array{value: string, label: string}>} The presentation.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function askedFor(array $input): array {
		$asked = [];
		$label = ($input['label'] ?? null);
		if (is_string($label) === true && trim($label) !== '') {
			$asked['label'] = trim($label);
		}

		$options = $this->publishedOptions(options: ($input['options'] ?? null));
		if ($options !== []) {
			$asked['options'] = $options;
		}

		return $asked;
	}//end askedFor()

	/**
	 * The choices an input offers, as `[{value, label}]`.
	 *
	 * An option without a usable value is dropped rather than published: a
	 * choice that cannot be sent is not a choice. An option without a label
	 * is labelled by its value, so nothing renders blank.
	 *
	 * @param mixed $options The declared `options`, whatever was spelled.
	 *
	 * @return list<array{value: string, label: string}> The usable options, in declaration order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function publishedOptions(mixed $options): array {
		if (is_array($options) === false) {
			return [];
		}

		$published = [];
		foreach ($options as $option) {
			$entry = self::publishedOption(option: $option);
			if ($entry !== null) {
				$published[] = $entry;
			}
		}

		return $published;
	}//end publishedOptions()

	/**
	 * One published option, or null when the option has no usable value.
	 *
	 * @param mixed $option A declared option.
	 *
	 * @return array{value: mixed, label: mixed}|null The option's value and label.
	 */
	private static function publishedOption(mixed $option): ?array {
		$value = self::optionValue(option: $option);
		if ($value === null) {
			return null;
		}

		return [
			'value' => $value,
			'label' => self::optionLabel(option: $option, value: $value),
		];
	}//end publishedOption()

	/**
	 * An option's value as a string, or null when it has no usable (non-blank string or int) value.
	 *
	 * @param mixed $option The declared option.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function optionValue(mixed $option): string|null {
		$value = null;
		if (is_array($option) === true) {
			$value = ($option['value'] ?? null);
		}

		if ((is_string($value) === false && is_int($value) === false) || trim((string)$value) === '') {
			return null;
		}

		return (string)$value;
	}//end optionValue()

	/**
	 * An option's trimmed label, labelled by its value when it has none.
	 *
	 * @param mixed  $option The declared option, an array once it has a value.
	 * @param string $value  The option's value.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function optionLabel(mixed $option, string $value): string {
		$label = ($option['label'] ?? null);
		if (is_string($label) === false || trim($label) === '') {
			$label = $value;
		}

		return trim($label);
	}//end optionLabel()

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
		return $this->acceptInputs(inputs: $inputs, submission: new TransitionSubmission(action: $action, data: $data));
	}//end resolveTransitionInputs()

	/**
	 * Accept a submission against the transition's `inputs` and merge it into the object data.
	 *
	 * @param TransitionRun        $run  The object (whose stored data the values go into), the action and the
	 *                                   caller-supplied payload.
	 * @param array<string, mixed> $spec The declared static transition, whose `inputs` list bounds the payload.
	 *
	 * @return array<string, mixed> The object data with the accepted values in.
	 *
	 * @throws InvalidTransitionInputException When the payload is refused by the allowlist.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function withAcceptedInputs(TransitionRun $run, array $spec): array {
		$request = $run->request;
		$inputs  = (array)($spec['inputs'] ?? []);

		return $this->inputPaths->merge(
			objectData: $request->object->getObject(),
			accepted: $this->acceptInputs(inputs: $inputs, submission: new TransitionSubmission(action: $request->action, data: $request->data)),
			declared: $this->normaliseDeclaredInputs(inputs: $inputs)
		);
	}//end withAcceptedInputs()

	/**
	 * Validate a submission against a transition's declared `inputs` allowlist.
	 *
	 * The body of {@see resolveTransitionInputs()}, which keeps its signature
	 * for the task form and delegates here.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 * @param TransitionSubmission $submission The action (named in each refusal) and the caller-supplied payload.
	 *
	 * @return array<string, mixed> The accepted field => value pairs to merge into the write.
	 *
	 * @throws InvalidTransitionInputException When the payload contains an undeclared
	 *                          key, or a `required` input is absent or empty-string.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function acceptInputs(array $inputs, TransitionSubmission $submission): array {
		$action = $submission->action;
		$data = $this->inputPaths->unfold(data: $submission->data);
		$declared = $this->normaliseDeclaredInputs(inputs: $inputs);

		// Reject any payload key the transition does not declare. A declared
		// field may be a path (`parent.child`): its parent is then accepted,
		// holding only its declared children.
		$unknown = $this->inputPaths->undeclared(declared: $declared, data: $data);
		self::refuseInputFields(action: $action, refusal: 'does not accept input field(s)', fields: $unknown);

		// Reject when a required input is absent or empty-string.
		$missing = $this->collectMissingRequiredInputs(declared: $declared, data: $data);
		self::refuseInputFields(action: $action, refusal: 'is missing required input field(s)', fields: $missing);

		// Everything present is declared — merge it all.
		return $data;
	}//end acceptInputs()

	/**
	 * Refuse a transition's payload naming the fields at fault, when there are any.
	 *
	 * @param string       $action  The transition, named in the refusal.
	 * @param string       $refusal What is wrong with the fields.
	 * @param list<string> $fields  The fields at fault; none means no refusal.
	 *
	 * @return void
	 *
	 * @throws InvalidTransitionInputException When there are fields at fault.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 */
	private static function refuseInputFields(string $action, string $refusal, array $fields): void {
		if ($fields === []) {
			return;
		}

		throw new InvalidTransitionInputException(
			message: sprintf('Transition "%s" %s: %s.', $action, $refusal, '"'.implode('", "', $fields).'"'),
			fields: $fields
		);
	}//end refuseInputFields()


	/**
	 * Collect the declared `required` inputs a payload fails to satisfy.
	 *
	 * A required input counts as missing when the payload omits the key entirely
	 * or supplies an empty string. Extracted from {@see resolveTransitionInputs()}
	 * so each rejection (undeclared keys, missing required) reads as one guard.
	 *
	 * @param array<string, bool> $declared Map of declared field name to its `required` flag.
	 * @param array<string, mixed> $data The caller-supplied payload.
	 *
	 * @return array<int, string> The missing required field names, empty when satisfied.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function collectMissingRequiredInputs(array $declared, array $data): array {
		return $this->inputPaths->missing(declared: $declared, data: $data);
	}//end collectMissingRequiredInputs()

	/**
	 * Normalise a transition's `inputs` declaration into fieldName => required.
	 *
	 * Malformed entries (non-arrays, or entries without a `field` name) are
	 * skipped rather than fatal: a broken declaration must not take the whole
	 * transition down, it simply allowlists nothing.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 *
	 * @return array<string, bool> Map of declared field name to its `required` flag.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function normaliseDeclaredInputs(array $inputs): array {
		$declared = [];
		foreach ($inputs as $input) {
			if (is_array($input) === false) {
				continue;
			}

			$fieldName = (string)($input['field'] ?? '');
			if ($fieldName === '') {
				continue;
			}

			$declared[$fieldName] = (bool)($input['required'] ?? false);
		}

		return $declared;
	}//end normaliseDeclaredInputs()

	/**
	 * Apply a graph-mode transition.
	 *
	 * Re-runs the SAME derivation as `availableActions()`, accepts the posted
	 * action only when it is a current candidate, mutates the lifecycle field
	 * to the target UUID, saves through the unchanged ObjectService path, and
	 * dispatches `ObjectTransitionedEvent`. Rejection never mutates the object.
	 *
	 * @param TransitionRun $run The object, the requested action (`move-to-<uuid>`, a side
	 *                           move or `reopen`), the payload (only the action's declared
	 *                           `form` properties are accepted) and the path: on the system
	 *                           path the save skips RBAC and the organisation filter.
	 * @param LifecycleGraphBlock $graph The `graph` block off the annotation and the lifecycle field it drives.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @throws RuntimeException When the action is not a current candidate, or a required form value is missing.
	 * @throws InvalidTransitionInputException When `$data` holds a key the action's form does not name.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyGraphTransition(TransitionRun $run, LifecycleGraphBlock $graph): ObjectEntity {
		$request = $run->request;
		$field = $graph->field;

		// A graph that declares no form accepts no payload at all, refused
		// before any sibling is read, exactly as before forms existed.
		if ($this->graphMoves->declaresForms(graph: $graph->block) === false) {
			$this->acceptInputs(inputs: [], submission: new TransitionSubmission(action: $request->action, data: $request->data));
		}

		$match = $this->offeredGraphCandidate(request: $request, graph: $graph);

		return $this->saveGraphMatch(request: $request, match: ['field' => $field] + $match);
	}//end applyGraphTransition()

	/**
	 * Save the offered graph move with the form's values and announce it.
	 *
	 * The form's values and the move are written in ONE save; the move's own
	 * write comes last so it always wins.
	 *
	 * @param TransitionRequest    $request The object, the action and the payload.
	 * @param array<string, mixed> $match   The offered candidate (`form`, `write`) plus the state `field`.
	 *
	 * @return ObjectEntity The saved object.
	 */
	private function saveGraphMatch(TransitionRequest $request, array $match): ObjectEntity {
		$field      = $match['field'];
		$accepted   = $this->graphMoves->acceptedValues(form: $match['form'], data: $request->data, action: $request->action);
		$objectData = $request->object->getObject();
		$from       = (string)($objectData[$field] ?? '');
		$objectData = array_merge($objectData, $accepted, $match['write']);

		$saved = $this->saveGraphMove(request: $request, objectData: $objectData);

		$this->dispatchTransitioned(
			object: $saved,
			move: new TransitionMove(action: $request->action, from: $from, to: (string)($objectData[$field] ?? ''))
		);

		return $saved;
	}//end saveGraphMatch()

	/**
	 * The current graph candidate whose published action is the requested one.
	 *
	 * Re-runs the SAME derivation as `availableActions()`. An action that is
	 * not offered takes no payload either: an undeclared key is answered as
	 * before, ahead of the refusal.
	 *
	 * @param TransitionRequest   $request The requested action, its payload and the object.
	 * @param LifecycleGraphBlock $graph   The `graph` block and the lifecycle field it drives.
	 *
	 * @return array<string, mixed> The matching candidate (`published`, `form`, `write`).
	 *
	 * @throws RuntimeException When the action is not a current candidate.
	 * @throws InvalidTransitionInputException When `$data` holds a key no form names.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function offeredGraphCandidate(TransitionRequest $request, LifecycleGraphBlock $graph): array {
		$candidates = $this->graphCandidates(object: $request->object, graph: $graph);
		foreach ($candidates as $candidate) {
			if ($candidate['published']['action'] === $request->action) {
				return $candidate;
			}
		}

		$this->resolveTransitionInputs(inputs: [], data: $request->data, action: $request->action);
		throw new RuntimeException(
			sprintf('Transition "%s" is not allowed from the current state.', $request->action)
		);
	}//end offeredGraphCandidate()

	/**
	 * Save a graph move through the unchanged ObjectService path.
	 *
	 * Snapshots the session user at the transition boundary and forwards it
	 * explicitly to the save path, mirroring the static-mode contract, and
	 * names the move for the listeners and the audit trail, so a reopen is
	 * recorded as a reopen rather than as an anonymous status change. On the
	 * system path the save skips RBAC and the organisation filter.
	 *
	 * @param TransitionRequest    $request    The requested action and the object.
	 * @param array<string, mixed> $objectData The object data with the move written.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function saveGraphMove(TransitionRequest $request, array $objectData): ObjectEntity {
		return $this->saveTransitionedData(request: $request, objectData: $objectData);
	}//end saveGraphMove()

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
		$annotation = $this->getLifecycleAnnotation(schema: $schema);
		$edges = ($annotation['edges'] ?? null);
		if (is_array($edges) === false || $edges === []) {
			return $annotation;
		}

		$annotation['transitions'] = [];
		if ($this->edgeResolver !== null) {
			$annotation['transitions'] = $this->edgeResolver->transitionsFor(object: $object, edges: $edges)['transitions'];
		}

		return $annotation;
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
