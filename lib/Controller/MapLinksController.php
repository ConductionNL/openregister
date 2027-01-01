<?php

/**
 * MapLinksController — Tier-2 REST controller for NC Maps favorite
 * (POI) links.
 *
 * Surface:
 *
 *   - GET    /api/objects/{r}/{s}/{id}/maps               — list linked POIs
 *   - POST   /api/objects/{r}/{s}/{id}/maps               — link existing POI `{favoriteId}`
 *   - POST   /api/objects/{r}/{s}/{id}/maps/new           — create + link POI
 *   - DELETE /api/objects/{r}/{s}/{id}/maps/{favoriteId}  — unlink POI
 *   - GET    /api/integrations/maps/available?search=     — picker source
 *
 * NC Maps favorites are user-scoped, so (unlike Flow) there is no admin
 * gate — the active session's user owns the favorites it can
 * link/create.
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
use OCA\OpenRegister\Controller\Support\MapLinksControllerServices;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\MapLinkServiceInterface;
use OCA\OpenRegister\Service\PoiDraft;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Tier-2 Maps links controller.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class MapLinksController extends Controller {
	use ObjectLinkActionsTrait;

	/**
	 * Backing service.
	 *
	 * @var MapLinkServiceInterface
	 */
	private readonly MapLinkServiceInterface $mapLinkService;

	/**
	 * OR object resolver.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param MapLinksControllerServices $services The map links controller services.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function __construct(
		IRequest $request,
		MapLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->mapLinkService = $services->mapLinkService;
		$this->objectService = $services->objectService;
	}//end __construct()

	/**
	 * List linked Maps POIs for an object.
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
		return $this->linkedPois(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * Link an existing Maps POI.
	 *
	 * Body: `{ favoriteId: int }`.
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
	 *   RBAC + multitenancy); MapLinkService reads the favorite through Maps' FavoritesService::getFavoriteFromDB with the caller's uid.
	 */
	public function link(string $register, string $schema, string $id): JSONResponse {
		return $this->poiLinked(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id));
	}//end link()

	/**
	 * Create a new Maps POI and link it.
	 *
	 * Body: `{ name: string, lat: float, lng: float, category?: string, comment?: string }`.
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
	 *   RBAC + multitenancy); the favorite is created through Maps as the session user.
	 */
	public function createAndLink(string $register, string $schema, string $id): JSONResponse {
		return $this->poiCreated(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id));
	}//end createAndLink()

	/**
	 * Parse and validate the POI creation request parameters.
	 *
	 * Returns a JSONResponse with the appropriate error status on validation failure,
	 * or a tuple array `[name, lat, lng, category, comment]` on success.
	 *
	 * @return array{0: string, 1: float, 2: float, 3: string|null, 4: string|null}|JSONResponse
	 */
	private function parsePoiRequestParams(): array|JSONResponse {
		$name = (string)$this->request->getParam('name', '');
		if (trim($name) === '') {
			return new JSONResponse(['error' => 'name is required'], 400);
		}

		$latParam = $this->request->getParam('lat');
		$lngParam = $this->request->getParam('lng');
		if (self::isBlank(value: $latParam) === true || self::isBlank(value: $lngParam) === true) {
			return new JSONResponse(['error' => 'lat and lng are required'], 400);
		}

		return [$name, (float)$latParam, (float)$lngParam, $this->optionalParam(key: 'category'), $this->optionalParam(key: 'comment')];
	}//end parsePoiRequestParams()

	/**
	 * Whether a request parameter is missing or empty.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return bool
	 */
	private static function isBlank(mixed $value): bool {
		return $value === null || $value === '';
	}//end isBlank()

	/**
	 * An optional request parameter as a string, or null when it is absent.
	 *
	 * @param string $key The parameter name.
	 *
	 * @return string|null
	 */
	private function optionalParam(string $key): ?string {
		$value = $this->request->getParam($key);
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end optionalParam()

	/**
	 * Unlink a Maps POI.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 * @param string $favoriteId Favorite id (numeric).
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
	public function destroy(string $register, string $schema, string $id, string $favoriteId): JSONResponse {
		return $this->poiUnlinked(route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id), favoriteId: $favoriteId);
	}//end destroy()

	/**
	 * List the current user's Maps POIs (picker source).
	 *
	 * Query param: `search` — optional name substring.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped list: returns the current user's own Maps POIs; no caller-supplied object id.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function available(): JSONResponse {
		if ($this->mapLinkService->isMapsAvailable() === false) {
			return $this->appNotInstalled(appName: 'NC Maps');
		}

		$search = $this->request->getParam('search');
		if ($search !== null) {
			$search = (string)$search;
		}

		$pois = $this->mapLinkService->getAvailablePois($search);
		return new JSONResponse(['results' => $pois, 'total' => count($pois)]);
	}//end available()

	/**
	 * The Maps favorites linked to the routed object.
	 *
	 * @param ObjectLinkRoute $route The object the route names.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper of a link route action; the link REST contract is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	private function linkedPois(ObjectLinkRoute $route): JSONResponse {
		if ($this->mapLinkService->isMapsAvailable() === false) {
			return $this->appNotInstalled(appName: 'NC Maps');
		}

		return $this->listLinkedObject(
			route: $route,
			action: $this->resultsOf(fetch: fn (ObjectEntity $object): array => $this->mapLinkService->getLinkedPois($object->getUuid()))
		);
	}//end linkedPois()

	/**
	 * Link the favorite the request names to the routed object.
	 *
	 * @param ObjectLinkRoute $route The object the route names.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper of a link route action; the link REST contract is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	private function poiLinked(ObjectLinkRoute $route): JSONResponse {
		if ($this->mapLinkService->isMapsAvailable() === false) {
			return $this->appNotInstalled(appName: 'NC Maps');
		}

		return $this->onLinkedObject(route: $route, action: fn (ObjectEntity $object): JSONResponse => $this->linkPoiTo(object: $object));
	}//end poiLinked()

	/**
	 * Link the favorite the request names to a resolved object.
	 *
	 * @param ObjectEntity $object The resolved object.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper of a link route action; the link REST contract is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	private function linkPoiTo(ObjectEntity $object): JSONResponse {
		$favoriteId = (int)$this->request->getParam('favoriteId', 0);
		if ($favoriteId === 0) {
			return new JSONResponse(['error' => 'favoriteId is required'], 400);
		}

		$link = $this->mapLinkService->linkPoi(
			$this->linkTargetOf(object: $object),
			$favoriteId
		);

		return new JSONResponse($link->jsonSerialize(), 201);
	}//end linkPoiTo()

	/**
	 * Create the favorite the request describes and link it to the routed object.
	 *
	 * @param ObjectLinkRoute $route The object the route names.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper of a link route action; the link REST contract is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	private function poiCreated(ObjectLinkRoute $route): JSONResponse {
		if ($this->mapLinkService->isMapsAvailable() === false) {
			return $this->appNotInstalled(appName: 'NC Maps');
		}

		return $this->onLinkedObject(route: $route, action: fn (ObjectEntity $object): JSONResponse => $this->createPoiFor(object: $object));
	}//end poiCreated()

	/**
	 * Create the favorite the request describes and link it to a resolved object.
	 *
	 * @param ObjectEntity $object The resolved object.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper of a link route action; the link REST contract is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	private function createPoiFor(ObjectEntity $object): JSONResponse {
		$params = $this->parsePoiRequestParams();
		if ($params instanceof JSONResponse) {
			return $params;
		}

		[$name, $lat, $lng, $category, $comment] = $params;

		$link = $this->mapLinkService->createAndLinkPoi(
			target: $this->linkTargetOf(object: $object),
			poi: (new PoiDraft(name: $name))
				->locatedAt(lat: $lat, lng: $lng)
				->withNotes(category: $category, comment: $comment)
		);

		return new JSONResponse($link->jsonSerialize(), 201);
	}//end createPoiFor()

	/**
	 * Unlink a favorite from the routed object.
	 *
	 * @param ObjectLinkRoute $route      The object the route names.
	 * @param string          $favoriteId Favorite id (numeric).
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper of a link route action; the link REST contract is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	private function poiUnlinked(ObjectLinkRoute $route, string $favoriteId): JSONResponse {
		if ($this->mapLinkService->isMapsAvailable() === false) {
			return $this->appNotInstalled(appName: 'NC Maps');
		}

		return $this->onLinkedObject(
			route: $route,
			action: function (ObjectEntity $object) use ($favoriteId): JSONResponse {
				$this->mapLinkService->unlinkPoi($object->getUuid(), (int)$favoriteId);

				return new JSONResponse(['success' => true]);
			}
		);
	}//end poiUnlinked()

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
	 *
	 * @spec exclude Private helper: maps a service exception code to an HTTP status; the link REST contract is owned
	 *              by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1.
	 */
	protected function mapException(Exception $exception): JSONResponse {
		return LinkedSourceResponses::failure(exception: $exception, passThrough: [400, 401, 404, 409, 503]);
	}//end mapException()
}//end class
