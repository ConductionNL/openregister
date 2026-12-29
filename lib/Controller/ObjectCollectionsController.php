<?php

/**
 * OpenRegister ObjectCollectionsController
 *
 * GET /api/objects/{register}/{schema}/{id}/collections: the Nextcloud
 * collections an object belongs to and the members the reader may access
 * (platform-collaboration-resources, task 1.5). POST to it and DELETE
 * .../collections/{collectionId} add the object to a collection or take it
 * out, for a person who may update it, on the audit trail (task 1.4).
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
 * @spec openspec/specs/platform-collaboration-resources/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Closure;
use OCA\OpenRegister\Collaboration\ObjectMembership;
use OCA\OpenRegister\Controller\Support\ObjectCollectionsControllerServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use Throwable;

/**
 * Lists an object's collections for the signed-in reader, and changes them for one who may update it.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md
 */
class ObjectCollectionsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                            $request  The request.
	 * @param ObjectCollectionsControllerServices $services The object read path, the collections, the reader
	 *                                                      and the membership changes.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectCollectionsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The object's collections and the members the reader may access.
	 *
	 * The object is read first, as the reader, through the object read path: an
	 * object they may not read answers 404, like any unreadable object, and no
	 * collection is looked up for it.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id or uuid.
	 *
	 * @return JSONResponse `{results: [{id, name, members}]}`, 401 or 404.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: read() resolves the object through ObjectService::find with read RBAC + multitenancy,
	 *   404 otherwise; the collections are listed for that readable object and the session reader only.
	 */
	#[NoAdminRequired]
	public function index(string $register, string $schema, string $id): JSONResponse {
		$reader = $this->services->userSession->getUser();
		if ($reader === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$object = $this->read(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
		if ($object === null) {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['results' => $this->services->collections->forObject(object: $object, reader: $reader)]);
	}//end index()

	/**
	 * Add the object to a collection, for a person who may update it.
	 *
	 * The object is read as the caller first, so an object they may not read
	 * answers 404 like a missing one, before any right to update is asked.
	 *
	 * @param string $register     The register id or slug.
	 * @param string $schema       The schema id or slug.
	 * @param string $id           The object id or uuid.
	 * @param int    $collectionId The collection to add it to.
	 *
	 * @return JSONResponse The object's collections after the change, or 400, 401, 403 or 404.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
	 */
	#[NoAdminRequired]
	public function create(string $register, string $schema, string $id, int $collectionId = 0): JSONResponse {
		return $this->changed(
			checked: $this->checked(ref: new ObjectRef(register: $register, schema: $schema, id: $id), collectionId: $collectionId),
			change: fn (IUser $actor, ObjectEntity $object): string => $this->services->membership->add(
				object: $object,
				request: ['collectionId' => $collectionId, 'actor' => $actor]
			)
		);
	}//end create()

	/**
	 * Take the object out of a collection, for a person who may update it.
	 *
	 * @param string $register     The register id or slug.
	 * @param string $schema       The schema id or slug.
	 * @param string $id           The object id or uuid.
	 * @param int    $collectionId The collection to take it out of.
	 *
	 * @return JSONResponse The object's collections after the change, or 400, 401, 403 or 404.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
	 */
	#[NoAdminRequired]
	public function destroy(string $register, string $schema, string $id, int $collectionId): JSONResponse {
		return $this->changed(
			checked: $this->checked(ref: new ObjectRef(register: $register, schema: $schema, id: $id), collectionId: $collectionId),
			change: fn (IUser $actor, ObjectEntity $object): string => $this->services->membership->remove(
				object: $object,
				request: ['collectionId' => $collectionId, 'actor' => $actor]
			)
		);
	}//end destroy()

	/**
	 * Change the membership of a checked object and answer with its collections.
	 *
	 * @param JSONResponse|array{0: IUser, 1: ObjectEntity} $checked The actor and the object, or the refusal of the check.
	 * @param Closure(IUser, ObjectEntity): string          $change  Adds the object to the collection or removes it, and gives the outcome.
	 *
	 * @return JSONResponse The object's collections after the change, or the refusal.
	 */
	private function changed(JSONResponse|array $checked, Closure $change): JSONResponse {
		if ($checked instanceof JSONResponse) {
			return $checked;
		}

		[$actor, $object] = $checked;

		return $this->refusalFor(outcome: $change(actor: $actor, object: $object)) ?? new JSONResponse(
			['results' => $this->services->collections->forObject(object: $object, reader: $actor)]
		);
	}//end changed()

	/**
	 * The signed-in actor and the object, or the refusal: 401 without a session,
	 * 404 for an object the caller may not read, 400 without a collection.
	 *
	 * @param ObjectRef $ref          The register, schema and id of the object.
	 * @param int       $collectionId The collection.
	 *
	 * @return JSONResponse|array{0: IUser, 1: ObjectEntity}
	 */
	private function checked(ObjectRef $ref, int $collectionId): JSONResponse|array {
		$actor = $this->services->userSession->getUser();
		if ($actor === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$object = $this->read(ref: $ref);
		if ($object === null) {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		if ($collectionId <= 0) {
			return new JSONResponse(['message' => 'A collectionId is required'], Http::STATUS_BAD_REQUEST);
		}

		return [$actor, $object];
	}//end checked()

	/**
	 * The refusal for a membership change that did not happen, or null when it did.
	 *
	 * @param string $outcome One of the ObjectMembership outcome constants.
	 *
	 * @return JSONResponse|null
	 */
	private function refusalFor(string $outcome): ?JSONResponse {
		return match ($outcome) {
			ObjectMembership::NOT_JOINABLE => new JSONResponse(['message' => 'Objects of this schema do not join collections'], Http::STATUS_BAD_REQUEST),
			ObjectMembership::FORBIDDEN => new JSONResponse(
				['message' => 'Changing the collections of this object needs the right to update it'],
				Http::STATUS_FORBIDDEN
			),
			ObjectMembership::NO_COLLECTION => new JSONResponse(['message' => 'Collection not found'], Http::STATUS_NOT_FOUND),
			default => null,
		};
	}//end refusalFor()

	/**
	 * The object as the signed-in caller may read it, or null.
	 *
	 * @param ObjectRef $ref The register, schema and id of the object.
	 *
	 * @return ObjectEntity|null
	 */
	private function read(ObjectRef $ref): ?ObjectEntity {
		try {
			$object = $this->services->objects->find(
				id: $ref->id,
				options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema, render: false, audit: false),
				_rbac: true,
				_multitenancy: true
			);
		} catch (Throwable $e) {
			return null;
		}

		return $object;
	}//end read()
}//end class
