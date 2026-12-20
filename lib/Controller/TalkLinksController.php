<?php

/**
 * TalkLinksController — Tier-2 REST controller for Talk room links.
 *
 * Backs the bespoke CnTalkTab + picker UX (ADR-019 / ADR-022). Surfaces:
 *   - GET    /api/objects/{register}/{schema}/{id}/talk            — list linked rooms
 *   - POST   /api/objects/{register}/{schema}/{id}/talk            — link existing room
 *   - POST   /api/objects/{register}/{schema}/{id}/talk/new        — create + link
 *   - DELETE /api/objects/{register}/{schema}/{id}/talk/{roomToken}— unlink (does NOT destroy room)
 *   - GET    /api/integrations/talk/rooms?search=                  — picker source
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\TalkLinksControllerServices;
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Support\LinkedSourceActions;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Controller\Support\TalkRoomRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Tier-2 Talk links controller.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class TalkLinksController extends Controller {
	use ObjectLinkActionsTrait;

	/**
	 * The controller's collaborators, read for the Talk link service.
	 *
	 * @var TalkLinksControllerServices
	 */
	private readonly TalkLinksControllerServices $services;

	/**
	 * OR object resolver.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  HTTP request.
	 * @param TalkLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		TalkLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->objectService = $services->objectService;
	}//end __construct()

	/**
	 * List linked Talk rooms for an object.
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
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject resolves the object through ObjectService under read RBAC +
	 *   multitenancy and answers 404 when the caller cannot read it; the listing is that readable object's own link rows.
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		$action = $this->resultsOf(fetch: fn (ObjectEntity $object): array => $this->services->talkLinkService->getLinkedRooms($object->getUuid()));

		$route = new ObjectLinkRoute(register: $register, schema: $schema, id: $id);

		return $this->whenTalkInstalled(answer: fn (): JSONResponse => $this->listLinkedObject(route: $route, action: $action));
	}//end index()

	/**
	 * Link an existing Talk room.
	 *
	 * Body: `{ roomToken: string }`.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); TalkLinkService::requireRoom uses TalkGateway::findRoomForUser (no raw-token fallback), so only a room the caller
	 *   is in is linked (#15200).
	 */
	public function link(string $register, string $schema, string $id): JSONResponse {
		$action = $this->linkRoom(...);

		$route = new ObjectLinkRoute(register: $register, schema: $schema, id: $id);

		return $this->whenTalkInstalled(answer: fn (): JSONResponse => $this->onLinkedObject(route: $route, action: $action));
	}//end link()

	/**
	 * Create a new Talk room and link it.
	 *
	 * Body: `{ name, description?, type? }`.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the room is created in Talk with the session user as its owner.
	 */
	public function createNew(string $register, string $schema, string $id): JSONResponse {
		$action = $this->createRoom(...);

		$route = new ObjectLinkRoute(register: $register, schema: $schema, id: $id);

		return $this->whenTalkInstalled(answer: fn (): JSONResponse => $this->onLinkedObject(route: $route, action: $action));
	}//end createNew()

	/**
	 * Unlink a Talk room. Does NOT destroy the room in Talk.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 * @param string $roomToken Talk room token.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the delete is scoped to that object's uuid (ObjectKeyLinkTrait::deleteObjectLinks).
	 */
	public function destroy(string $register, string $schema, string $id, string $roomToken): JSONResponse {
		$action = (new LinkedSourceActions(request: $this->request))->unlink(
			unlink: fn (string $uuid) => $this->services->talkLinkService->unlinkRoom($uuid, $roomToken)
		);

		$route = new ObjectLinkRoute(register: $register, schema: $schema, id: $id);

		return $this->whenTalkInstalled(answer: fn (): JSONResponse => $this->onLinkedObject(route: $route, action: $action));
	}//end destroy()

	/**
	 * List Talk rooms available to the current user (picker source).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped list: TalkLinkServiceInterface::getAvailableRoomsForUser returns only rooms
	 *   the current user participates in; no unguarded id.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function rooms(): JSONResponse {
		return $this->whenTalkInstalled(
			answer: fn (): JSONResponse => LinkedSourceResponses::listed(
				items: $this->services->talkLinkService->getAvailableRoomsForUser((new LinkedSourceActions(request: $this->request))->search())
			)
		);
	}//end rooms()

	/**
	 * Link the Talk room the `roomToken` param names to the object: 400 without it, 201 with the link.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function linkRoom(ObjectEntity $object): JSONResponse {
		$roomToken = (string)$this->request->getParam('roomToken', '');
		if ($roomToken === '') {
			return LinkedSourceResponses::required(param: 'roomToken');
		}

		$link = $this->services->talkLinkService->linkRoom((new TalkRoomRequest(request: $this->request))->linkedObject(object: $object), $roomToken);

		return LinkedSourceResponses::created(link: $link);
	}//end linkRoom()

	/**
	 * Create a Talk room named by the `name` param (optional `description`, `type`) and link it: 400 without a name.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function createRoom(ObjectEntity $object): JSONResponse {
		$creation = (new TalkRoomRequest(request: $this->request))->creation(object: $object);
		if ($creation === null) {
			return LinkedSourceResponses::required(param: 'name');
		}

		$link = $this->services->talkLinkService->createAndLinkRoom($creation);

		return LinkedSourceResponses::created(link: $link);
	}//end createRoom()

	/**
	 * Run the answer when the Talk app is installed; 501 otherwise.
	 *
	 * @param callable $answer Returns the response.
	 *
	 * @return JSONResponse The answer, or 501.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function whenTalkInstalled(callable $answer): JSONResponse {
		if ($this->services->talkLinkService->isTalkAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Talk');
		}

		return $answer();
	}//end whenTalkInstalled()

	/**
	 * Map a service-layer Exception to a JSONResponse.
	 *
	 * Exception codes carry HTTP intent:
	 *   - 409 → conflict
	 *   - 404 → not found
	 *   - 503 → service unavailable
	 *   - 400 → bad request
	 *   - everything else → 400 bad request
	 *
	 * @param Exception $exception Source exception.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper: maps a service exception code to an HTTP status; the link REST contract is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	protected function mapException(Exception $exception): JSONResponse {
		return LinkedSourceResponses::failure(exception: $exception, passThrough: [409, 404, 503]);
	}//end mapException()
}//end class
