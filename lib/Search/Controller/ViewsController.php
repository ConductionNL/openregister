<?php

/**
 * ViewsController
 *
 * Controller for managing saved search views across multiple registers and schemas.
 * Provides CRUD operations for views that store search configurations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Search\Controller;

use OCA\OpenRegister\Search\Controller\Support\ViewPaging;
use OCA\OpenRegister\Search\Controller\Support\ViewResponsesInterface;
use OCA\OpenRegister\Search\Controller\Support\ViewWrites;
use OCA\OpenRegister\Search\Db\View;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\CalendarRange;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for managing saved search views
 *
 * This controller handles operations for creating, reading, updating, and deleting
 * saved search views. Views allow users to save complex search configurations
 * including multiple registers, schemas, filters, and display settings.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 * @spec openspec/specs/faceting-configuration/spec.md
 */
class ViewsController extends Controller {

	/**
	 * The error answers of the saved-views API.
	 *
	 * @var ViewResponsesInterface
	 */
	private ViewResponsesInterface $responses;

	/**
	 * Slices the views list by the paging parameters.
	 *
	 * @var ViewPaging
	 */
	private ViewPaging $paging;

	/**
	 * The create, update and patch paths.
	 *
	 * @var ViewWrites
	 */
	private ViewWrites $writes;

	/**
	 * The controller's injected services.
	 *
	 * @var ViewsControllerServices
	 */
	private ViewsControllerServices $services;

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request  The current request.
	 * @param ViewsControllerServices $services The saved-views API services.
	 */
	public function __construct(IRequest $request, ViewsControllerServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->responses        = $services->responses();
		$this->paging           = new ViewPaging();
		$this->services         = $services;
		$this->writes           = new ViewWrites(services: $services, responses: $this->responses, request: $request);
	}//end __construct()

	/**
	 * The view with the `_presentation` of this request, when one is sent.
	 *
	 * A reader who switched the open view for this page only (REQ-VIEW-PRES-07)
	 * sends the presentation as `_presentation` (JSON). Nothing is stored.
	 *
	 * @param View $view The view the caller may read
	 *
	 * @return View The view, or a copy carrying the session presentation
	 *
	 * @throws InvalidArgumentException If `_presentation` is not an object or cannot render
	 */
	private function sessionPresented(View $view): View {
		$raw = $this->request->getParam('_presentation');
		if ($raw === null || $raw === '') {
			return $view;
		}

		if (is_string($raw) === true) {
			$raw = json_decode($raw, true);
		}

		if (is_array($raw) === false) {
			throw new InvalidArgumentException('_presentation must be a presentation object');
		}

		return $this->services->views->viewService->withSessionPresentation(view: $view, presentation: $raw);
	}//end sessionPresented()

	/**
	 * Get all views for the current user
	 *
	 * This method retrieves all saved views that belong to the current user,
	 * as well as any public views shared by other users.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with views or error
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-8
	 */
	public function index(): JSONResponse {
		try {
			return $this->listViews();
		} catch (\Exception $e) {
			return $this->responses->failed(what: ['action' => 'fetching views', 'error' => 'Failed to fetch views'], e: $e);
		}//end try
	}//end index()

	/**
	 * The views listing of {@see index()} for a signed-in caller.
	 *
	 * @return JSONResponse The page of views and the total, or 401 when not signed in.
	 */
	private function listViews(): JSONResponse {
		$userId = $this->services->viewers->currentUid();

		if (empty($userId) === true) {
			return $this->responses->unauthenticated();
		}

		$params = $this->request->getParams();

		// Ledger row 9.4: the caller's own views, the ones shared with a
		// group they are in, and the public ones, each carrying the access
		// they hold on it.
		$views = $this->services->views->viewService->findAllFor(reach: $this->services->viewers->reachOf(userId: $userId));

		return new JSONResponse(
			data: [
				'results' => array_map(fn ($view) => $view->jsonSerialize(), $this->paging->pageOf(views: $views, params: $params)),
				'total' => count($views),
			]
		);
	}//end listViews()

