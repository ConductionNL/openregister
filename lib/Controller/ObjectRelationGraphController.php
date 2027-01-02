<?php

/**
 * OpenRegister Object Relation Graph Controller
 *
 * The read routes over the bounded relation graph of an object: the graph,
 * the affected set, the tree along a schema's parent property and the graph
 * as a CSV export.
 *
 * Every route resolves its root through ObjectService with RBAC on and
 * answers 404 when the caller may not read it, then refuses a purpose the
 * caller did not name. An object uuid in the path is never taken as
 * permission to read it.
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

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ObjectRelationGraphServices;
use OCA\OpenRegister\Controller\Support\ObjectRelationsPurposeScope;
use OCA\OpenRegister\Controller\Support\ObjectRelationsRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Export\SpreadsheetCell;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Relation\AffectedSetQuery;
use OCA\OpenRegister\Service\Relation\AffectedSets;
use OCA\OpenRegister\Service\Relation\GraphExportOptions;
use OCA\OpenRegister\Service\Relation\ObjectTreeQuery;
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
 * ObjectRelationGraphController.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A REST surface over the graph walk, the tree walk,
 * the export verb and the object read and purpose check it authorises against.
 * @spec openspec/specs/referential-integrity/spec.md
 */
class ObjectRelationGraphController extends Controller {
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
	 * @param IRequest                    $request  HTTP request.
	 * @param ObjectRelationGraphServices $services The relation graph services.
	 */
	public function __construct(
		IRequest $request,
		ObjectRelationGraphServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->graphs = $services->graphs;
		$this->exportGate = $services->exportGate;
		$this->access = $services->access;
		$this->trees = $services->trees;
		$this->purposeScope = self::purposeScopeFor(services: $services);
		$this->params = new ObjectRelationsRequest(request: $request);
	}//end __construct()

	/**
	 * The purpose scope that refuses or narrows graph nodes outside the caller's purpose.
	 *
	 * @param ObjectRelationGraphServices $services The relation graph services.
	 *
	 * @return ObjectRelationsPurposeScope The purpose scope.
	 */
	private static function purposeScopeFor(ObjectRelationGraphServices $services): ObjectRelationsPurposeScope {
		return new ObjectRelationsPurposeScope(
			access: $services->access,
			purposeGuard: $services->purposeGuard,
			registerMapper: $services->registerMapper
		);

	}//end purposeScopeFor()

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
	 * @spec openspec/specs/referential-integrity/spec.md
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
	 * @spec openspec/specs/referential-integrity/spec.md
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
	 * @spec openspec/specs/referential-integrity/spec.md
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
}//end class
