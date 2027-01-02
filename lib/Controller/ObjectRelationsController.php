<?php

/**
 * OpenRegister Object Relations Controller
 *
 * The HTTP surface of the relation rows a schema property cannot hold. The
 * read routes over the bounded relation graph are ObjectRelationGraphController.
 *
 * Reading and writing a relation row is reading and writing the object it
 * hangs off, so every route resolves that object through ObjectService with
 * RBAC on and answers 404 when the caller may not read it. An object uuid in
 * the path is never taken as permission to act on it.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ObjectDerivation;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Controller\Support\ObjectRelationsControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRecordings;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRequest;
use OCA\OpenRegister\Controller\Support\ObjectRelationsUpdateRight;
use OCA\OpenRegister\Controller\Support\ProseReference;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * ObjectRelationsController.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A REST surface over the
 * relation row store and the object read it authorises against.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One action per route of the relation
 * row surface (rows, references, derive), each a short method that refuses first.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
class ObjectRelationsController extends Controller {
	/**
	 * The relation row service.
	 *
	 * @var ObjectRelationServiceInterface
	 */
	private readonly ObjectRelationServiceInterface $relations;

	/**
	 * Resolves an object under the caller's own RBAC.
	 *
	 * @var ObjectReadAccessInterface
	 */
	private readonly ObjectReadAccessInterface $access;

	/**
	 * The request parameters these routes read.
	 *
	 * @var ObjectRelationsRequest
	 */
	private readonly ObjectRelationsRequest $params;

	/**
	 * Writes and renders the relation rows.
	 *
	 * @var ObjectRelationsRecordings
	 */
	private readonly ObjectRelationsRecordings $recordings;

	/**
	 * Asks the update right an object's relation rows hang off.
	 *
	 * @var ObjectRelationsUpdateRight
	 */
	private readonly ObjectRelationsUpdateRight $updateRight;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param ObjectRelationsControllerServices $services The object relations controller services.
	 */
	public function __construct(
		IRequest $request,
		ObjectRelationsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->relations = $services->graph->relations;
		$this->access = $services->guards->access;
		$this->updateRight = new ObjectRelationsUpdateRight(access: $this->access, permissions: $services->guards->permissions);
		$this->params = new ObjectRelationsRequest(request: $request);
		$this->recordings = new ObjectRelationsRecordings(graph: $services->graph, params: $this->params);
	}//end __construct()

	/**
	 * The stored relation rows on an object, in both directions.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 *
	 * @return JSONResponse The rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: readableObject() answers 404 unless the caller can read the object (ObjectService, read RBAC +
	 *   multitenancy); the listing is that readable object's own relation rows.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->indexFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * The stored relation rows on an object, in both directions: the body of index() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function indexFor(ObjectRef $ref): JSONResponse {
		$object = $this->readableObject(ref: $ref);
		if ($object === null) {
			return $this->access->notReadable();
		}

		$rows = $this->relations->relationsFor(
			objectUuid: (string)$object->getUuid(),
			language: $this->params->language()
		);

		return new JSONResponse(data: ['results' => $rows, 'total' => count($rows)]);
	}//end indexFor()

	/**
	 * Add a relation row to an object: an external address, or a reference
	 * somebody wrote in prose.
	 *
	 * A body with a `url` names an address outside the product. A body with a
	 * `target` and an `anchor` names another object, and writes the row on both
	 * sides so the mention is a link from either end.
	 *
	 * The prose branch is the seam the timeline change writes through in
	 * process. It is on the API too, deliberately: a service with no reachable
	 * caller is a capability nobody can exercise and nobody can test, which is
	 * indistinguishable from one that was never built.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 *
	 * @return JSONResponse The row or rows, or the refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: readableObject() answers 404 unless the caller can read the object (ObjectService, read RBAC +
	 *   multitenancy), mayUpdate() answers 403 unless they also hold its update right (a row hangs off the object), and a prose
	 *   reference's far object must be readable to the caller too.
	 */
	#[NoAdminRequired]
	public function addLink(string $register, string $schema, string $id): JSONResponse {
		return $this->addLinkFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end addLink()

	/**
	 * Add a relation row to an object: an external address, or a reference: the body of addLink() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function addLinkFor(ObjectRef $ref): JSONResponse {
		$object = $this->changeableObject(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		$target = $this->params->stringParam(name: 'target');
		if ($target !== null) {
			return $this->addProseReference(
				source: $object,
				far: new ObjectLinkRoute(register: (string)$ref->register, schema: (string)$ref->schema, id: $target)
			);
		}

		return $this->recordings->addExternalLink(object: $object, url: (string)$this->request->getParam('url', ''));
	}//end addLinkFor()

	/**
	 * The object the route names when the caller may read and change it, else the refusal.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return ObjectEntity|JSONResponse
	 */
	private function changeableObject(ObjectRef $ref): ObjectEntity|JSONResponse {
		$object = $this->readableObject(ref: $ref);
		if ($object === null) {
			return $this->access->notReadable();
		}

		if ($this->updateRight->allows(object: $object) === false) {
			return new JSONResponse(data: ['error' => 'You may not change this object.'], statusCode: 403);
		}

		return $object;
	}//end changeableObject()

	/**
	 * Record a reference written in prose, on both sides.
	 *
	 * The target has to be readable by this caller too. A mention writes a row
	 * on the far object, and writing onto an object somebody may not see would
	 * let a reference leak the existence of one they may.
	 *
	 * The anchor, what identifies the text so it can be withdrawn, is read
	 * off the request here.
	 *
	 * @param ObjectEntity    $source The object the text belongs to.
	 * @param ObjectLinkRoute $far    The object the text names, in the route's register and schema.
	 *
	 * @return JSONResponse The rows, or the refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function addProseReference(ObjectEntity $source, ObjectLinkRoute $far): JSONResponse {
		$anchor = $this->params->stringParam(name: 'anchor');
		if ($anchor === null) {
			return new JSONResponse(
				data: ['error' => 'A reference recorded from text needs an "anchor", or nothing can withdraw it'],
				statusCode: 422
			);
		}

		$named = $this->access->readable(register: $far->register, schema: $far->schema, id: $far->id);
		if ($named === null) {
			return $this->access->notReadable();
		}

		return $this->recordings->proseAnswer(reference: new ProseReference(source: $source, far: $named, anchor: $anchor));
	}//end addProseReference()

	/**
	 * Withdraw every relation row one piece of text wrote, on both sides.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object the text belongs to.
	 * @param string $anchor The anchor.
	 *
	 * @return JSONResponse How many rows went.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: readableObject() answers 404 unless the caller can read the object (ObjectService, read RBAC +
	 *   multitenancy), and mayUpdate() answers 403 unless they also hold its update right: withdrawing the text's references
	 *   changes the object, whoever wrote the text.
	 */
	#[NoAdminRequired]
	public function removeReferences(string $register, string $schema, string $id, string $anchor): JSONResponse {
		return $this->removeReferencesFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id), anchor: $anchor);
	}//end removeReferences()

	/**
	 * Withdraw every relation row one piece of text wrote, on both sides: the body of removeReferences() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 * @param string $anchor The anchor.
	 *
	 * @return JSONResponse
	 */
	private function removeReferencesFor(ObjectRef $ref, string $anchor): JSONResponse {
		$object = $this->changeableObject(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return new JSONResponse(
			data: [
				'removed' => $this->relations->withdrawProseReferences(
					sourceUuid: (string)$object->getUuid(),
					anchor: $anchor
				),
			]
		);
	}//end removeReferencesFor()

	/**
	 * Remove one stored relation row.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 * @param string $relationId The row's uuid.
	 *
	 * @return JSONResponse The outcome.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[NoAdminRequired]
	public function removeLink(string $register, string $schema, string $id, string $relationId): JSONResponse {
		return $this->removeLinkFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id), relationId: $relationId);
	}//end removeLink()

	/**
	 * Remove one stored relation row: the body of removeLink() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 * @param string $relationId The row's uuid.
	 *
	 * @return JSONResponse
	 */
	private function removeLinkFor(ObjectRef $ref, string $relationId): JSONResponse {
		$object = $this->readableObject(ref: $ref);
		if ($object === null) {
			return $this->access->notReadable();
		}

		// A row uuid is not a capability. Without the ownership check the route
		// would delete any row on any object for anybody who could read one
		// object, which is the shape of every IDOR that ever shipped.
		if ($this->recordings->ownsRelation(objectUuid: (string)$object->getUuid(), relationId: $relationId) === false
			|| $this->relations->remove(uuid: $relationId) === false
		) {
			return new JSONResponse(data: ['error' => 'No such relation on this object'], statusCode: 404);
		}

		return new JSONResponse(data: ['removed' => $relationId]);
	}//end removeLinkFor()

	/**
	 * Create a new object out of this one, keeping the provenance.
	 *
	 * The entry is what makes this a split rather than a copy: one melding
	 * that turns out to be two zaken is routine, and the second zaak with no
	 * trail back is a record nobody can account for.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The source object's uuid.
	 *
	 * @return JSONResponse The created object and the relation row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: readableObject() answers 404 unless the caller can read the object (ObjectService, read RBAC +
	 *   multitenancy), and the derived child is written by ObjectService::saveObject under the caller's create RBAC; it only
	 *   inherits values from that readable parent.
	 */
	#[NoAdminRequired]
	public function derive(string $register, string $schema, string $id): JSONResponse {
		return $this->deriveFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end derive()

	/**
	 * Create a new object out of this one, keeping the provenance: the body of derive() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function deriveFor(ObjectRef $ref): JSONResponse {
		$source = $this->readableObject(ref: $ref);
		if ($source === null) {
			return $this->access->notReadable();
		}

		$data = $this->request->getParam('object');
		if (is_array($data) === false) {
			return new JSONResponse(data: ['error' => 'A derived object needs an "object" body to start from'], statusCode: 422);
		}

		return $this->recordings->derive(
			derivation: new ObjectDerivation(source: $source, register: (string)$ref->register, schema: (string)$ref->schema),
			data: $data
		);
	}//end deriveFor()

	/**
	 * The object a route names, read under the caller's RBAC, or null when the caller may not read it.
	 *
	 * @param ObjectRef $ref The object as the route names it.
	 *
	 * @return ObjectEntity|null The object, or null.
	 */
	private function readableObject(ObjectRef $ref): ?ObjectEntity {
		return $this->access->readable(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id);
	}//end readableObject()
}//end class
