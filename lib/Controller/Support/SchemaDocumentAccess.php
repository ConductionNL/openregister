<?php

/**
 * OpenRegister Schema Document Access
 *
 * Who may read a schema's published documents (its JSON-LD context, its SHACL
 * shapes) and how those documents are cached: an anonymous caller sees only
 * published schemas, a signed-in caller sees every schema of the register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolvers;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IUserSession;

/**
 * Visibility, ETag and Cache-Control of the documents served per schema.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class SchemaDocumentAccess {
	/**
	 * Constructor.
	 *
	 * @param SchemaCatalogInterface   $catalog     The register and schema mappers.
	 * @param IUserSession             $userSession Tells a signed-in caller from an anonymous one.
	 * @param PermissionCheckInterface $permissions Answers whether a schema is readable anonymously.
	 */
	public function __construct(
		private readonly SchemaCatalogInterface $catalog,
		private readonly IUserSession $userSession,
		private readonly PermissionCheckInterface $permissions,
	) {
	}//end __construct()

	/**
	 * The register a URL names, or null when it does not exist.
	 *
	 * @param string $register The register slug or identifier.
	 *
	 * @return Register|null The register.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function register(string $register): ?Register {
		try {
			return $this->catalog->registers()->find($register);
		} catch (\Exception $e) {
			return null;
		}
	}//end register()

	/**
	 * The schema a register holds and the caller may see, or the 404 to answer instead.
	 *
	 * The schema ref resolves among the schemas the register carries, never
	 * instance-wide, so a register's URL never describes another app's schema.
	 *
	 * @param Register $register The register named in the URL.
	 * @param string   $schema   The schema id, uuid or slug named in the URL.
	 *
	 * @return Schema|DataResponse The schema, or a 404 response.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegisterScopedSchemaResolvers is the resolver factory.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function visibleSchemaWithin(Register $register, string $schema): Schema|DataResponse {
		try {
			$schemaEntity = (RegisterScopedSchemaResolvers::over(
				registerMapper: $this->catalog->registers(),
				schemaMapper: $this->catalog->schemas()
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
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function loadSchemas(Register $register): array {
		$schemas = [];
		foreach ($register->getSchemas() as $schemaId) {
			try {
				$schemas[] = $this->catalog->schemas()->find($schemaId);
			} catch (\Throwable $e) {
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
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function visibleSchemas(array $schemas): array {
		if ($this->isAnonymous() === false) {
			return $schemas;
		}

		return array_values(array_filter($schemas, fn (Schema $schema): bool => $this->isPublished(schema: $schema)));
	}//end visibleSchemas()

	/**
	 * Whether no user is signed in.
	 *
	 * @return bool True for an anonymous caller.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function isAnonymous(): bool {
		return $this->userSession->getUser() === null;
	}//end isAnonymous()

	/**
	 * A weak ETag from the register and schema `updated` timestamps, so a
	 * conditional GET can short-circuit when nothing changed.
	 *
	 * @param Register      $register The register.
	 * @param array<mixed>  $schemas  The schemas covered by the document; anything else is skipped.
	 *
	 * @return string The ETag value (quoted).
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function etag(Register $register, array $schemas): string {
		$parts = [self::updatedStamp(updated: $register->getUpdated())];
		foreach ($schemas as $schema) {
			if (($schema instanceof Schema) === false) {
				continue;
			}

			$parts[] = ((string) $schema->getId()).'-'.self::updatedStamp(updated: $schema->getUpdated());
		}

		return '"'.hash(algo: 'xxh128', data: implode(':', $parts)).'"';
	}//end etag()

	/**
	 * The ETag of one variant of a document, such as one format of it.
	 *
	 * @param string $etag    The document's ETag (quoted).
	 * @param string $variant What else the variant depends on, such as a media type.
	 *
	 * @return string The variant's ETag value (quoted).
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function variantEtag(string $etag, string $variant): string {
		return '"'.hash(algo: 'xxh128', data: trim($etag, '"').':'.$variant).'"';
	}//end variantEtag()

	/**
	 * The Cache-Control of a schema document: public for an anonymous caller,
	 * else private, because a signed-in caller may see unpublished schemas.
	 *
	 * @return string The Cache-Control value.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function cacheControl(): string {
		if ($this->isAnonymous() === false) {
			return 'private, max-age=3600';
		}

		return 'public, max-age=3600';
	}//end cacheControl()

	/**
	 * Whether a request's If-None-Match matches the document's ETag.
	 *
	 * @param string $ifNoneMatch The request header, empty when absent.
	 * @param string $etag        The ETag value.
	 *
	 * @return bool True when the caller's copy is current.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function matches(string $ifNoneMatch, string $etag): bool {
		return $ifNoneMatch !== '' && trim($ifNoneMatch) === $etag;
	}//end matches()

	/**
	 * The 304 for a caller whose If-None-Match matches the document's ETag.
	 *
	 * @param string $etag         The ETag value.
	 * @param string $cacheControl The Cache-Control value.
	 *
	 * @return DataResponse The 304 response.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function notModified(string $etag, string $cacheControl): DataResponse {
		$notModified = new DataResponse([], Http::STATUS_NOT_MODIFIED);
		$notModified->addHeader('ETag', $etag);
		$notModified->addHeader('Cache-Control', $cacheControl);
		return $notModified;
	}//end notModified()

	/**
	 * Whether the caller holds the read right on the schema; a check that fails refuses.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when the schema may be read.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function mayRead(Schema $schema): bool {
		return $this->isPublished(schema: $schema);
	}//end mayRead()

	/**
	 * Whether an anonymous caller may read the schema's objects; a check that fails refuses.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when the schema is published.
	 */
	private function isPublished(Schema $schema): bool {
		try {
			return $this->permissions->hasPermission(ask: new PermissionAsk(schema: $schema, action: 'read'));
		} catch (\Throwable $e) {
			return false;
		}
	}//end isPublished()

	/**
	 * An update moment as epoch seconds, or '0' for one never updated.
	 *
	 * @param \DateTimeInterface|null $updated The moment.
	 *
	 * @return string The stamp.
	 */
	private static function updatedStamp(?\DateTimeInterface $updated): string {
		if ($updated !== null) {
			return $updated->format('U');
		}

		return '0';
	}//end updatedStamp()
}//end class
