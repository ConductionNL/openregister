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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolverInterface;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolvers;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;

/**
 * Serves JSON-LD context documents.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
class ContextsController extends Controller {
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
		try {
			$registerEntity = $this->services->catalog->registers()->find($register);
		} catch (\Exception $e) {
			return new DataResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND);
		}

		$schemas = $this->visibleSchemas(schemas: $this->loadSchemas(register: $registerEntity));
		if ($schemas === [] && $this->isAnonymous() === true) {
			return new DataResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND);
		}

		$contextMap = $this->services->contextService->buildRegisterContext(register: $registerEntity, schemas: $schemas);
		$etag = $this->buildEtag(register: $registerEntity, schemas: $schemas);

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
		try {
			$registerEntity = $this->services->catalog->registers()->find($register);
		} catch (\Exception $e) {
			return new DataResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND);
		}

		$schemaEntity = $this->visibleSchemaWithin(register: $registerEntity, schema: $schema);
		if ($schemaEntity instanceof DataResponse) {
			return $schemaEntity;
		}

		$contextMap = $this->services->contextService->buildSchemaContext(register: $registerEntity, schema: $schemaEntity);
		$etag = $this->buildEtag(register: $registerEntity, schemas: [$schemaEntity]);

		return $this->contextResponse(document: ['@context' => $contextMap], etag: $etag);
	}//end schema()

	/**
	 * The schema a register holds and the caller may see, or the 404 to answer instead.
	 *
	 * REGISTER-SCOPED. The two refs used to be resolved INDEPENDENTLY, so the
	 * `{register}` segment named a register whose context document then
	 * described a schema from somewhere else entirely — a JSON-LD `@context`
	 * is a published contract, and publishing another app's term definitions
	 * under this register's URL is a durable, cacheable wrong answer.
	 *
	 * The sibling {@see loadSchemas()} was already scoped: it walks
	 * `$register->getSchemas()`. This is the same boundary, applied to the
	 * single-schema variant.
	 *
	 * @param Register $register The register named in the URL.
	 * @param string   $schema   The schema id, uuid or slug named in the URL.
	 *
	 * @return Schema|DataResponse The schema, or a 404 response.
	 */
	private function visibleSchemaWithin(Register $register, string $schema): Schema|DataResponse {
		try {
			$schemaEntity = (RegisterScopedSchemaResolvers::over(
				registerMapper: $this->services->catalog->registers(),
				schemaMapper: $this->services->catalog->schemas()
			))->resolveSchemaWithin(register: $register, schemaRef: $schema);
		} catch (\Exception $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		if ($this->visibleSchemas(schemas: [$schemaEntity]) === []) {
			return new DataResponse(['error' => 'Schema not found'], Http::STATUS_NOT_FOUND);
		}

		return $schemaEntity;
	}//end visibleSchemaWithin()

	/**
	 * Load the schema entities belonging to a register, skipping any that fail
	 * to resolve (a stale id in register.schemas must not 500 the document).
	 *
	 * @param Register $register The register.
	 *
	 * @return array<Schema> The resolvable schema entities.
	 */
	private function loadSchemas(Register $register): array {
		$schemas = [];
		foreach ($register->getSchemas() as $schemaId) {
			try {
				$schemas[] = $this->services->catalog->schemas()->find($schemaId);
			} catch (\Throwable $e) {
				// Skip unresolvable schema references; the context document
				// covers the schemas that actually exist.
				continue;
			}
		}

		return $schemas;
	}//end loadSchemas()

	/**
	 * The schemas this caller may see: all of them when signed in, else only
	 * the published ones (readable anonymously).
	 *
	 * @param array<Schema> $schemas The schemas.
	 *
	 * @return array<Schema> The visible schemas.
	 */
	private function visibleSchemas(array $schemas): array {
		if ($this->isAnonymous() === false) {
			return $schemas;
		}

		return array_values(array_filter($schemas, fn (Schema $schema): bool => $this->isPublished(schema: $schema)));
	}//end visibleSchemas()

	/**
	 * Whether an anonymous caller may read the schema's objects; a check that fails refuses.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when the schema is published.
	 */
	private function isPublished(Schema $schema): bool {
		try {
			return $this->services->permissions->hasPermission(ask: new PermissionAsk(schema: $schema, action: 'read'));
		} catch (\Throwable $e) {
			return false;
		}
	}//end isPublished()

	/**
	 * Whether no user is signed in.
	 *
	 * @return bool True for an anonymous caller.
	 */
	private function isAnonymous(): bool {
		return $this->services->userSession->getUser() === null;
	}//end isAnonymous()

	/**
	 * Build a weak ETag from the register/schema `updated` timestamps so a
	 * conditional GET can short-circuit when nothing changed.
	 *
	 * @param Register $register The register.
	 * @param array<Schema> $schemas The schemas covered by the document.
	 *
	 * @return string The ETag value (quoted).
	 */
	private function buildEtag(Register $register, array $schemas): string {
		$parts = [self::updatedStamp(updated: $register->getUpdated())];

		foreach ($schemas as $schema) {
			if (($schema instanceof Schema) === false) {
				continue;
			}

			$parts[] = ((string)$schema->getId()) . '-' . self::updatedStamp(updated: $schema->getUpdated());
		}

		return '"' . hash(algo: 'xxh128', data: implode(':', $parts)) . '"';
	}//end buildEtag()

	/**
	 * An update moment as epoch seconds, or '0' for one never updated.
	 *
	 * @param \DateTimeInterface|null $updated The moment
	 *
	 * @return string The stamp
	 */
	private static function updatedStamp(?\DateTimeInterface $updated): string {
		if ($updated !== null) {
			return $updated->format('U');
		}

		return '0';
	}//end updatedStamp()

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
		$cacheControl = $this->cacheControl();
		$ifNoneMatch  = $this->request->getHeader('If-None-Match');
		if ($ifNoneMatch !== '' && trim($ifNoneMatch) === $etag) {
			return self::notModified(etag: $etag, cacheControl: $cacheControl);
		}

		$response = new DataResponse($document);
		$response->addHeader('Content-Type', 'application/ld+json');
		$response->addHeader('ETag', $etag);
		$response->addHeader('Cache-Control', $cacheControl);
		return $response;
	}//end contextResponse()

	/**
	 * The Cache-Control of a context document: public for an anonymous caller, else private,
	 * because a signed-in caller may see unpublished schemas.
	 *
	 * @return string The Cache-Control value.
	 */
	private function cacheControl(): string {
		if ($this->isAnonymous() === false) {
			return 'private, max-age=3600';
		}

		return 'public, max-age=3600';
	}//end cacheControl()

	/**
	 * The 304 for a caller whose If-None-Match matches the document's ETag.
	 *
	 * @param string $etag         The ETag value.
	 * @param string $cacheControl The Cache-Control value.
	 *
	 * @return DataResponse The 304 response.
	 */
	private static function notModified(string $etag, string $cacheControl): DataResponse {
		$notModified = new DataResponse([], Http::STATUS_NOT_MODIFIED);
		$notModified->addHeader('ETag', $etag);
		$notModified->addHeader('Cache-Control', $cacheControl);
		return $notModified;
	}//end notModified()
}//end class
