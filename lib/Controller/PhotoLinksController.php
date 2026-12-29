<?php

/**
 * PhotoLinksController — Tier-2 REST controller for NC Photos album
 * links.
 *
 * Surface:
 *
 *   - GET    /api/objects/{r}/{s}/{id}/photos             — list linked albums
 *   - POST   /api/objects/{r}/{s}/{id}/photos             — link existing album `{albumId}`
 *   - POST   /api/objects/{r}/{s}/{id}/photos/new         — create + link album `{name}`
 *   - DELETE /api/objects/{r}/{s}/{id}/photos/{albumId}   — unlink album
 *   - GET    /api/integrations/photos/available?search=   — picker source
 *
 * NC Photos albums are user-scoped, so (unlike Flow) there is no admin
 * gate — the active session's user owns the albums it can link/create.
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
use OCA\OpenRegister\Controller\Support\PhotoLinksControllerServices;
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Support\LinkedSourceActions;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Photos\AlbumPhotoRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Tier-2 Photos links controller.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class PhotoLinksController extends Controller {
	use ObjectLinkActionsTrait;

	/**
	 * OR object resolver.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request  HTTP request.
	 * @param PhotoLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		private readonly PhotoLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->objectService = $services->objectService;
	}//end __construct()

	/**
	 * List linked Photos albums for an object.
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
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject resolves the object through ObjectService under read RBAC +
	 *   multitenancy and answers 404 when the caller cannot read it; the listing is that readable object's own link rows.
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->indexForObject(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * index() for the object the route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function indexForObject(ObjectRef $ref): JSONResponse {
		return $this->whenPhotosInstalled(
			answer: fn (): JSONResponse => $this->listLinkedObject(
				route: new ObjectLinkRoute(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id),
				action: $this->resultsOf(fetch: fn (ObjectEntity $object): array => $this->services->photoLinkService->getLinkedAlbums($object->getUuid()))
			)
		);
	}//end indexForObject()

	/**
	 * The EXIF of one photo in an album linked to an object, read on first view and cached.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema   Schema slug or id.
	 * @param string $id       Object id.
	 * @param string $albumId  The linked album.
	 * @param string $fileId   The photo's file id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); AlbumPhotoFile answers only for an album linked to that object that holds the file.
	 */
	public function exif(string $register, string $schema, string $id, string $albumId, string $fileId): JSONResponse {
		return $this->whenPhotosInstalled(
			answer: fn (): JSONResponse => $this->listLinkedObject(
				route: new ObjectLinkRoute(register: $register, schema: $schema, id: $id),
				action: fn (ObjectEntity $object): JSONResponse => $this->exifOf(object: $object, albumId: (int) $albumId, fileId: (int) $fileId)
			)
		);
	}//end exif()

	/**
	 * exif() for an object the caller can read.
	 *
	 * @param ObjectEntity $object  The object.
	 * @param int          $albumId The linked album.
	 * @param int          $fileId  The photo's file id.
	 *
	 * @return JSONResponse
	 */
	private function exifOf(ObjectEntity $object, int $albumId, int $fileId): JSONResponse {
		$photoFiles = $this->services->photoFiles;
		$exifCache  = $this->services->exifCache;
		if ($photoFiles === null || $exifCache === null) {
			return new JSONResponse(data: ['error' => 'Photo EXIF is not available'], statusCode: 503);
		}

		$file = $photoFiles->find(objectUuid: (string) $object->getUuid(), ref: new AlbumPhotoRef(albumId: $albumId, fileId: $fileId));
		if ($file === null) {
			return new JSONResponse(data: ['error' => 'Photo not found'], statusCode: 404);
		}

		return new JSONResponse(
			data: ['fileId' => $fileId, 'exif' => $exifCache->exifOf(file: $file), 'gpsStripped' => $exifCache->stripsGps()]
		);
	}//end exifOf()

	/**
	 * Link an existing Photos album.
	 *
	 * Body: `{ albumId: int }`.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); PhotoLinkService::linkAlbum links only an album whose getUserId() is the caller (#15200).
	 */
	public function link(string $register, string $schema, string $id): JSONResponse {
		return $this->linkForObject(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end link()

	/**
	 * link() for the object the route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function linkForObject(ObjectRef $ref): JSONResponse {
		return $this->whenPhotosInstalled(
			answer: fn (): JSONResponse => $this->onLinkedObject(
				route: new ObjectLinkRoute(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id),
				action: (new LinkedSourceActions(request: $this->request))->linkById(
					param: 'albumId',
					link: fn (ObjectEntity $object, int $albumId) => $this->services->photoLinkService->linkAlbum($this->linkTargetOf(object: $object), $albumId)
				)
			)
		);
	}//end linkForObject()

	/**
	 * Create a new Photos album and link it.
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
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the album is created in Photos as the session user.
	 */
	public function createAndLink(string $register, string $schema, string $id): JSONResponse {
		return $this->createAndLinkForObject(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end createAndLink()

	/**
	 * createAndLink() for the object the route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function createAndLinkForObject(ObjectRef $ref): JSONResponse {
		return $this->whenPhotosInstalled(
			answer: fn (): JSONResponse => $this->onLinkedObject(
				route: new ObjectLinkRoute(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id),
				action: $this->namedLinkOf(create: $this->services->photoLinkService->createAndLinkAlbum(...))
			)
		);
	}//end createAndLinkForObject()

	/**
	 * Unlink a Photos album.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 * @param string $albumId Album id (numeric).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the delete is scoped to that object's uuid (ObjectKeyLinkTrait::deleteObjectLinks).
	 */
	public function destroy(string $register, string $schema, string $id, string $albumId): JSONResponse {
		return $this->destroyForObject(ref: new ObjectRef(register: $register, schema: $schema, id: $id), albumId: $albumId);
	}//end destroy()

	/**
	 * destroy() for the object the route names.
	 *
	 * @param ObjectRef $ref     The object the route names.
	 * @param string    $albumId Album id (numeric).
	 *
	 * @return JSONResponse
	 */
	private function destroyForObject(ObjectRef $ref, string $albumId): JSONResponse {
		return $this->whenPhotosInstalled(
			answer: fn (): JSONResponse => $this->onLinkedObject(
				route: new ObjectLinkRoute(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id),
				action: (new LinkedSourceActions(request: $this->request))->unlink(
					unlink: fn (string $uuid) => $this->services->photoLinkService->unlinkAlbum($uuid, (int)$albumId)
				)
			)
		);
	}//end destroyForObject()

	/**
	 * List the current user's Photos albums (picker source).
	 *
	 * Query param: `search` — optional name substring.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped list: returns the current user's own Photos albums; no caller-supplied object id.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function available(): JSONResponse {
		return $this->whenPhotosInstalled(
			answer: fn (): JSONResponse => LinkedSourceResponses::listed(
				items: $this->services->photoLinkService->getAvailableAlbums((new LinkedSourceActions(request: $this->request))->search())
			)
		);
	}//end available()

	/**
	 * Run the answer when the Photos app is installed; 501 otherwise.
	 *
	 * @param callable(): JSONResponse $answer Returns the response.
	 *
	 * @return JSONResponse The answer, or 501.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function whenPhotosInstalled(callable $answer): JSONResponse {
		if ($this->services->photoLinkService->isPhotosAvailable() === false) {
			return $this->appNotInstalled(appName: 'NC Photos');
		}

		return $answer();
	}//end whenPhotosInstalled()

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
