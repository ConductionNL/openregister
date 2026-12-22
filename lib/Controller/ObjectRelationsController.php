<?php

/**
 * OpenRegister Object Relations Controller
 *
 * The HTTP surface of the relation rows a schema property cannot hold, and of
 * the bounded relation graph.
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
use OCA\OpenRegister\Controller\Support\ObjectRelationsDeriver;
use OCA\OpenRegister\Controller\Support\ObjectRelationsPurposeScope;
use OCA\OpenRegister\Controller\Support\ObjectRelationsProvenance;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRecorder;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRequest;
use OCA\OpenRegister\Controller\Support\ObjectRelationsUpdateRight;
use OCA\OpenRegister\Controller\Support\RelationGraphDownload;
use OCA\OpenRegister\Controller\Support\ProseReference;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Relation\GraphExportOptions;
use OCA\OpenRegister\Service\Relation\AffectedSets;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCA\OpenRegister\Service\Relation\ObjectTreeServiceInterface;
use OCA\OpenRegister\Service\Relation\RelationGraphServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * ObjectRelationsController.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A REST surface over the
 * relation row store, the graph walk and the object read it authorises against.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One action per route of the relation
 * surface (rows, derive, graph, tree, export), each a short method that refuses first.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
class ObjectRelationsController extends Controller {
	/**
	 * The directions a tree walk may take, in the order a refusal names them.
	 *
	 * @var array<int, string>
	 */
	private const TREE_DIRECTIONS = [
		ObjectTreeServiceInterface::DIRECTION_DESCENDANTS,
		ObjectTreeServiceInterface::DIRECTION_ANCESTORS,
		ObjectTreeServiceInterface::DIRECTION_BOTH,
	];

	/**
	 * The relation row service.
	 *
	 * @var ObjectRelationServiceInterface
	 */
	private readonly ObjectRelationServiceInterface $relations;

	/**
	 * The bounded graph walk.
	 *
	 * @var RelationGraphServiceInterface
	 */
	private readonly RelationGraphServiceInterface $graphs;

	/**
	 * The export verb, checked before the graph leaves.
	 *
	 * @var ExportGuardInterface
	 */
	private readonly ExportGuardInterface $exportGate;

	/**
	 * Resolves an object under the caller's own RBAC.
	 *
	 * @var ObjectReadAccessInterface
	 */
	private readonly ObjectReadAccessInterface $access;

	/**
	 * Asks the object's update right before a relation row is written onto it or withdrawn from it.
	 *
	 * @var PermissionCheckInterface
	 */
	private readonly PermissionCheckInterface $permissions;

	/**
	 * The bounded walk along a schema's parent property.
	 *
	 * @var ObjectTreeServiceInterface
	 */
	private readonly ObjectTreeServiceInterface $trees;

	/**
	 * The doelbinding guard the object read runs, asked before a tree or a graph is answered.
	 *
	 * @var ObjectRelationsPurposeScope
	 */
	private readonly ObjectRelationsPurposeScope $purposeScope;

	/**
	 * The request parameters these routes read.
	 *
	 * @var ObjectRelationsRequest
	 */
	private readonly ObjectRelationsRequest $params;

	/**
	 * Writes and renders the relation rows.
	 *
	 * @var ObjectRelationsRecorder
	 */
	private readonly ObjectRelationsRecorder $recorder;

	/**
	 * Records provenance rows and answers the routes that write them.
	 *
	 * @var ObjectRelationsProvenance
	 */
	private readonly ObjectRelationsProvenance $provenance;

	/**
	 * Asks the update right an object's relation rows hang off.
	 *
	 * @var ObjectRelationsUpdateRight
	 */
	private readonly ObjectRelationsUpdateRight $updateRight;

	/**
	 * Builds the CSV download of a relation graph.
	 *
	 * @var RelationGraphDownload
	 */
	private readonly RelationGraphDownload $download;

	/**
	 * Creates a derived object and records its provenance.
	 *
	 * @var ObjectRelationsDeriver
	 */
	private readonly ObjectRelationsDeriver $deriver;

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
		$this->graphs = $services->graph->graphs;
		$this->exportGate = $services->graph->exportGate;
		$this->access = $services->guards->access;
		$this->permissions = $services->guards->permissions;
		$this->trees = $services->guards->trees;
		$this->purposeScope = new ObjectRelationsPurposeScope(
			access: $services->guards->access,
			purposeGuard: $services->guards->purposeGuard,
			registerMapper: $services->mappers->registerMapper
		);
		$this->updateRight = new ObjectRelationsUpdateRight(access: $this->access, permissions: $this->permissions);
		$this->params = new ObjectRelationsRequest(request: $request);
		$this->recorder = new ObjectRelationsRecorder(relations: $this->relations, params: $this->params);
		$this->provenance = new ObjectRelationsProvenance(relations: $this->relations, recorder: $this->recorder);
		$this->download = new RelationGraphDownload();
		$this->deriver = new ObjectRelationsDeriver(graph: $services->graph, params: $this->params);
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

		return $this->recorder->addExternalLink(object: $object, url: (string)$this->request->getParam('url', ''));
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

		return $this->provenance->proseAnswer(reference: new ProseReference(source: $source, far: $named, anchor: $anchor));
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
		if ($this->recorder->ownsRelation(objectUuid: (string)$object->getUuid(), relationId: $relationId) === false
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
			return new JSONResponse(
				data: ['error' => 'A derived object needs an "object" body to start from'],
				statusCode: 422
			);
		}

		$derivation = new ObjectDerivation(source: $source, register: (string)$ref->register, schema: (string)$ref->schema);

		return $this->provenance->derivedAnswer(
			derivation: $derivation,
			derived: $this->deriver->derive(derivation: $derivation, data: $data)
		);
	}//end deriveFor()

	/**
	 * What an object is linked to, within a bounded depth.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 *
	 * @return JSONResponse The graph.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: readableWithinPurpose() answers 404 unless the caller can read the root (ObjectService, read RBAC +
	 *   multitenancy) and refuses a purpose the caller did not name; RelationGraphService loads every node through
	 *   MagicObjectFinderInterface::find with RBAC on, and purposeScope->narrow drops out-of-purpose nodes.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function graph(string $register, string $schema, string $id): JSONResponse {
		return $this->graphFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end graph()

	/**
	 * What an object is linked to, within a bounded depth: the body of graph() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function graphFor(ObjectRef $ref): JSONResponse {
		$object = $this->readableWithinPurpose(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return new JSONResponse(data: $this->graphWithinPurpose(object: $object));
	}//end graphFor()

	/**
	 * Who else is affected by an object: the objects and parties its relations reach.
	 *
	 * `types` and `prune` name relation types (comma-separated or repeated);
	 * `partySchemas` names the schemas whose objects are parties. An empty
	 * `types` is refused with 400, because it reads as both "none" and "all".
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 *
	 * @return JSONResponse The affected set.
	 *
	 * @spec openspec/changes/archive/2026-12-05-relations-that-travel-and-what-they-expose/specs/referential-integrity/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: readableWithinPurpose() answers 404 unless the caller can read the root (ObjectService, read RBAC +
	 *   multitenancy) and refuses a purpose the caller did not name; the sets are derived from the same RBAC-loaded, purpose-narrowed graph.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function affected(string $register, string $schema, string $id): JSONResponse {
		return $this->affectedFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end affected()

	/**
	 * Who else is affected by an object: the objects and parties its relations reach: the body of affected() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function affectedFor(ObjectRef $ref): JSONResponse {
		$object = $this->readableWithinPurpose(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		try {
			$query = $this->params->affectedQuery();
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		}

		return new JSONResponse(data: AffectedSets::deriver()->derive(graph: $this->graphWithinPurpose(object: $object), query: $query));
	}//end affectedFor()

	/**
	 * The object a graph or tree route answers for, or the refusal.
	 *
	 * The read check comes first, so a purpose refusal never confirms an
	 * object the caller may not see.
	 *
	 * @param ObjectRef $ref The object as the route names it.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the 404 or purpose refusal.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function readableWithinPurpose(ObjectRef $ref): ObjectEntity|JSONResponse {
		$object = $this->readableObject(ref: $ref);
		if ($object === null) {
			return $this->access->notReadable();
		}

		return ($this->purposeScope->refusalFor(object: $object) ?? $object);
	}//end readableWithinPurpose()

	/**
	 * The bounded graph from an object, without the nodes whose purpose the caller did not name.
	 *
	 * @param ObjectEntity $object The root, already read under the caller's RBAC.
	 *
	 * @return array<string, mixed> The graph.
	 *
	 * @spec openspec/changes/archive/2026-12-05-relations-that-travel-and-what-they-expose/specs/referential-integrity/spec.md
	 */
	private function graphWithinPurpose(ObjectEntity $object): array {
		return $this->purposeScope->narrow(
			graph: $this->graphs->graph(
				rootUuid: (string)$object->getUuid(),
				options: new GraphExportOptions(depth: $this->params->depth(), language: $this->params->language())
			)
		);
	}//end graphWithinPurpose()

	/**
	 * The ancestors and descendants of an object along its schema's parent property.
	 *
	 * Query: `direction` (descendants, ancestors or both; default descendants),
	 * `depth` (default the schema's declared bound) and `fields` (comma-separated
	 * properties copied onto each node). Every node passes the caller's RBAC.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 *
	 * @return JSONResponse The tree.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: readableWithinPurpose() answers 404 unless the caller can read the root (ObjectService, read RBAC +
	 *   multitenancy); ObjectTreeService::tree applies the caller's read access to every node (_rbac true by default).
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function tree(string $register, string $schema, string $id): JSONResponse {
		return $this->treeFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end tree()

	/**
	 * The ancestors and descendants of an object along its schema's parent property: the body of tree() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function treeFor(ObjectRef $ref): JSONResponse {
		$object = $this->readableWithinPurpose(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		$direction = (string)$this->request->getParam('direction', ObjectTreeServiceInterface::DIRECTION_DESCENDANTS);
		if (in_array($direction, self::TREE_DIRECTIONS, true) === false) {
			return new JSONResponse(
				data: ['error' => 'direction must be one of: '.implode(', ', self::TREE_DIRECTIONS)],
				statusCode: 400
			);
		}

		return new JSONResponse(
			data: $this->trees->tree(query: $this->params->treeQuery(root: $object, direction: $direction))
		);
	}//end treeFor()

	/**
	 * The same graph, as rows a spreadsheet opens.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 *
	 * @return DataDownloadResponse|JSONResponse The export, or the refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 *
	 * @no-admin-idor-exempt Guarded in-body: readableWithinPurpose() answers 404 unless the caller can read the root (ObjectService, read RBAC +
	 *   multitenancy), then the export gate refuses a caller without the export right on the schema; the CSV is the
	 *   RBAC-loaded, purpose-narrowed graph.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function exportGraph(string $register, string $schema, string $id): DataDownloadResponse|JSONResponse {
		return $this->exportGraphFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end exportGraph()

	/**
	 * The same graph, as rows a spreadsheet opens: the body of exportGraph() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 */
	private function exportGraphFor(ObjectRef $ref): DataDownloadResponse|JSONResponse {
		$object = $this->readableWithinPurpose(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		// REQ-EXP-001: a relation graph as a CSV is the object's data leaving
		// the instance, so it is an export and is checked against the export
		// verb, not against the read the caller already passed above. A
		// principal holding read without export meets the same refusal here as
		// on every other export path.
		$refusal = $this->exportGate->refusalFor(
			schema: $this->access->schemaOf(object: $object),
			profile: 'relation-graph',
			registerId: $this->access->registerIdOf(object: $object)
		);

		return ($refusal ?? $this->download->of(
			object: $object,
			rows: $this->graphs->rowsOf(graph: $this->graphWithinPurpose(object: $object))
		));
	}//end exportGraphFor()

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