	/**
	 * Get a specific view by ID
	 *
	 * @param string $id The view ID (UUID or numeric ID)
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with view or error
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-8
	 */
	public function show(string $id): JSONResponse {
		try {
			return $this->showView(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->responses->viewNotFound();
		} catch (\Exception $e) {
			return $this->responses->failed(what: ['action' => 'fetching view', 'error' => 'Failed to fetch view', 'id' => $id], e: $e);
		}//end try
	}//end show()

	/**
	 * The view the caller reaches, as JSON; 401 for an anonymous caller.
	 *
	 * A view shared with the caller's group (or public) is read by them as the list
	 * already lists it; only writes stay with whoever the view reaches for writing.
	 *
	 * @param string $id The view id.
	 *
	 * @return JSONResponse The view.
	 *
	 * @throws DoesNotExistException When the caller reaches no view with this id.
	 * @throws \Exception            When the view cannot be read.
	 */
	private function showView(string $id): JSONResponse {
		$userId = $this->services->viewers->currentUid();
		if (empty($userId) === true) {
			return $this->responses->unauthenticated();
		}

		$view = $this->writes->requireReachableView(id: $id, userId: $userId);

		return new JSONResponse(data: ['view' => $view->jsonSerialize()]);
	}//end showView()

	/**
	 * Create a new view
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with created view or error
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-8
	 */
	public function create(): JSONResponse {
		try {
			return $this->writes->createView();
		} catch (InvalidArgumentException $e) {
			return $this->responses->refusalFor(e: $e);
		} catch (\Exception $e) {
			return $this->responses->failed(what: ['action' => 'creating view', 'error' => 'Failed to create view'], e: $e);
		}
	}//end create()

	/**
	 * Update an existing view
	 *
	 * A body that carries the view's own `id` (a read sent back as it came) is
	 * accepted: the view written is always the one the URL names.
	 *
	 * @param int|string $id The view ID (a body `id` merges over the route's).
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with updated view or error
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-8
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-read-can-be-written-back-unchanged
	 */
	public function update(int|string $id): JSONResponse {
		$id = $this->routeId(given: $id);
		try {
			return $this->writes->updateView(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->responses->viewNotFound();
		} catch (InvalidArgumentException $e) {
			return $this->responses->refusalFor(e: $e);
		} catch (\Exception $e) {
			return $this->responses->failed(what: ['action' => 'updating view', 'error' => 'Failed to update view', 'id' => $id], e: $e);
		}
	}//end update()

	/**
	 * The view id as the URL gave it.
	 *
	 * Nextcloud hands a controller argument the merged request parameter, and a
	 * JSON body merges over the route's. A view read sent back as its own write
	 * carries the stored integer `id`, which would otherwise fail the argument's
	 * type before any check ran, and a body naming another view's id would move
	 * the write onto that view.
	 *
	 * @param int|string $given The value the controller was handed.
	 *
	 * @return string The URL's id, or the given one when the request has no route parameters.
	 *
	 * @psalm-suppress NoInterfaceProperties `urlParams` is a documented read-only property of IRequest.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-read-can-be-written-back-unchanged
	 */
	private function routeId(int|string $given): string {
		$routed = $this->request->urlParams ?? null;
		if (is_array($routed) === true && is_string($routed['id'] ?? null) === true && $routed['id'] !== '') {
			return $routed['id'];
		}

		return (string) $given;
	}//end routeId()

	/**
	 * Patch view details (partial update)
	 *
	 * Updates only the fields provided in the request.
	 * This is different from PUT (update) which requires all fields.
	 *
	 * @param int|string $id View ID (a body `id` merges over the route's).
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with patched view or error
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-8
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-read-can-be-written-back-unchanged
	 */
	public function patch(int|string $id): JSONResponse {
		$id = $this->routeId(given: $id);
		try {
			return $this->writes->patchView(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->responses->viewNotFound();
		} catch (InvalidArgumentException $e) {
			return $this->responses->refusalFor(e: $e);
		} catch (\Exception $e) {
			return $this->responses->failed(what: ['action' => 'patching view', 'error' => 'Failed to patch view', 'id' => $id], e: $e);
		}//end try
	}//end patch()

	/**
	 * Delete a view
	 *
	 * @param string $id The view ID
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with delete confirmation or error
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-8
	 */
	public function destroy(string $id): JSONResponse {
		try {
			return $this->deleteView(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->responses->viewNotFound();
		} catch (\Exception $e) {
			return $this->responses->failed(what: ['action' => 'deleting view', 'error' => 'Failed to delete view', 'id' => $id], e: $e);
		}//end try
	}//end destroy()

	/**
	 * Delete a view for the session user.
	 *
	 * @param string $id The view ID.
	 *
	 * @return JSONResponse The 204 confirmation, or the 401.
	 */
	private function deleteView(string $id): JSONResponse {
		$userId = $this->services->viewers->currentUid();
		if (empty($userId) === true) {
			return $this->responses->unauthenticated();
		}

		// The service refuses everybody who neither owns the view nor administers the instance.
		$this->services->views->viewService->delete(id: $id, reach: $this->services->viewers->reachOf(userId: $userId));

		return new JSONResponse(data: ['message' => 'View deleted successfully'], statusCode: 204);
	}//end deleteView()

	/**
	 * Get the kanban board (columns + paginated cards) for a kanban view
	 *
	 * Read-only: this endpoint only derives columns and fetches cards. There
	 * is deliberately NO "move card" write here — moving a card between
	 * columns MUST go through the existing guarded object PATCH/PUT API
	 * (RBAC + `x-openregister-lifecycle`), never a bespoke endpoint
	 * (REQ-VIEW-KANBAN-03).
	 *
	 * @param string $id The view ID (UUID or numeric ID)
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with kanban board data or error
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	public function kanban(string $id): JSONResponse {
		try {
			return $this->kanbanBoard(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->responses->viewNotFound();
		} catch (InvalidArgumentException $e) {
			return $this->responses->refusalFor(e: $e);
		} catch (\Exception $e) {
			return $this->responses->failed(what: ['action' => 'building kanban board', 'error' => 'Failed to build kanban board', 'id' => $id], e: $e);
		}//end try
	}//end kanban()

	/**
	 * The kanban board of a view the session user reaches.
	 *
	 * @param string $id The view ID (UUID or numeric ID).
	 *
	 * @return JSONResponse The board, or the 401.
	 */
	private function kanbanBoard(string $id): JSONResponse {
		$userId = $this->services->viewers->currentUid();
		if (empty($userId) === true) {
			return $this->responses->unauthenticated();
		}

		$view = $this->sessionPresented(view: $this->writes->requireReachableView(id: $id, userId: $userId));

		return new JSONResponse(data: $this->services->views->viewPresentation->getKanbanBoard(view: $view, requestParams: $this->request->getParams()));
	}//end kanbanBoard()

	/**
	 * Get the objects for a calendar view within a visible date range
	 *
	 * @param string $id The view ID (UUID or numeric ID)
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with calendar range data or error
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-calendar-plots-objects-by-a-date-field-over-a-range-req-view-cal-04
	 */
	public function calendar(string $id): JSONResponse {
		try {
			return $this->calendarRange(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->responses->viewNotFound();
		} catch (InvalidArgumentException $e) {
			return $this->responses->refusalFor(e: $e);
		} catch (\Exception $e) {
			return $this->responses->failed(what: ['action' => 'querying calendar range', 'error' => 'Failed to query calendar range', 'id' => $id], e: $e);
		}//end try
	}//end calendar()

	/**
	 * The calendar range query of {@see calendar()} for a signed-in caller.
	 *
	 * @param string $id View ID.
	 *
	 * @return JSONResponse The objects in range, 401 when not signed in, or 400 without a full range.
	 */
	private function calendarRange(string $id): JSONResponse {
		$userId = $this->services->viewers->currentUid();

		if (empty($userId) === true) {
			return $this->responses->unauthenticated();
		}

		return $this->calendarRangeFor(id: $id, userId: $userId);
	}//end calendarRange()

	/**
	 * The calendar range query of a signed-in caller: the range must name both ends.
	 *
	 * @param string $id     View ID.
	 * @param string $userId The caller.
	 *
	 * @return JSONResponse The objects in range, or 400 without a full range.
	 */
	private function calendarRangeFor(string $id, string $userId): JSONResponse {
		$params     = $this->request->getParams();
		$rangeStart = $params['start'] ?? $params['rangeStart'] ?? null;
		$rangeEnd   = $params['end'] ?? $params['rangeEnd'] ?? null;

		if (empty($rangeStart) === true || empty($rangeEnd) === true) {
			return $this->responses->rangeRequired();
		}

		return $this->calendarObjectsOf(
			view: $this->sessionPresented(view: $this->writes->requireReachableView(id: $id, userId: $userId)),
			range: new CalendarRange(start: $rangeStart, end: $rangeEnd)
		);
	}//end calendarRangeFor()

	/**
	 * The objects of an owned view that fall in the visible date range.
	 *
	 * @param View          $view  The owned view.
	 * @param CalendarRange $range The visible date range.
	 *
	 * @return JSONResponse The calendar range data.
	 */
	private function calendarObjectsOf(View $view, CalendarRange $range): JSONResponse {
		// The whole request is deliberately NOT handed on. The service
		// took a `$requestParams` array it `unset()` on its first line,
		// reserved for a filter passthrough nobody wrote, and an argument
		// that is thrown away is an argument a reader has to check before
		// they can rule it out.
		$result = $this->services->views->viewPresentation->getCalendarObjects(view: $view, range: $range);

		return new JSONResponse(data: $result);
	}//end calendarObjectsOf()
}//end class
