<?php

/**
 * OpenProjectLinksController — Tier-2 REST controller for OpenProject
 * work-package links (external / OpenConnector-routed).
 *
 * Surface:
 *
 *   - GET    /api/objects/{r}/{s}/{id}/openproject            — list linked work packages
 *   - POST   /api/objects/{r}/{s}/{id}/openproject            — link existing work package `{workPackageId}`
 *   - POST   /api/objects/{r}/{s}/{id}/openproject/new        — create + link `{projectId, subject, type?}`
 *   - DELETE /api/objects/{r}/{s}/{id}/openproject/{wpId}     — unlink work package
 *   - GET    /api/integrations/openproject/available?search=  — work-package picker source
 *
 * OpenProject is external — the install dependency is OpenConnector
 * (which carries the `openproject` source + credentials, AD-4 / AD-22).
 * When the source is unconfigured / unreachable the service raises a
 * 503-with-cause Exception so the UI degrades to a "Configure" CTA
 * rather than a broken tab (wave-5.2 4-state auth UX).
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

use Exception;
use OCA\OpenRegister\Controller\Support\OpenProjectLinksControllerServices;
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Support\LinkedSourceActions;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Db\OpenProjectLink;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\WorkPackageDraft;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Tier-2 OpenProject links controller.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class OpenProjectLinksController extends Controller {
	use ObjectLinkActionsTrait;

	/**
	 * The controller's collaborators; the backing link service is read through it.
	 *
	 * @var OpenProjectLinksControllerServices
	 */
	private readonly OpenProjectLinksControllerServices $services;

	/**
	 * OR object resolver.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param IRequest                           $request  HTTP request.
	 * @param OpenProjectLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		OpenProjectLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->objectService = $services->objectService;
	}//end __construct()

	/**
	 * List linked OpenProject work packages for an object.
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
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read RBAC +
	 *   multitenancy); the listing is that readable object's own link rows.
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
		return $this->openConnectorMissing() ?? $this->onLinkedObject(
			route: $route,
			action: $this->resultsOf(fetch: fn (ObjectEntity $object): array => $this->services->linkService->getLinkedWorkPackages($object->getUuid()))
		);
	}//end indexForObject()

	/**
	 * Link an existing OpenProject work package.
	 *
	 * Body: `{ workPackageId: int }`.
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
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read RBAC +
	 *   multitenancy); the target is read through the administrator-configured OpenProject source, the same shared connection
	 *   every user's picker lists, so there is no per-user OpenProject item to reach by id.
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
		return $this->openConnectorMissing() ?? $this->onLinkedObject(
			route: $route,
			action: (new LinkedSourceActions(request: $this->request))->linkById(
				param: 'workPackageId',
				link: fn (ObjectEntity $object, int $workPackageId) => $this->services->linkService->linkWorkPackage(
					$this->linkTargetOf(object: $object),
					$workPackageId
				)
			)
		);
	}//end linkForObject()

	/**
	 * Create a new OpenProject work package and link it.
	 *
	 * Body: `{ projectId: string, subject: string, type?: string }`.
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
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read RBAC +
	 *   multitenancy); the item is created through the administrator-configured OpenProject source.
	 */
	public function createAndLink(string $register, string $schema, string $id): JSONResponse {
		return $this->createAndLinkForObject(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id));
	}//end createAndLink()

	/**
	 * createAndLink() for the object the route names.
	 *
	 * @param ObjectLinkRoute $route The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function createAndLinkForObject(ObjectLinkRoute $route): JSONResponse {
		return $this->openConnectorMissing() ?? $this->onLinkedObject(
			route: $route,
			action: (new LinkedSourceActions(request: $this->request))->linkByTexts(
				params: ['projectId', 'subject'],
				link: $this->createWorkPackage(...)
			)
		);
	}//end createAndLinkForObject()

	/**
	 * Unlink an OpenProject work package.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 * @param string $wpId Work-package id (numeric).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read RBAC +
	 *   multitenancy); the delete is scoped to that object's uuid.
	 */
	public function destroy(string $register, string $schema, string $id, string $wpId): JSONResponse {
		return $this->destroyForObject(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id), wpId: $wpId);
	}//end destroy()

	/**
	 * destroy() for the object the route names.
	 *
	 * @param ObjectLinkRoute $route The object the route names.
	 * @param string    $wpId Work-package id (numeric).
	 *
	 * @return JSONResponse
	 */
	private function destroyForObject(ObjectLinkRoute $route, string $wpId): JSONResponse {
		return $this->openConnectorMissing() ?? $this->onLinkedObject(
			route: $route,
			action: (new LinkedSourceActions(request: $this->request))->unlink(
				unlink: fn (string $uuid) => $this->services->linkService->unlink($uuid, (int)$wpId)
			)
		);
	}//end destroyForObject()

	/**
	 * List work packages reachable through the OpenConnector
	 * `openproject` source (picker source).
	 *
	 * Query param: `search` — optional subject substring.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function available(): JSONResponse {
		return $this->openConnectorMissing() ?? $this->listAvailableWorkPackages();
	}//end available()

	/**
	 * Create a work package in the project and link it; the optional `type` param picks its type.
	 *
	 * @param ObjectEntity $object    The object the work package is linked to.
	 * @param string       $projectId The OpenProject project id.
	 * @param string       $subject   The work package subject.
	 *
	 * @return OpenProjectLink The link.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function createWorkPackage(ObjectEntity $object, string $projectId, string $subject): OpenProjectLink {
		$type = (string)$this->request->getParam('type', '');

		return $this->services->linkService->createAndLinkDraft(
			$this->linkTargetOf(object: $object),
			new WorkPackageDraft(projectId: $projectId, subject: $subject, type: $type)
		);
	}//end createWorkPackage()

	/**
	 * The picker listing of the reachable work packages; a failure is mapped by mapException().
	 *
	 * @return JSONResponse The listing, or the mapped failure.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function listAvailableWorkPackages(): JSONResponse {
		$search = (new LinkedSourceActions(request: $this->request))->search();

		try {
			return LinkedSourceResponses::listed(items: $this->services->linkService->getAvailableWorkPackages($search));
		} catch (Exception $e) {
			return $this->mapException(exception: $e);
		}
	}//end listAvailableWorkPackages()

	/**
	 * The 501 answer when the OpenConnector app is not installed; null when it is.
	 *
	 * @return JSONResponse|null The 501, or null to go on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	private function openConnectorMissing(): ?JSONResponse {
		if ($this->services->linkService->isOpenConnectorAvailable() === false) {
			return $this->appNotInstalled(appName: 'OpenConnector');
		}

		return null;
	}//end openConnectorMissing()

	/**
	 * Map a service-layer Exception to a JSONResponse.
	 *
	 * Exception codes carry HTTP intent:
	 *   - 400 → bad request
	 *   - 401 → unauthorized (no user)
	 *   - 404 → not found
	 *   - 409 → conflict (duplicate link)
	 *   - 502 → bad gateway (malformed upstream response)
	 *   - 503 → service unavailable (source unconfigured / down)
	 *   - everything else → 400 bad request
	 *
	 * @param Exception $exception Source exception.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper: maps a service exception code to an HTTP status;
	 *              the link REST contract is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	protected function mapException(Exception $exception): JSONResponse {
		return LinkedSourceResponses::failure(exception: $exception, passThrough: [400, 401, 404, 409, 502, 503]);
	}//end mapException()
}//end class
