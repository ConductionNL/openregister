<?php

/**
 * PollLinksController — Tier-2 REST controller for Polls poll links.
 *
 * Adds explicit link/create endpoints and an available-polls picker
 * source so the picker UX can drive its modal without leaking Polls
 * internals.
 *
 * Endpoints:
 *   - GET    /api/objects/{register}/{schema}/{id}/polls          — list
 *   - POST   /api/objects/{register}/{schema}/{id}/polls          — link existing poll
 *   - POST   /api/objects/{register}/{schema}/{id}/polls/new      — create + link
 *   - DELETE /api/objects/{register}/{schema}/{id}/polls/{pollId} — unlink
 *   - GET    /api/integrations/polls/available                    — picker source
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
use OCA\OpenRegister\Controller\Support\PollDraftParams;
use OCA\OpenRegister\Controller\Support\PollLinksControllerServices;
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Support\LinkedSourceActions;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Tier-2 Poll links controller.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class PollLinksController extends Controller {
	use ObjectLinkActionsTrait;

	/**
	 * The controller's collaborators; the Polls link service is read through it.
	 *
	 * @var PollLinksControllerServices
	 */
	private readonly PollLinksControllerServices $services;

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
	 * @param PollLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		PollLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->objectService = $services->objectService;
	}//end __construct()

	/**
	 * List linked polls for an object.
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
		return $this->indexForObject(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * index() for the object the route names.
	 *
	 * @param ObjectLinkRoute $route The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function indexForObject(ObjectLinkRoute $route): JSONResponse {
		return $this->whenPollsInstalled(
			answer: fn (): JSONResponse => $this->listLinkedObject(
				route: $route,
				action: $this->resultsOf(fetch: fn (ObjectEntity $object): array => $this->services->pollLinkService->getLinkedPolls($object->getUuid()))
			)
		);
	}//end indexForObject()

	/**
	 * Link an existing poll.
	 *
	 * Body: `{ pollId: int }`.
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
	 *   RBAC + multitenancy); PollLinkService::linkPoll links only a poll whose owner is the caller (#15200).
	 */
	public function link(string $register, string $schema, string $id): JSONResponse {
		return $this->linkForObject(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id));
	}//end link()

	/**
	 * link() for the object the route names.
	 *
	 * @param ObjectLinkRoute $route The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function linkForObject(ObjectLinkRoute $route): JSONResponse {
		return $this->whenPollsInstalled(
			answer: fn (): JSONResponse => $this->onLinkedObject(
				route: $route,
				action: (new LinkedSourceActions(request: $this->request))->linkById(
					param: 'pollId',
					link: fn (ObjectEntity $object, int $pollId) => $this->services->pollLinkService->linkPoll($this->linkTargetOf(object: $object), $pollId)
				)
			)
		);
	}//end linkForObject()

	/**
	 * Create a new poll and link it.
	 *
	 * Body:
	 *   `{ title, description?, type?, options: [string], deadline?: ISO-8601 }`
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
	 *   RBAC + multitenancy); the poll is created as the session user.
	 */
	public function createNew(string $register, string $schema, string $id): JSONResponse {
		return $this->createNewForObject(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id));
	}//end createNew()

	/**
	 * createNew() for the object the route names.
	 *
	 * @param ObjectLinkRoute $route The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function createNewForObject(ObjectLinkRoute $route): JSONResponse {
		return $this->whenPollsInstalled(
			answer: fn (): JSONResponse => $this->onLinkedObject(
				route: $route,
				action: $this->createPoll(...)
			)
		);
	}//end createNewForObject()

	/**
	 * Unlink a poll.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 * @param string $pollId Polls poll id (numeric).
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
	public function destroy(string $register, string $schema, string $id, string $pollId): JSONResponse {
		return $this->destroyForObject(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id), pollId: $pollId);
	}//end destroy()

	/**
	 * destroy() for the object the route names.
	 *
	 * @param ObjectLinkRoute $route    The object the route names.
	 * @param string    $pollId Polls poll id (numeric).
	 *
	 * @return JSONResponse
	 */
	private function destroyForObject(ObjectLinkRoute $route, string $pollId): JSONResponse {
		return $this->whenPollsInstalled(
			answer: fn (): JSONResponse => $this->onLinkedObject(
				route: $route,
				action: (new LinkedSourceActions(request: $this->request))->unlink(
					unlink: fn (string $uuid) => $this->services->pollLinkService->unlinkPoll($uuid, (int)$pollId)
				)
			)
		);
	}//end destroyForObject()

	/**
	 * List polls visible to the current user (picker source).
	 *
	 * Query param: `search` — optional title substring.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped list: returns polls visible to the current user; no caller-supplied object id.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function available(): JSONResponse {
		return $this->whenPollsInstalled(
			answer: fn (): JSONResponse => LinkedSourceResponses::listed(
				items: $this->services->pollLinkService->getAvailablePolls((new LinkedSourceActions(request: $this->request))->search())
			)
		);
	}//end available()

	/**
	 * Create the poll the body describes and link it: 400 without a title, 201 with the link.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function createPoll(ObjectEntity $object): JSONResponse {
		$draft = (new PollDraftParams(request: $this->request))->draft();
		if (trim($draft->title) === '') {
			return LinkedSourceResponses::required(param: 'title');
		}

		$link = $this->services->pollLinkService->createAndLinkPoll(target: $this->linkTargetOf(object: $object), draft: $draft);

		return LinkedSourceResponses::created(link: $link);
	}//end createPoll()

	/**
	 * Run the answer when the Polls app is installed; 501 otherwise.
	 *
	 * @param callable $answer Returns the response.
	 *
	 * @return JSONResponse The answer, or 501.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function whenPollsInstalled(callable $answer): JSONResponse {
		if ($this->services->pollLinkService->isPollsAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Polls');
		}

		return $answer();
	}//end whenPollsInstalled()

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
	 * @spec exclude Private helper: maps a service exception code to an HTTP status; the link REST contract
	 *              is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	protected function mapException(Exception $exception): JSONResponse {
		return LinkedSourceResponses::failure(exception: $exception, passThrough: [409, 404, 503, 400]);
	}//end mapException()
}//end class
