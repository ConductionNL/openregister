<?php

/**
 * Listing and running the actions declared on an object.
 *
 * One list, one run path. A schema declares an action once (its inputs, who
 * may run it, when it is available and what it does) and this controller is
 * where a person's click reaches it; apps stop writing a controller per verb.
 *
 * 🔴 THE ACTION AUTHORISES, THE BODY EXECUTES (ADR-023). The caller must hold
 * the action's own right on the object, checked before anything is queued,
 * and the run then executes as that person. The refusal order is fixed:
 * 404 unknown action, 403 no right, 409 precondition unmet, 422 invalid
 * inputs or a body that refused.
 *
 * 🔴 IT ANSWERS A HINT, NEVER A ROUTE. `next` is `stay`, `next` or `list`; the
 * list the person came from owns its own notion of "the next item".
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-the-actions-a-user-may-run-on-an-object-are-listed-in-one-place
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ObjectActionsControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectActionsSelection;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Exception\LifecycleProviderException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Flow\FlowNextHintsInterface;
use OCA\OpenRegister\Service\Flow\MacroActionResolver;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionBulkInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinitionsInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionHistoryInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionListInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRequest;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRunnerInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionTarget;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Lists and runs declared actions on objects and selections.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The fourteenth type is LifecycleProviderException,
 *   answered as 502 so a provider that could not be asked never reads as "nothing to do".
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-the-actions-a-user-may-run-on-an-object-are-listed-in-one-place
 */
class ObjectActionsController extends Controller {

	/**
	 * The most objects one selection call runs an action on synchronously.
	 *
	 * @var int
	 */
	public const SELECTION_LIMIT = 100;

	/**
	 * Loads the subject.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objects;

	/**
	 * Loads a schema; the `next` hint after a selection.
	 *
	 * @var MacroActionResolver
	 */
	private readonly MacroActionResolver $macros;

	/**
	 * The schema's actions, for the selection surface rule.
	 *
	 * @var ObjectActionDefinitionsInterface
	 */
	private readonly ObjectActionDefinitionsInterface $definitions;

	/**
	 * Lists the actions.
	 *
	 * @var ObjectActionListInterface
	 */
	private readonly ObjectActionListInterface $list;

	/**
	 * Runs one action on one object.
	 *
	 * @var ObjectActionRunnerInterface
	 */
	private readonly ObjectActionRunnerInterface $runner;

	/**
	 * Reads the runs recorded on an object.
	 *
	 * @var ObjectActionHistoryInterface
	 */
	private readonly ObjectActionHistoryInterface $history;

	/**
	 * Hands a large selection to a bulk job.
	 *
	 * @var ObjectActionBulkInterface
	 */
	private readonly ObjectActionBulkInterface $bulk;

	/**
	 * Records a declaration that cannot be read.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request  The request.
	 * @param ObjectActionsControllerServices $services The object actions controller services.
	 */
	public function __construct(
		IRequest $request,
		ObjectActionsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->objects = $services->catalogue->objects;
		$this->macros = $services->catalogue->macros;
		$this->definitions = $services->catalogue->definitions;
		$this->list = $services->catalogue->list;
		$this->runner = $services->execution->runner;
		$this->history = $services->execution->history;
		$this->bulk = $services->execution->bulk;
		$this->logger = $services->platform->logger;
	}//end __construct()

