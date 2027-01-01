<?php

/**
 * The EXIF of a photo in an album linked to an object.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\PhotoExifControllerServices;
use OCA\OpenRegister\Controller\Trait\ResolvesLinkedObjectTrait;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Photos\PhotoRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the cached EXIF of one photo in an album linked to an object the caller can read.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
class PhotoExifController extends Controller {
	use ResolvesLinkedObjectTrait;

	/**
	 * The object resolver the trait reads.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  HTTP request.
	 * @param PhotoExifControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		private readonly PhotoExifControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->objectService = $services->links->objectService;
	}//end __construct()

	/**
	 * The EXIF of the photo the route names: register, schema and object id, album id and file id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 *
	 * @no-admin-idor-exempt resolveLinkedObject reads the object through ObjectService under read RBAC + multitenancy and
	 *   answers 404 when the caller cannot read it; AlbumPhotoFile answers only for an album linked to that object that holds the file.
	 */
	public function exif(): JSONResponse {
		$object = $this->readableObject();
		if ($object instanceof JSONResponse) {
			return $object;
		}

		$ref = new PhotoRef(albumId: (int) $this->request->getParam('albumId'), fileId: (int) $this->request->getParam('fileId'));

		return $this->exifOf(object: $object, ref: $ref);
	}//end exif()

	/**
	 * The photos in the album the route names, when that album is linked to an object the caller can read.
	 *
	 * Answers `{ results: [{ fileId, name, mimetype, previewUrl }] }` in the album's order.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 *
	 * @no-admin-idor-exempt resolveLinkedObject reads the object through ObjectService under read RBAC + multitenancy and
	 *   answers 404 when the caller cannot read it; AlbumPhotoFile lists only an album linked to that object.
	 */
	public function files(): JSONResponse {
		$object = $this->readableObject();
		if ($object instanceof JSONResponse) {
			return $object;
		}

		$photos = $this->services->reach->photoFiles->listIn(
			objectUuid: (string) $object->getUuid(),
			albumId: (int) $this->request->getParam('albumId')
		);
		if ($photos === null) {
			return new JSONResponse(data: ['error' => 'Album not found'], statusCode: 404);
		}

		return new JSONResponse(data: ['results' => $photos]);
	}//end files()

	/**
	 * The object the route names when the caller can read it, else the 501 or 404 answer.
	 *
	 * @return ObjectEntity|JSONResponse
	 */
	private function readableObject(): ObjectEntity|JSONResponse {
		if ($this->services->links->photoLinkService->isPhotosAvailable() === false) {
			return new JSONResponse(data: ['error' => 'NC Photos app is not installed', 'code' => 'APP_NOT_AVAILABLE'], statusCode: 501);
		}

		try {
			$object = $this->resolveLinkedObject(ref: $this->routeObject());
		} catch (DoesNotExistException) {
			$object = null;
		}

		if ($object === null) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		return $object;
	}//end readableObject()

	/**
	 * The object the route names.
	 *
	 * @return ObjectRef
	 */
	private function routeObject(): ObjectRef {
		return new ObjectRef(
			register: (string) $this->request->getParam('register'),
			schema: (string) $this->request->getParam('schema'),
			id: (string) $this->request->getParam('id')
		);
	}//end routeObject()

	/**
	 * The photo's EXIF, or 404 when the photo is not in an album linked to the object.
	 *
	 * @param ObjectEntity $object The object the caller can read.
	 * @param PhotoRef     $ref    The album and the photo's file id.
	 *
	 * @return JSONResponse
	 */
	private function exifOf(ObjectEntity $object, PhotoRef $ref): JSONResponse {
		$reach = $this->services->reach;
		$file  = $reach->photoFiles->find(objectUuid: (string) $object->getUuid(), ref: $ref);
		if ($file === null) {
			return new JSONResponse(data: ['error' => 'Photo not found'], statusCode: 404);
		}

		return new JSONResponse(
			data: ['fileId' => $ref->fileId, 'exif' => $reach->exifCache->exifOf(file: $file), 'gpsStripped' => $reach->exifCache->stripsGps()]
		);
	}//end exifOf()
}//end class
