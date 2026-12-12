<?php

/**
 * TimeTrackerLinksController — Tier-2 REST controller for NC TimeManager
 * entry links.
 *
 * Surface:
 *
 *   - GET    /api/objects/{r}/{s}/{id}/time-tracker            — list linked entries
 *   - POST   /api/objects/{r}/{s}/{id}/time-tracker            — link existing entry `{entryType,id}`
 *   - POST   /api/objects/{r}/{s}/{id}/time-tracker/new        — create + link client `{name}`
 *   - DELETE /api/objects/{r}/{s}/{id}/time-tracker/{entryId}  — unlink entry
 *   - GET    /api/integrations/time-tracker/available?search=  — client picker source
 *
 * NC TimeManager entries are user-scoped (rows carry a `user_id`), so
 * there is no admin gate — the active session's user owns the entries it
 * can link/create.
 *
 * Note: the leaf slug is `time-tracker` (with a hyphen); the underlying
 * NC app id is `timemanager` (no hyphen).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 * @link    https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Closure;
use Exception;
use OCA\OpenRegister\Controller\Support\TimeCaptureEndpoint;
use OCA\OpenRegister\Controller\Support\TimeTrackerLinksControllerServices;
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Support\LinkedSourceActions;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\TimeTracker\TimeEntry;
use OCA\OpenRegister\Service\TimeTrackerLinkServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Tier-2 TimeManager links controller.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class TimeTrackerLinksController extends Controller {
	use ObjectLinkActionsTrait;

	/**
	 * Backing service.
	 *
	 * @var TimeTrackerLinkServiceInterface
	 */
	private readonly TimeTrackerLinkServiceInterface $linkService;

	/**
	 * OR object resolver.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Answers a time capture on a resolved object.
	 *
	 * @var TimeCaptureEndpoint
	 */
	private readonly TimeCaptureEndpoint $timeCapture;

	/**
	 * Constructor.
	 *
	 * @param IRequest                           $request  HTTP request.
	 * @param TimeTrackerLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		TimeTrackerLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->linkService = $services->linkService;
		$this->objectService = $services->objectService;
		$this->timeCapture = new TimeCaptureEndpoint(request: $request, capture: $services->capture, idempotency: $services->idempotency);
	}//end __construct()

	/**
	 * List linked TimeManager entries for an object.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter; renaming breaks route binding.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject resolves the object through ObjectService under read RBAC +
	 *   multitenancy and answers 404 when the caller cannot read it; the listing is that readable object's own link rows.
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		$action = $this->resultsOf(fetch: fn (ObjectEntity $object): array => $this->linkService->getLinkedEntries($object->getUuid()));

		return $this->listWhenInstalled(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id), action: $action);
	}//end index()

	/**
	 * Link an existing TimeManager entry.
	 *
	 * Body: `{ entryType: 'client'|'task'|'time', id: string }`.
	 *
	 * The object comes from the `{objectId}` route parameter: a JSON body's `id`
	 * (the entry) overrides a route parameter of the same name, so a `{id}` route
	 * looked the entry up as the object and answered 404 (#1913).
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema   Schema slug or id.
	 * @param string $objectId Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); TimeTrackerLinkService reads the entry with user_id = the caller, so another user's entry is not linked.
	 */
	public function link(string $register, string $schema, string $objectId): JSONResponse {
		$action = (new LinkedSourceActions(request: $this->request))->linkByTexts(params: ['entryType', 'id'], link: $this->linkEntry(...));

		return $this->onWhenInstalled(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $objectId), action: $action);
	}//end link()

	/**
	 * Create a new TimeManager client and link it.
	 *
	 * Body: `{ name: string }`.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter; renaming breaks route binding.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the client is created as the session user.
	 */
	public function createAndLink(string $register, string $schema, string $id): JSONResponse {
		$action = $this->namedLinkOf(create: $this->linkService->createAndLinkClient(...));

		return $this->onWhenInstalled(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id), action: $action);
	}//end createAndLink()

	/**
	 * Book a captured stretch of work onto the object's task.
	 *
	 * Body: `{ start: ISO 8601, durationMinutes: 1-1440, note?: string, project?: string, idempotencyKey?: string }`;
	 * the key may also come as the `Idempotency-Key` header. A repeated key with the same body answers the
	 * first link again (`Idempotent-Replayed: true`) and writes nothing; the same key with another body is 409.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse 201 with the time entry's link, or 400, 401, 404, 409, 501 or 503.
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter; renaming breaks route binding.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the captured time entry is the caller's own.
	 */
	public function captureTime(string $register, string $schema, string $id): JSONResponse {
		$action = fn (ObjectEntity $object): JSONResponse => $this->timeCapture->answer(
			object: $object,
			target: $this->linkTargetOf(object: $object),
			table: $register . '/' . $schema
		);

		return $this->onWhenInstalled(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id), action: $action);
	}//end captureTime()

	/**
	 * Unlink a TimeManager entry.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 * @param string $entryId Upstream entry uuid.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter; renaming breaks route binding.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the delete is scoped to that object's uuid (ObjectKeyLinkTrait::deleteObjectLinks).
	 */
	public function destroy(string $register, string $schema, string $id, string $entryId): JSONResponse {
		$action = (new LinkedSourceActions(request: $this->request))->unlink(
			unlink: fn (string $uuid) => $this->linkService->unlink($uuid, $entryId)
		);

		return $this->onWhenInstalled(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id), action: $action);
	}//end destroy()

	/**
	 * List the current user's TimeManager clients (picker source).
	 *
	 * Query param: `search` — optional name substring.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped list: returns the current user's own TimeTracker clients; no caller-supplied object id.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function available(): JSONResponse {
		return $this->whenTimeManagerInstalled(
			answer: fn (): JSONResponse => LinkedSourceResponses::listed(
				items: $this->linkService->getAvailableClients((new LinkedSourceActions(request: $this->request))->search())
			)
		);
	}//end available()

	/**
	 * Link an existing TimeManager entry to the object.
	 *
	 * @param ObjectEntity $object    The object.
	 * @param string       $entryType `client`, `task` or `time`.
	 * @param string       $entryId   The upstream entry id.
	 *
	 * @return TimeTrackerLink The link.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function linkEntry(ObjectEntity $object, string $entryType, string $entryId): TimeTrackerLink {
		return $this->linkService->linkEntry($this->linkTargetOf(object: $object), new TimeEntry(type: $entryType, id: $entryId));
	}//end linkEntry()

	/**
	 * List for the object its route names, when the TimeManager app is installed; 501 otherwise.
	 *
	 * @param ObjectLinkRoute $route  The object as the route names it.
	 * @param Closure         $action Receives the object; returns the response.
	 *
	 * @return JSONResponse The response.
	 */
	private function listWhenInstalled(ObjectLinkRoute $route, Closure $action): JSONResponse {
		return $this->whenTimeManagerInstalled(answer: fn (): JSONResponse => $this->listLinkedObject(route: $route, action: $action));
	}//end listWhenInstalled()

	/**
	 * Run a link action on the object its route names, when the TimeManager app is installed; 501 otherwise.
	 *
	 * @param ObjectLinkRoute $route  The object as the route names it.
	 * @param Closure         $action Receives the object; returns the response.
	 *
	 * @return JSONResponse The response.
	 */
	private function onWhenInstalled(ObjectLinkRoute $route, Closure $action): JSONResponse {
		return $this->whenTimeManagerInstalled(answer: fn (): JSONResponse => $this->onLinkedObject(route: $route, action: $action));
	}//end onWhenInstalled()

	/**
	 * Run the answer when the TimeManager app is installed; 501 otherwise.
	 *
	 * @param Closure $answer Returns the response.
	 *
	 * @return JSONResponse The answer, or 501.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function whenTimeManagerInstalled(Closure $answer): JSONResponse {
		if ($this->linkService->isTimeManagerAvailable() === false) {
			return $this->appNotInstalled(appName: 'NC TimeManager');
		}

		return $answer();
	}//end whenTimeManagerInstalled()

	/**
	 * Map a service-layer Exception to a JSONResponse.
	 *
	 * Exception codes carry HTTP intent:
	 *   - 400 → bad request
	 *   - 401 → unauthorized (no user)
	 *   - 404 → not found
	 *   - 409 → conflict (duplicate link)
	 *   - 503 → service unavailable
	 *   - everything else → 400 bad request
	 *
	 * @param Exception $exception Source exception.
	 *
	 * @return JSONResponse
	 */
	protected function mapException(Exception $exception): JSONResponse {
		return LinkedSourceResponses::failure(exception: $exception, passThrough: [400, 401, 404, 409, 503]);
	}//end mapException()
}//end class
