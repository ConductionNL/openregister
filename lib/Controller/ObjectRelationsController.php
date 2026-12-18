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
use OCA\OpenRegister\Service\Export\SpreadsheetCell;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\DerivedLineage;
use OCA\OpenRegister\Controller\Support\ObjectDerivation;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Controller\Support\ObjectRelationsControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectRelationsPurposeScope;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRequest;
use OCA\OpenRegister\Controller\Support\ProseReference;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Relation\GraphExportOptions;
use OCA\OpenRegister\Service\Relation\Derivation;
use OCA\OpenRegister\Service\Relation\AffectedSetQuery;
use OCA\OpenRegister\Service\Relation\AffectedSets;
use OCA\OpenRegister\Service\Relation\ExternalLink;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCA\OpenRegister\Service\Relation\ObjectTreeQuery;
use OCA\OpenRegister\Service\Relation\ObjectTreeServiceInterface;
use OCA\OpenRegister\Service\Relation\ParentInheritance;
use OCA\OpenRegister\Service\Relation\ProseMention;
use OCA\OpenRegister\Service\Relation\ProvenanceLink;
use OCA\OpenRegister\Service\Relation\RelationEndpoint;
use OCA\OpenRegister\Service\Relation\RelationGraphServiceInterface;
use OCA\OpenRegister\Service\Relation\RelationTypeResolverInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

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
	 * Reads and writes objects, with RBAC.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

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
		$this->objectService = $services->graph->objectService;
		$this->exportGate = $services->graph->exportGate;
		$this->access = $services->guards->access;
		$this->permissions = $services->guards->permissions;
		$this->trees = $services->guards->trees;
		$this->purposeScope = self::purposeScopeOf(services: $services);
		$this->params = new ObjectRelationsRequest(request: $request);
	}//end __construct()

	/**
	 * The doelbinding scope over the guards and the register lookup the services bundle.
	 *
	 * @param ObjectRelationsControllerServices $services The object relations controller services.
	 *
	 * @return ObjectRelationsPurposeScope The scope.
	 */
	private static function purposeScopeOf(ObjectRelationsControllerServices $services): ObjectRelationsPurposeScope {
		return new ObjectRelationsPurposeScope(
			access: $services->guards->access,
			purposeGuard: $services->guards->purposeGuard,
			registerMapper: $services->mappers->registerMapper
		);
	}//end purposeScopeOf()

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

		return $this->addExternalLink(object: $object);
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

		if ($this->mayUpdate(object: $object) === false) {
			return $this->notChangeable();
		}

		return $object;
	}//end changeableObject()

	/**
	 * Add an external address to an object.
	 *
	 * @param ObjectEntity $object The object the link hangs off.
	 *
	 * @return JSONResponse The row, or the refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function addExternalLink(ObjectEntity $object): JSONResponse {
		try {
			$row = $this->externalLink(object: $object);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 422);
		}

		return new JSONResponse(data: $this->renderOutgoing(row: $row), statusCode: 201);
	}//end addExternalLink()

	/**
	 * Write the external address the request names onto an object.
	 *
	 * @param ObjectEntity $object The object the link hangs off.
	 *
	 * @return ObjectRelation The row.
	 *
	 * @throws InvalidArgumentException When the store refuses the address.
	 */
	private function externalLink(ObjectEntity $object): ObjectRelation {
		return $this->relations->addExternalLink(
			source: $this->endpoint(object: $object),
			link: new ExternalLink(
				url: (string)$this->request->getParam('url', ''),
				title: $this->params->stringParam(name: 'title'),
				relationType: $this->params->stringParam(name: 'type'),
				label: $this->params->stringParam(name: 'label')
			)
		);
	}//end externalLink()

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

		return $this->proseAnswer(rendered: $this->recordProse(reference: new ProseReference(source: $source, far: $named, anchor: $anchor)));
	}//end addProseReference()

	/**
	 * Write the rows of one prose reference and render them.
	 *
	 * @param ProseReference $reference The two ends, the far one already read under the caller's RBAC, and the anchor.
	 *
	 * @return array<int, array<string, mixed>> The rendered rows written; none when the mention was already there.
	 */
	private function recordProse(ProseReference $reference): array {
		$rows = $this->relations->recordProseReference(
			mention: new ProseMention(
				source: $this->endpoint(object: $reference->source),
				target: $this->endpoint(object: $reference->far),
				anchor: $reference->anchor,
				relationType: $this->params->stringParam(name: 'type')
			)
		);

		$rendered = [];
		foreach ($rows as $row) {
			$rendered[] = $this->renderOutgoing(row: $row);
		}

		return $rendered;
	}//end recordProse()

	/**
	 * One end of a relation row: the object, in its register and schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return RelationEndpoint The end.
	 */
	private function endpoint(ObjectEntity $object): RelationEndpoint {
		return new RelationEndpoint(
			uuid: (string)$object->getUuid(),
			register: $this->params->idOf(reference: $object->getRegister()),
			schema: $this->params->idOf(reference: $object->getSchema())
		);
	}//end endpoint()

	/**
	 * The answer to a recorded prose reference.
	 *
	 * @param array<int, array<string, mixed>> $rendered The rendered rows written.
	 *
	 * @return JSONResponse 201 with the rows, or 200 when nothing was written.
	 */
	private function proseAnswer(array $rendered): JSONResponse {
		// 200 rather than 201 when the mention was already there: saving the
		// same text twice writes nothing, and answering 201 would tell the
		// caller a row was created when none was.
		$status = 201;
		if ($rendered === []) {
			$status = 200;
		}

		return new JSONResponse(
			data: ['results' => $rendered, 'total' => count($rendered)],
			statusCode: $status
		);
	}//end proseAnswer()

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
		if ($this->ownsRelation(objectUuid: (string)$object->getUuid(), relationId: $relationId) === false
			|| $this->relations->remove(uuid: $relationId) === false
		) {
			return new JSONResponse(data: ['error' => 'No such relation on this object'], statusCode: 404);
		}

		return new JSONResponse(data: ['removed' => $relationId]);
	}//end removeLinkFor()

	/**
	 * Whether a relation row is one of an object's own.
	 *
	 * @param string $objectUuid The object's uuid.
	 * @param string $relationId The row's uuid.
	 *
	 * @return bool True when the object carries the row.
	 */
	private function ownsRelation(string $objectUuid, string $relationId): bool {
		foreach ($this->relations->relationsFor(objectUuid: $objectUuid) as $row) {
			if (($row['uuid'] ?? null) === $relationId) {
				return true;
			}
		}

		return false;
	}//end ownsRelation()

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
			return self::noObjectBody();
		}

		return $this->deriveFrom(
			derivation: new ObjectDerivation(source: $source, register: (string)$ref->register, schema: (string)$ref->schema),
			data: $data
		);
	}//end deriveFor()

	/**
	 * The 422 for a derive without an `object` body.
	 *
	 * @return JSONResponse
	 */
	private static function noObjectBody(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'A derived object needs an "object" body to start from'],
			statusCode: 422
		);
	}//end noObjectBody()

	/**
	 * Create the derived object and record where it came from.
	 *
	 * @param ObjectDerivation     $derivation The object it comes out of, already read under the caller's RBAC, and where the new one goes.
	 * @param array<string, mixed> $data       The body the new object starts from.
	 *
	 * @return JSONResponse The created object and the relation row, or the refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function deriveFrom(ObjectDerivation $derivation, array $data): JSONResponse {
		$source      = $derivation->source;
		$inheritance = $this->inheritance(source: $source, data: $data);
		$created     = $this->saveDerived(data: $inheritance['applied']['data'], derivation: $derivation);
		if ($created instanceof JSONResponse) {
			return $created;
		}

		$row = $this->recordProvenance(
			lineage: new DerivedLineage(source: $source, created: $created, inherited: $inheritance['applied']['inherited']),
			link: $inheritance['link']
		);

		return $this->derivedAnswer(created: $created, row: $row);
	}//end deriveFrom()

	/**
	 * The source's declared link and the data with what it passes down applied.
	 *
	 * @param ObjectEntity         $source The object the new one comes out of.
	 * @param array<string, mixed> $data   The body the new object starts from.
	 *
	 * @return array{link: array, applied: array}
	 */
	private function inheritance(ObjectEntity $source, array $data): array {
		$link    = $this->declaredLink(source: $source);
		$applied = $this->relations->inherit(
			inheritance: new ParentInheritance(parent: $source, childData: $data, inherits: $link['inherits'])
		);

		return ['link' => $link, 'applied' => $applied];
	}//end inheritance()

	/**
	 * The answer to a derive: the created object and its provenance row.
	 *
	 * @param ObjectEntity   $created The created object.
	 * @param ObjectRelation $row     The provenance row.
	 *
	 * @return JSONResponse The 201 answer.
	 */
	private function derivedAnswer(ObjectEntity $created, ObjectRelation $row): JSONResponse {
		return new JSONResponse(
			data: [
				'object' => $created->jsonSerialize(),
				'relation' => $this->renderOutgoing(row: $row),
			],
			statusCode: 201
		);
	}//end derivedAnswer()

	/**
	 * The link a derive asks for: its entry, its type and what the type inherits.
	 *
	 * The inheritance a relation type declares is read off the SOURCE object's
	 * schema, because that is where the property naming the link lives. The
	 * declared type applies only when the request names none.
	 *
	 * @param ObjectEntity $source The object the derive starts from.
	 *
	 * @return array{entry: ?string, type: ?string, inherits: array} The link.
	 */
	private function declaredLink(ObjectEntity $source): array {
		$link = ['entry' => $this->params->stringParam(name: 'entry'), 'type' => $this->params->stringParam(name: 'type'), 'inherits' => []];
		$descriptor = $this->declaration(source: $source);
		if ($descriptor === null) {
			return $link;
		}

		$link['inherits'] = ($descriptor['inherits'] ?? []);
		if ($link['type'] === null) {
			$link['type'] = ($descriptor['type'] ?? null);
		}

		return $link;
	}//end declaredLink()

	/**
	 * The declaration of the property the request names on the source's schema, or null.
	 *
	 * @param ObjectEntity $source The object the derive starts from.
	 *
	 * @return array<string, mixed>|null The descriptor, or null when no property is named or none is declared.
	 */
	private function declaration(ObjectEntity $source): ?array {
		$property = $this->params->stringParam(name: 'property');
		if ($property === null) {
			return null;
		}

		return $this->relations->declarationFor(
			schemaId: $this->params->idOf(reference: $source->getSchema()),
			property: $property,
			language: $this->params->language()
		);
	}//end declaration()

	/**
	 * Save the derived object.
	 *
	 * @param array<string, mixed> $data       The object's data, with what it inherited.
	 * @param ObjectDerivation     $derivation The register and schema the new object goes into.
	 *
	 * @return ObjectEntity|JSONResponse The created object, or the 422 when the save refuses it.
	 */
	private function saveDerived(array $data, ObjectDerivation $derivation): ObjectEntity|JSONResponse {
		try {
			return $this->objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $derivation->register, schema: $derivation->schema)
				)
			);
		} catch (\Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 422);
		}
	}//end saveDerived()

	/**
	 * Record where a newly created object came from: one row, not two.
	 *
	 * A derive that inherited something is a derivation; one that only names
	 * where it came from is a split. Both carry the entry, because a
	 * derivation and a split are the same act seen twice and a sub-case
	 * started from a timeline entry is both. Writing the split row and then
	 * mutating it into a derivation was two writes for one act, and left
	 * recordDerived() with no caller at all: a write capability nobody
	 * reaches is a capability nobody can exercise, which is the shape
	 * gate-orphaned-write-capability exists to catch.
	 *
	 * @param DerivedLineage       $lineage The object it came out of, the new object and what that inherited.
	 * @param array<string, mixed> $link    The link: the entry it came out of and the vocabulary key naming it.
	 *
	 * @return ObjectRelation The provenance row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function recordProvenance(DerivedLineage $lineage, array $link): ObjectRelation {
		$provenance = new ProvenanceLink(entry: $link['entry'], relationType: $link['type']);
		if ($lineage->inherited !== []) {
			return $this->relations->recordDerived(
				derivation: new Derivation(parent: $lineage->source, child: $lineage->created, link: $provenance, inherited: $lineage->inherited)
			);
		}

		return $this->relations->recordSplit(source: $lineage->source, created: $lineage->created, link: $provenance);
	}//end recordProvenance()

	/**
	 * One relation row as the API answers it, seen from the object it hangs off.
	 *
	 * @param ObjectRelation $row The row.
	 *
	 * @return array<string, mixed> The rendered row.
	 */
	private function renderOutgoing(ObjectRelation $row): array {
		return $this->relations->render(
			row: $row,
			direction: RelationTypeResolverInterface::DIRECTION_OUTGOING,
			language: $this->params->language()
		);
	}//end renderOutgoing()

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
			$query = $this->affectedQuery();
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		}

		return new JSONResponse(data: AffectedSets::deriver()->derive(graph: $this->graphWithinPurpose(object: $object), query: $query));
	}//end affectedFor()

	/**
	 * The affected-set query the request asks for.
	 *
	 * @return AffectedSetQuery The query.
	 *
	 * @throws InvalidArgumentException When `types` is present but empty.
	 *
	 * @spec openspec/changes/archive/2026-12-05-relations-that-travel-and-what-they-expose/specs/referential-integrity/spec.md
	 */
	private function affectedQuery(): AffectedSetQuery {
		$query = new AffectedSetQuery(types: $this->params->listParam(name: 'types'), prune: ($this->params->listParam(name: 'prune') ?? []));

		return $query->withPartySchemas(schemas: ($this->params->listParam(name: 'partySchemas') ?? []));
	}//end affectedQuery()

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

		return new JSONResponse(data: $this->treeOf(object: $object, direction: $direction));
	}//end treeFor()

	/**
	 * The tree walk from an object, at the depth and with the fields the request asks for.
	 *
	 * @param ObjectEntity $object    The root, already read under the caller's RBAC.
	 * @param string       $direction The direction of the walk.
	 *
	 * @return array<string, mixed> The tree.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function treeOf(ObjectEntity $object, string $direction): array {
		return $this->trees->tree(
			query: new ObjectTreeQuery(
				root: $object,
				direction: $direction,
				depth: $this->params->optionalDepth(),
				fields: $this->params->csvParam(name: 'fields')
			)
		);
	}//end treeOf()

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

		return ($refusal ?? $this->graphDownload(object: $object));
	}//end exportGraphFor()

	/**
	 * The graph from an object as a CSV download.
	 *
	 * The CSV carries the titles and uuids of every node, so it is narrowed by
	 * the same doelbinding rule as the graph answer before its rows are written.
	 *
	 * @param ObjectEntity $object The root, already read under the caller's RBAC and export right.
	 *
	 * @return DataDownloadResponse The export.
	 */
	private function graphDownload(ObjectEntity $object): DataDownloadResponse {
		$csv = $this->csvOf(rows: $this->graphs->rowsOf(graph: $this->graphWithinPurpose(object: $object)));

		return new DataDownloadResponse(
			data: $csv,
			filename: 'relation-graph-'.(string)$object->getUuid().'.csv',
			contentType: 'text/csv'
		);
	}//end graphDownload()

	/**
	 * Rows as CSV text.
	 *
	 * @param iterable<array<int, mixed>> $rows The rows.
	 *
	 * @return string The CSV.
	 */
	private function csvOf(iterable $rows): string {
		$handle = fopen('php://temp', 'r+');
		foreach ($rows as $row) {
			fputcsv($handle, SpreadsheetCell::csvRow(row: $row), escape: '');
		}

		rewind($handle);
		$csv = (string)stream_get_contents($handle);
		fclose($handle);

		return $csv;
	}//end csvOf()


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

	/**
	 * Whether the caller holds the update right on an object they can already read.
	 *
	 * Reading an object is not enough to change what hangs off it: a relation
	 * row written onto it, or a prose reference withdrawn from it, is a change
	 * to that object. A schema that does not resolve refuses.
	 *
	 * @param ObjectEntity $object The object, already read under the caller's RBAC.
	 *
	 * @return bool True when the caller may update it.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function mayUpdate(ObjectEntity $object): bool {
		$schema = $this->access->schemaOf(object: $object);
		if ($schema === null) {
			return false;
		}

		return $this->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'update'))
				->askedBy(userId: null, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		);
	}//end mayUpdate()

	/**
	 * The answer to a caller who can read the object but may not change it.
	 *
	 * 403, not 404: the caller can already see the object, so the refusal
	 * confirms nothing they do not know.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function notChangeable(): JSONResponse {
		return new JSONResponse(data: ['error' => 'You may not change this object.'], statusCode: 403);
	}//end notChangeable()
}//end class