	/**
	 * The actions the caller may run on one object.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object's id, uuid or slug.
	 *
	 * @return JSONResponse `{actions: [...]}`.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $register and $schema are route segments; the object names its own.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-the-actions-a-user-may-run-on-an-object-are-listed-in-one-place
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->actionsFor(id: $id);
	}//end index()

	/**
	 * The runs of actions on one object, newest first.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object's id, uuid or slug.
	 *
	 * @return JSONResponse `{results: [...]}`.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $register and $schema are route segments; the object names its own.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function history(string $register, string $schema, string $id): JSONResponse {
		return $this->historyFor(id: $id);
	}//end history()

	/**
	 * The actions offered on a selection of a schema's objects.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 *
	 * @return JSONResponse `{actions: [...]}`.
	 *
	 * @no-admin-idor-exempt Takes no object id: it lists the schema's bulk actions.
	 *   The schema is loaded within the caller's organisation and answers 404 unless the
	 *   caller may read it at schema level with RBAC on (#4926). ObjectActionList::forSelection()
	 *   then keeps an entry only when ObjectActionGate::may() grants the caller its right;
	 *   each object is checked again when the action runs on it. No object data is returned.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function selection(string $register, string $schema): JSONResponse {
		$subjectSchema = $this->macros->loadSchemaInScope(schema: $schema);
		if ($subjectSchema === null || $this->list->maySeeSelection(schema: $subjectSchema) === false) {
			return new JSONResponse(['error' => 'No such schema'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['actions' => $this->list->forSelection(schema: $subjectSchema, register: $register)]);
	}//end selection()

	/**
	 * Run an action on one object with `{inputs}`.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object's id, uuid or slug.
	 * @param string $key      The action key. Not `$action`: the router keeps that name for the controller method, so it would arrive as null.
	 *
	 * @return JSONResponse The outcome, or 202 with the run for async and suspended runs.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 *
	 * @no-admin-idor-exempt Guarded downstream: subjectOf() finds the object through ObjectService (read RBAC + multitenancy), 'no such object'
	 *   otherwise; ObjectActionRunner runs the action through the object's save path, so its guards, condition, transition
	 *   authorization and the caller's update RBAC still apply.
	 */
	#[NoAdminRequired]
	public function invoke(string $register, string $schema, string $id, string $key): JSONResponse {
		return $this->invokeOn(ref: new ObjectRef(register: $register, schema: $schema, id: $id), action: $key);
	}//end invoke()

	/**
	 * Run an action on a selection with `{ids, inputs}`, one run per object.
	 *
	 * Only an action offered on the `bulk` surface is accepted. Each object
	 * goes through the single-object path, so its own right is checked and a
	 * refusal on one does not stop the others.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $key      The action key (see invoke()).
	 *
	 * @return JSONResponse The summary per object and `next`.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
	 *
	 * @no-admin-idor-exempt Guarded per object: each selected id goes through subjectOf() (read RBAC + multitenancy) and ObjectActionRunner (save
	 *   path: guards, transition authorization, update RBAC); a selection above the limit becomes a bulk job whose executor
	 *   checks the update right on every object.
	 */
	#[NoAdminRequired]
	public function invokeOnSelection(string $register, string $schema, string $key): JSONResponse {
		return $this->selectionInvoked(table: new RegisterSchemaRef(register: $register, schema: $schema), action: $key);
	}//end invokeOnSelection()

