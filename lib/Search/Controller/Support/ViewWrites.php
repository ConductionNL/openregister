<?php

/**
 * ViewWrites
 *
 * The create, update and patch paths of the views controller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Search\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ReachedView;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\ViewService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Validates and saves a new view, a full update and a partial patch.
 *
 * Moved out of ViewsController unchanged; the controller keeps the routes,
 * the route id and the error mapping.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewWrites {
	/**
	 * The write refusals.
	 *
	 * @var ViewWriteChecks
	 */
	private readonly ViewWriteChecks $checks;

	/**
	 * The edit builders.
	 *
	 * @var ViewEdits
	 */
	private readonly ViewEdits $edits;

	/**
	 * The view store.
	 *
	 * @var ViewService
	 */
	private readonly ViewService $viewService;

	/**
	 * The caller's reach over views.
	 *
	 * @var ViewerReachInterface
	 */
	private readonly ViewerReachInterface $viewers;

	/**
	 * Constructor.
	 *
	 * @param ViewsControllerServices $services  The views controller services.
	 * @param ViewResponsesInterface  $responses The shared responses.
	 * @param IRequest                $request   The current request.
	 *
	 * @return void
	 */
	public function __construct(
		ViewsControllerServices $services,
		private readonly ViewResponsesInterface $responses,
		private readonly IRequest $request,
	) {
		$this->viewService = $services->views->viewService;
		$this->viewers     = $services->viewers;
		$this->checks      = new ViewWriteChecks(viewers: $services->viewers, responses: $responses);
		$this->edits       = new ViewEdits(alerts: $services->alerts);
	}//end __construct()

	/**
	 * The view behind an id when it reaches this caller (owned, shared with a
	 * group, public, or admin); anything else is the 404 of a missing view.
	 *
	 * @param string $id     The view id.
	 * @param string $userId The caller.
	 *
	 * @return View The view.
	 *
	 * @throws DoesNotExistException When the view does not reach this caller.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function requireReachableView(string $id, string $userId): View {
		$view  = $this->viewService->findById(id: $id);
		$reach = $this->viewers->reachOf(userId: $userId);
		if ($this->viewers->reaches(view: $view->jsonSerialize(), reach: $reach) === false) {
			throw new DoesNotExistException('View not found or access denied');
		}

		// The access the caller holds, as each row of the list carries it
		// (`@self.access`), so a member opening a view shared with them
		// read-only is told so.
		$view->setAccess($this->viewers->accessOf(view: $view->jsonSerialize(), reach: $reach));

		return $view;
	}//end requireReachableView()

	/**
	 * Create a view owned by the caller, after the body checks.
	 *
	 * @return JSONResponse The created view, or the refusal.
	 */
	public function createView(): JSONResponse {
		$userId = $this->viewers->currentUid();
		if (empty($userId) === true) {
			return $this->responses->unauthenticated();
		}

		$write       = new ViewPatch();
		$write->data = $this->request->getParams();
		return $this->checks->refuseInvalidWrite(write: $write) ?? $this->saveNew(userId: $userId, write: $write);
	}//end createView()

	/**
	 * Save a new view for its owner, once the owner may name its recipients.
	 *
	 * @param string    $userId The owner.
	 * @param ViewPatch $write  The request body.
	 *
	 * @return JSONResponse The created view (201).
	 */
	private function saveNew(string $userId, ViewPatch $write): JSONResponse {
		$data = $write->data;
		$this->viewers->assertMayNameRecipients(
			reached: new ReachedView(view: ['owner' => $userId], reach: $this->viewers->reachOf(userId: $userId)),
			data: $data
		);
		$view = $this->viewService->create(edit: $this->edits->full(write: $write, owner: $userId));
		return new JSONResponse(data: ['view' => $view->jsonSerialize()], statusCode: 201);
	}//end saveNew()

	/**
	 * Replace a view the caller reaches, after the field guard and the body checks.
	 *
	 * The field guard runs before anything is saved: without it any caller reaching a
	 * public view could rename it, rewrite its query or un-publish it. The owner and an
	 * administrator pass it.
	 *
	 * @param string $id View ID.
	 *
	 * @return JSONResponse The updated view, or the refusal.
	 */
	public function updateView(string $id): JSONResponse {
		$userId = $this->viewers->currentUid();
		if (empty($userId) === true) {
			return $this->responses->unauthenticated();
		}

		$update       = new ViewPatch();
		$update->id   = $id;
		$update->data = $this->request->getParams();
		$update->view = $this->requireReachableView(id: $id, userId: $userId);
		$refusal      = $this->checks->refuseForbiddenViewFields(write: $update, userId: $userId);
		if ($refusal === null) {
			$this->checks->assertUpdateRecipients(update: $update, userId: $userId);
		}

		return $refusal ?? $this->checks->refuseInvalidWrite(write: $update) ?? $this->saveUpdate(update: $update);
	}//end updateView()

	/**
	 * Save a full update; a write member saves the owner's view.
	 *
	 * @param ViewPatch $update The route id, stored view and request body.
	 *
	 * @return JSONResponse The updated view.
	 */
	private function saveUpdate(ViewPatch $update): JSONResponse {
		$view = $this->viewService->revise(
			id: $update->id,
			edit: $this->edits->full(write: $update, owner: $update->view->getOwner())
		);
		return new JSONResponse(data: ['view' => $view->jsonSerialize()]);
	}//end saveUpdate()

	/**
	 * Patch a view the caller reaches, after the field guard.
	 *
	 * @param string $id View ID.
	 *
	 * @return JSONResponse The patched view, or the refusal.
	 */
	public function patchView(string $id): JSONResponse {
		$userId = $this->viewers->currentUid();
		if (empty($userId) === true) {
			return $this->responses->unauthenticated();
		}

		$patch       = new ViewPatch();
		$patch->id   = $id;
		$patch->view = $this->requireReachableView(id: $id, userId: $userId);
		$patch->data = $this->request->getParams();

		// The same guard as `update()`. Leaving it off here would have
		// left the hole open behind a different verb, and this method
		// additionally carries `@NoCSRFRequired`.
		$refusal = $this->checks->refuseForbiddenViewFields(write: $patch, userId: $userId);
		if ($refusal === null) {
			$this->checks->assertMayNameRecipientsOf(write: $patch, userId: $userId);
		}

		return $refusal ?? $this->savePatch(patch: $patch);
	}//end patchView()

	/**
	 * Save the patch, keeping the stored value of every field the request leaves out.
	 *
	 * @param ViewPatch $patch The route id, stored view and request body.
	 *
	 * @return JSONResponse The patched view, or the share refusal.
	 */
	private function savePatch(ViewPatch $patch): JSONResponse {
		// The query and presentation are read before the share check, as they always were.
		$definition   = $this->edits->patchedDefinition(patch: $patch);
		$shareRefusal = $this->checks->refuseInvalidShares(data: $patch->data);
		if ($shareRefusal !== null) {
			return $shareRefusal;
		}

		$updatedView = $this->viewService->revise(id: $patch->id, edit: $this->edits->patched(patch: $patch, definition: $definition));
		return new JSONResponse(data: ['view' => $updatedView->jsonSerialize()]);
	}//end savePatch()
}//end class
