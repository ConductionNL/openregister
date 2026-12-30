<?php

/**
 * OpenRegister Contexts Controller
 *
 * Read-only endpoints that serve dereferenceable JSON-LD `@context` documents
 * for registers and schemas. These are the URLs object serializations reference
 * in their `@context`. Context documents contain structure only (terms, IRIs,
 * coercions) — never object data. An anonymous caller is served only the
 * schemas it may read: a register's context covers its published schemas,
 * and a register or schema with none is not found.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ContextsControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaDocumentAccess;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ShapesGraphAdvertisingControllerInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * Serves JSON-LD context documents.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
class ContextsController extends Controller implements ShapesGraphAdvertisingControllerInterface {
	/**
	 * Who may read which schema document, and how it is cached.
	 *
	 * @var SchemaDocumentAccess
	 */
	private readonly SchemaDocumentAccess $access;

	/**
	 * Constructor.
	 *
	 * @param IRequest                      $request        The current request.
	 * @param ContextsControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		private readonly ContextsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->access = new SchemaDocumentAccess(
			catalog: $services->catalog,
			userSession: $services->userSession,
			permissions: $services->permissions
		);
	}//end __construct()

	/**
	 * Return the register-wide JSON-LD context document.
	 *
	 * @param string $register The register slug or identifier.
	 *
	 * @return DataResponse The `{"@context": {...}}` document, or 404/304.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function register(string $register): DataResponse {
		$registerEntity = $this->access->register(register: $register);
		if ($registerEntity === null) {
			return new DataResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND);
		}

		$schemas = $this->access->visibleSchemas(schemas: $this->access->loadSchemas(register: $registerEntity));
		if ($schemas === [] && $this->access->isAnonymous() === true) {
			return new DataResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND);
		}

		$contextMap = $this->services->contextService->buildRegisterContext(register: $registerEntity, schemas: $schemas);
		$etag = $this->access->etag(register: $registerEntity, schemas: $schemas);

		return $this->contextResponse(document: ['@context' => $contextMap], etag: $etag);
	}//end register()

	/**
	 * Return a per-schema JSON-LD context document.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 *
	 * @return DataResponse The `{"@context": {...}}` document, or 404/304.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function schema(string $register, string $schema): DataResponse {
		$registerEntity = $this->access->register(register: $register);
		if ($registerEntity === null) {
			return new DataResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND);
		}

		$schemaEntity = $this->access->visibleSchemaWithin(register: $registerEntity, schema: $schema);
		if ($schemaEntity instanceof DataResponse) {
			return $schemaEntity;
		}

		$contextMap = $this->services->contextService->buildSchemaContext(register: $registerEntity, schema: $schemaEntity);
		$etag = $this->access->etag(register: $registerEntity, schemas: [$schemaEntity]);

		return $this->contextResponse(document: ['@context' => $contextMap], etag: $etag);
	}//end schema()

	/**
	 * Build a JSON-LD context DataResponse with ETag/Cache-Control headers,
	 * honouring a matching `If-None-Match` with a 304. A signed-in caller may
	 * see unpublished schemas, so its response is never cached as public.
	 *
	 * @param array<string, mixed> $document The `{"@context": {...}}` document.
	 * @param string $etag The ETag value.
	 *
	 * @return DataResponse The response (200 or 304), with JSON-LD headers.
	 */
	private function contextResponse(array $document, string $etag): DataResponse {
		$cacheControl = $this->access->cacheControl();
		if (SchemaDocumentAccess::matches(ifNoneMatch: $this->request->getHeader('If-None-Match'), etag: $etag) === true) {
			return SchemaDocumentAccess::notModified(etag: $etag, cacheControl: $cacheControl);
		}

		$response = new DataResponse($document);
		$response->addHeader('Content-Type', 'application/ld+json');
		$response->addHeader('ETag', $etag);
		$response->addHeader('Cache-Control', $cacheControl);
		return $response;
	}//end contextResponse()

	/**
	 * The actions whose successful answers link to the schema's SHACL shapes.
	 *
	 * @return list<string> The action names.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	#[\Override]
	public function shapesGraphActions(): array {
		return ['schema'];
	}//end shapesGraphActions()
}//end class