	/**
	 * The actions the caller may run on one object.
	 *
	 * @param string $id The object id or uuid.
	 *
	 * @return JSONResponse The actions, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-the-actions-a-user-may-run-on-an-object-are-listed-in-one-place
	 */
	private function actionsFor(string $id): JSONResponse {
		$subject = $this->subjectOf(id: $id);
		if ($subject === null) {
			return $this->noSuchObject();
		}

		try {
			return new JSONResponse(['actions' => $this->list->forObject(object: $subject['object'], schema: $subject['schema'])]);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (LifecycleProviderException $e) {
			// The app answering a provider-mode lifecycle could not be read;
			// an empty list would claim "nothing to do" when the truth is "could not ask".
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
	}//end actionsFor()

	/**
	 * The action runs recorded on one object.
	 *
	 * @param string $id The object id or uuid.
	 *
	 * @return JSONResponse The runs, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	private function historyFor(string $id): JSONResponse {
		$subject = $this->subjectOf(id: $id);
		if ($subject === null) {
			return $this->noSuchObject();
		}

		try {
			return new JSONResponse(['results' => $this->history->forObject(object: $subject['object'], schema: $subject['schema'])]);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}//end historyFor()

	/**
	 * Run one action on the named object with the body's inputs.
	 *
	 * @param ObjectRef $ref    The object the route names.
	 * @param string    $action The action name.
	 *
	 * @return JSONResponse The run's answer, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	private function invokeOn(ObjectRef $ref, string $action): JSONResponse {
		$inputs = $this->request->getParam('inputs', []);
		if (is_array($inputs) === false) {
			return new JSONResponse(['error' => 'Send the inputs as an object "inputs".'], Http::STATUS_BAD_REQUEST);
		}

		$subject = $this->subjectOf(id: $ref->id);
		if ($subject === null) {
			return $this->noSuchObject();
		}

		$route = ['register' => $ref->register, 'schema' => $ref->schema];
		$run = new ObjectActionsSelection(route: $route, action: $action, ids: [$ref->id], inputs: $inputs);
		$result = $this->runOn(subject: $subject, run: $run);

		return new JSONResponse($result['body'], $result['status']);
	}//end invokeOn()

	/**
	 * Run one action on the selection the body names, per object or as a bulk job.
	 *
	 * @param RegisterSchemaRef $table  The register and schema the route names.
	 * @param string            $action The action name.
	 *
	 * @return JSONResponse The run's answer, the job, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
	 */
	private function selectionInvoked(RegisterSchemaRef $table, string $action): JSONResponse {
		$selection = $this->requestedSelection(table: $table, action: $action);
		if ($selection === null) {
			return $this->malformedSelection();
		}

		$offered = $this->offeredOnSelection(selection: $selection);
		if ($offered === null) {
			return new JSONResponse(['error' => sprintf('Action "%s" is not offered on a selection.', $action)], Http::STATUS_BAD_REQUEST);
		}

		return $this->runSelection(offered: $offered, selection: $selection);
	}//end selectionInvoked()

	/**
	 * The selection the body names: unique string ids and an inputs object, or null when either is malformed.
	 *
	 * @param RegisterSchemaRef $table  The register and schema the route names.
	 * @param string            $action The action name.
	 *
	 * @return ObjectActionsSelection|null The selection, or null for a malformed body.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
	 */
	private function requestedSelection(RegisterSchemaRef $table, string $action): ?ObjectActionsSelection {
		$ids = $this->request->getParam('ids', []);
		$inputs = $this->request->getParam('inputs', []);
		if (is_array($ids) === false || $ids === [] || is_array($inputs) === false) {
			return null;
		}

		$ids = array_values(array_unique(array_map('strval', $ids)));
		$route = ['register' => $table->register, 'schema' => $table->schema];

		return new ObjectActionsSelection(route: $route, action: $action, ids: $ids, inputs: $inputs);
	}//end requestedSelection()

	/**
	 * The 400 for a selection that is not a non-empty list of ids with an object of inputs.
	 *
	 * @return JSONResponse The 400.
	 */
	private function malformedSelection(): JSONResponse {
		return new JSONResponse(
			['error' => 'Send the selection as a non-empty list "ids" and the inputs as an object "inputs".'],
			Http::STATUS_BAD_REQUEST
		);
	}//end malformedSelection()

	/**
	 * The selection's schema and its declaration of the action, when the action is offered on a selection.
	 *
	 * @param ObjectActionsSelection $selection The selection: the action key and the register and schema as the caller named them.
	 *
	 * @return array{schema: Schema, definition: ObjectActionDefinition}|null The schema and declaration, or null when not offered.
	 */
	private function offeredOnSelection(ObjectActionsSelection $selection): ?array {
		$selectionSchema = $this->macros->loadSchema(schema: $selection->route['schema']);
		if ($selectionSchema === null) {
			return null;
		}

		$definition = $this->findDefinition(schema: $selectionSchema, selection: $selection);
		if (self::offersBulk(definition: $definition) === false) {
			return null;
		}

		return ['schema' => $selectionSchema, 'definition' => $definition];
	}//end offeredOnSelection()

	/**
	 * Whether a declaration can be run on a selection.
	 *
	 * @param ObjectActionDefinition|null $definition The declaration, or null when it cannot be read.
	 *
	 * @return bool True for a runnable action offered on the `bulk` surface.
	 */
	private static function offersBulk(?ObjectActionDefinition $definition): bool {
		return $definition !== null && $definition->isRunnable() === true && $definition->offersBulk() === true;
	}//end offersBulk()

	/**
	 * Run an offered action on a selection: one run per object, or a bulk job above the limit.
	 *
	 * @param array{schema: Schema, definition: ObjectActionDefinition} $offered   The selection's schema and the action's declaration.
	 * @param ObjectActionsSelection                                    $selection The selection.
	 *
	 * @return JSONResponse The summary per object and `next`, or 202 with the job.
	 */
	private function runSelection(array $offered, ObjectActionsSelection $selection): JSONResponse {
		if (count($selection->ids) > self::SELECTION_LIMIT) {
			return $this->startJob(schema: $offered['schema'], selection: $selection);
		}

		$definition = $offered['definition'];
		$results = array_map(fn (string $id): array => $this->runOnSelected(id: $id, selection: $selection), $selection->ids);
		$succeeded = count(array_filter($results, static fn (array $row): bool => $row['status'] === 'succeeded'));

		return new JSONResponse(
			[
				'action' => $selection->action,
				'summary' => ['succeeded' => $succeeded, 'failed' => (count($results) - $succeeded)],
				'results' => $results,
				'next' => ($definition->next ?? FlowNextHintsInterface::LIST),
			]
		);
	}//end runSelection()

	/**
	 * Hand a selection above the limit to a previewed bulk job.
	 *
	 * @param Schema                 $schema    The selection's schema.
	 * @param ObjectActionsSelection $selection The selection.
	 *
	 * @return JSONResponse 202 with the job and the link to commit it.
	 */
	private function startJob(Schema $schema, ObjectActionsSelection $selection): JSONResponse {
		try {
			$job = $selection->startOn(bulk: $this->bulk, schema: $schema);
		} catch (BulkJobRefusedException $e) {
			return new JSONResponse(['error' => $e->getMessage(), 'reason' => $e->getReason()], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return self::jobAccepted(job: $job, action: $selection->action);
	}//end startJob()

	/**
	 * The 202 for a selection handed to a bulk job.
	 *
	 * @param BulkJob $job    The job.
	 * @param string  $action The action key.
	 *
	 * @return JSONResponse 202 with the job and the link to commit it.
	 */
	private static function jobAccepted(BulkJob $job, string $action): JSONResponse {
		return new JSONResponse(
			[
				'action' => $action,
				'job' => $job->jsonSerialize(),
				'links' => ['commit' => '/api/bulk-jobs/' . $job->getId() . '/commit'],
			],
			Http::STATUS_ACCEPTED
		);
	}//end jobAccepted()

	/**
	 * Run the action on one selected object and summarise the outcome.
	 *
	 * @param string                 $id        The object's id.
	 * @param ObjectActionsSelection $selection The selection.
	 *
	 * @return array<string, mixed> The summary row.
	 */
	private function runOnSelected(string $id, ObjectActionsSelection $selection): array {
		$subject = $this->subjectOf(id: $id);
		if ($subject === null) {
			return ['id' => $id, 'status' => 'failed', 'reason' => 'No such object'];
		}

		$one = $this->runOn(subject: $subject, run: $selection);

		return self::selectedRow(id: $id, one: $one);
	}//end runOnSelected()

	/**
	 * The summary row of one run on a selected object.
	 *
	 * @param string               $id  The object's id.
	 * @param array<string, mixed> $one The run's status and body.
	 *
	 * @return array<string, mixed> The summary row.
	 */
	private static function selectedRow(string $id, array $one): array {
		if ($one['status'] === Http::STATUS_OK || $one['status'] === Http::STATUS_ACCEPTED) {
			return [
				'id' => $id,
				'status' => 'succeeded',
				'run' => ($one['body']['run'] ?? null),
				'outcome' => ($one['body']['outcome'] ?? ($one['body']['status'] ?? null)),
			];
		}

		return ['id' => $id, 'status' => 'failed', 'reason' => (string)($one['body']['message'] ?? ($one['body']['error'] ?? 'refused'))];
	}//end selectedRow()

	/**
	 * Run an action on one resolved object, with the subject as the caller named it.
	 *
	 * @param array{object: ObjectEntity, schema: Schema} $subject The object and its schema.
	 * @param ObjectActionsSelection                       $run     The action key, the inputs, and the register and schema as the caller named them.
	 *
	 * @return array<string, mixed> The run's status and body.
	 */
	private function runOn(array $subject, ObjectActionsSelection $run): array {
		$target = new ObjectActionTarget(
			object: $subject['object'],
			schema: $subject['schema'],
			register: $run->route['register'],
			schemaRef: $run->route['schema']
		);

		return $this->runner->run(target: $target, request: new ObjectActionRequest(key: $run->action, given: $run->inputs));
	}//end runOn()

	/**
	 * The object and its schema, or null when there is no object the caller can reach or its schema does not load.
	 *
	 * @param string $id The object's id, uuid or slug.
	 *
	 * @return array{object: ObjectEntity, schema: Schema}|null The subject.
	 */
	private function subjectOf(string $id): ?array {
		$object = $this->findObject(id: $id);
		if ($object === null) {
			return null;
		}

		$schema = $this->macros->loadSchema(schema: (string)$object->getSchema());
		if ($schema === null) {
			return null;
		}

		return ['object' => $object, 'schema' => $schema];
	}//end subjectOf()

	/**
	 * The 404 for an object the caller cannot reach.
	 *
	 * @return JSONResponse The 404.
	 */
	private function noSuchObject(): JSONResponse {
		return new JSONResponse(['error' => 'No such object'], Http::STATUS_NOT_FOUND);
	}//end noSuchObject()

	/**
	 * The schema's declaration of an action, or null when it cannot be read.
	 *
	 * A declaration that cannot be resolved reads as "not offered", the same
	 * answer findObject() and loadSchema() give, so a broken schema
	 * configuration is a 400 on the selection and never a 500. The cause is
	 * logged, so a defect behind the 400 still leaves a trace.
	 *
	 * @param Schema                 $schema    The selection's schema.
	 * @param ObjectActionsSelection $selection The selection: the action key and the register as the caller named it.
	 *
	 * @return ObjectActionDefinition|null The declaration.
	 */
	private function findDefinition(Schema $schema, ObjectActionsSelection $selection): ?ObjectActionDefinition {
		$action = $selection->action;
		try {
			return ($this->definitions->forSchema(schema: $schema, register: $selection->route['register'])[$action] ?? null);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Object action "{action}" of schema {schema} could not be read: {message}',
				['action' => $action, 'schema' => (string)($schema->getSlug() ?? $schema->getId()), 'message' => $e->getMessage(), 'exception' => $e]
			);
			return null;
		}
	}//end findDefinition()

	/**
	 * The object, or null when there is none the caller can reach.
	 *
	 * The read is a lookup before running an action, not the reader opening
	 * the object, so it stays out of their recently opened list.
	 *
	 * @param string $id The object's id, uuid or slug.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function findObject(string $id): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->objects->find(id: $id));
		} catch (\Throwable) {
			return null;
		}
	}//end findObject()
}//end class
