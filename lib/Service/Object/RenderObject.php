<?php

/**
 * OpenRegister RenderObject Handler
 *
 * Handler class responsible for transforming objects into their presentational format.
 * This handler provides methods for:
 * - Converting objects to their JSON representation
 * - Handling property extensions and nested objects
 * - Managing depth control for nested rendering
 * - Applying field filtering and selection
 * - Formatting object properties for display
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRenderingInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedPass;
use Adbar\Dot;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\MagicMapper\MagicAccessPredicateInterface;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Formats\UuidFormat;
use OCA\OpenRegister\Service\Calculation\CalculationPayload;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationCompletenessBatchInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationRowStatusBatchInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectUnreadMarkerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWatchMarkersInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RunnableActionsInterface;
use OCA\OpenRegister\Service\FieldDecryptionScope;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Service\Registry\RegistrySubscriptionService;
use OCA\OpenRegister\Service\Relation\LinkExposure;
use OCA\OpenRegister\Service\Relation\RelationTypeResolver;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealMasker;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\RevealMaskRun;
use Symfony\Component\Uid\Uuid;
use WeakMap;

/**
 * Handler class for rendering objects in the OpenRegister application.
 *
 * This handler is responsible for transforming objects into their presentational format,
 * including handling of extensions, depth control, and field filtering.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Objects
 * @author    Conduction b.v. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/OpenCatalogi/OpenRegister
 * @version   GIT: <git_id>
 * @copyright 2024 Conduction b.v.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Rendering requires comprehensive transformation methods
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex rendering logic with multiple output formats
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Rendering requires multiple mapper and service dependencies
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.LongVariable)
 */
class RenderObject implements RenderObjectInterface, ObjectRenderingInterface {

	/**
	 * Cache of registers indexed by ID
	 *
	 * @var array<int|string, Register|null>
	 */
	private array $registersCache = [];

	/**
	 * Cache of schemas indexed by ID; null remembers an id that resolved to no schema
	 *
	 * @var array<int|string, Schema|null>
	 */
	private array $schemasCache = [];

	/**
	 * Cache of objects indexed by ID or UUID
	 *
	 * @var array<int|string, ObjectEntity>
	 */
	private array $objectsCache = [];

	/**
	 * Memos that live for one page render: file ids, file objects and tags, extended
	 * renderings, translation completeness, watcher and unread uuids. A fresh memo
	 * replaces it when the page render ends. Read it through memo().
	 *
	 * @var RenderPageMemo|null
	 */
	private ?RenderPageMemo $pageMemo = null;

	/**
	 * The relation vocabulary reader, created on first use.
	 *
	 * Held rather than constructed per call because it memoises a schema's
	 * descriptors, and a page render asks the same schema the same question
	 * once per row. Not injected: it is a pure resolver with no dependencies,
	 * and threading it through this constructor would touch every caller and
	 * every test that builds one.
	 *
	 * @var RelationTypeResolver|null
	 */
	private ?RelationTypeResolver $relationTypes = null;

	/**
	 * The link exposure rule, created on first use.
	 *
	 * @var LinkExposure|null
	 */
	private ?LinkExposure $linkExposure = null;

	/**
	 * The inverse relation batch loader, created on first use.
	 *
	 * @var InverseRelationPreload|null
	 */
	private ?InverseRelationPreload $inversePreload = null;

	/**
	 * The inverse property filler, created on first use.
	 *
	 * @var InverseRelationRender|null
	 */
	private ?InverseRelationRender $inverseRender = null;

	/**
	 * The lookups inverse relation rendering shares, created on first use.
	 *
	 * @var InverseRenderSupport|null
	 */
	private ?InverseRenderSupport $inverseSupport = null;

	/**
	 * The read rule of the current render, built on first use.
	 *
	 * @var ExtendTargetReads|null
	 */
	private ?ExtendTargetReads $extendTargetReads = null;

	/**
	 * The entities that went through a render, so `@self.objects` can tell them from loaded ones.
	 *
	 * @var WeakMap<ObjectEntity, true>|null
	 */
	private ?WeakMap $renderedEntities = null;

	/**
	 * The explicit-reveal masker, resolved on first use.
	 *
	 * @var ExplicitRevealMasker|null
	 */
	private ?ExplicitRevealMasker $revealMasker = null;

	/**
	 * Constructor for RenderObject handler.
	 *
	 * @param RenderStores        $stores              Where stored registers, schemas, objects and files are read.
	 * @param RenderEnrichers     $enrichers           Translations and derived values added to the stored data.
	 * @param RenderRuntime       $runtime             The logger, request, lazy container and read extensions.
	 * @param PropertyRbacHandler $propertyRbacHandler Property-level RBAC handler (the access guard stays direct).
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-authorized-reads-are-decrypted-unauthorized-reads-never-see-ciphertext
	 */
	public function __construct(
		private readonly RenderStores $stores,
		private readonly RenderEnrichers $enrichers,
		private readonly RenderRuntime $runtime,
		private readonly PropertyRbacHandler $propertyRbacHandler,
	) {
	}//end __construct()

	/**
	 * The memo of the page render in progress, created on first use.
	 *
	 * @return RenderPageMemo
	 */
	private function memo(): RenderPageMemo {
		$this->pageMemo ??= new RenderPageMemo();
		return $this->pageMemo;
	}//end memo()

	/**
	 * Get a register from cache or database
	 *
	 * Like getSchema(), the lookup skips the organisation filter: the rows being
	 * rendered already passed the caller's access checks, and a register whose
	 * organisation is not the caller's (or no longer exists) otherwise missed on
	 * every row, logging an error each time and rendering without its languages
	 * (openregister#976). A miss is remembered for the rest of the render.
	 *
	 * @param int|string $id The register ID
	 *
	 * @return Register|null The register or null if not found
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function getRegister(int|string $id): ?Register {
		// Return from cache if available, a remembered miss included.
		if (array_key_exists($id, $this->registersCache) === true) {
			return $this->registersCache[$id];
		}

		try {
			$register = $this->stores->mappers->catalog->registers()->find($id, _multitenancy: false);
			$this->registersCache[$id] = $register;
			return $register;
		} catch (\Exception $e) {
			$this->registersCache[$id] = null;
			return null;
		}
	}//end getRegister()

	/**
	 * Get a schema from cache or database
	 *
	 * A miss is remembered as well as a hit, until clearCache(). The render asks
	 * for the schema a property's `$ref` names once per row and per extended
	 * property (sourceRefTarget()), and a `$ref` that names no schema (a
	 * `#/components/schemas/<slug>` path, a removed schema) otherwise ran the
	 * identifier lookups again for every row of the page.
	 *
	 * @param int|string $id The schema ID
	 *
	 * @return Schema|null The schema or null if not found
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-render-resolves-each-schema-reference-once
	 */
	private function getSchema(int|string $id): ?Schema {
		// Return from cache if available, a remembered miss included.
		if (array_key_exists($id, $this->schemasCache) === true) {
			return $this->schemasCache[$id];
		}

		try {
			// Bypass multi-tenancy for internal schema resolution — schemas must always
			// be accessible when resolving references, regardless of the current user's organization.
			$schema = $this->stores->mappers->catalog->schemas()->find($id, _multitenancy: false);
			// Cache the result.
			$this->schemasCache[$id] = $schema;
			return $schema;
		} catch (\Exception $e) {
			$this->schemasCache[$id] = null;
			return null;
		}
	}//end getSchema()

	/**
	 * The names of a schema's write-only properties.
	 *
	 * `writeOnly: true` is JSON Schema's marker for a value a client may send but the
	 * server must never return — a password, an API key, a TOTP seed. renderEntity()
	 * strips these at the API boundary (openregister#380, ocon#147); the engine's internal
	 * `getObject()` is unaffected, so the value is still available to code that legitimately
	 * needs it (a synchronisation, the credential engine).
	 *
	 * Resolved through the same cached `getSchema()` used elsewhere in the renderer, so it
	 * adds no query on the hot path once the schema is cached. Returns an empty array when
	 * the schema cannot be resolved or declares no write-only property — i.e. the default
	 * for every existing schema, which is why this changes no behaviour until a schema opts
	 * in.
	 *
	 * @param int|string|null $schemaId The object's schema id/uuid/slug.
	 *
	 * @return array<int, string> The write-only property names.
	 */
	private function getWriteOnlyProperties(int|string|null $schemaId): array {
		if ($schemaId === null || $schemaId === '') {
			return [];
		}

		$schema = $this->getSchema(id: $schemaId);
		if ($schema === null) {
			return [];
		}

		return self::writeOnlyNames(properties: $schema->getProperties());
	}//end getWriteOnlyProperties()

	/**
	 * The names of the properties that declare `writeOnly: true`.
	 *
	 * @param array $properties The schema properties.
	 *
	 * @return array<int, string> The write-only property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 */
	private static function writeOnlyNames(array $properties): array {
		$writeOnly = [];
		foreach ($properties as $propertyName => $propertyConfig) {
			if (is_string($propertyName) === true && self::isWriteOnly(propertyConfig: $propertyConfig) === true) {
				$writeOnly[] = $propertyName;
			}
		}

		return $writeOnly;
	}//end writeOnlyNames()

	/**
	 * Whether a property definition declares `writeOnly: true`.
	 *
	 * @param mixed $propertyConfig The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 */
	private static function isWriteOnly(mixed $propertyConfig): bool {
		return is_array($propertyConfig) === true && ($propertyConfig['writeOnly'] ?? false) === true;
	}//end isWriteOnly()

	/**
	 * Check if a string looks like a UUID (using regex, not strict RFC 4122 validation).
	 *
	 * This allows non-RFC 4122 compliant UUIDs like those from GEMMA ArchiMate exports
	 * which may have non-standard variant bits.
	 *
	 * @param string $value The string to check
	 *
	 * @return bool True if the string matches UUID format
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function isUuidLike(string $value): bool {
		return UuidFormat::isCanonical(value: $value);
	}//end isUuidLike()

	/**
	 * Get an object from cache or database
	 *
	 * @param int|string $id The object ID or UUID
	 *
	 * @return ObjectEntity|null The object or null if not found
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function getObject(int|string $id): ?ObjectEntity {
		// **PERFORMANCE OPTIMIZATION**: Use CacheHandler for optimized caching.
		// First check local cache for backward compatibility.
		if (($this->objectsCache[$id] ?? null) !== null) {
			return $this->objectsCache[$id];
		}

		return $this->loadReadableObject(id: $id);
	}//end getObject()

	/**
	 * Load an object the local cache does not hold, if the reader may read it.
	 *
	 * The cache service's own cache answers without a read check, so the answer is checked here.
	 *
	 * @param int|string $id The object ID or UUID
	 *
	 * @return ObjectEntity|null The object, or null if not found or not readable
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function loadReadableObject(int|string $id): ?ObjectEntity {
		if ($this->extendReads()->refused(id: $id) === true) {
			return null;
		}

		// Use cache service for optimized loading (only if not in ultra cache).
		$object = $this->stores->mappers->objectCacheService->getObject($id);
		if ($object === null) {
			return null;
		}

		if ($this->readableExtendTargets(objects: [$object]) === []) {
			$this->extendReads()->refuse(id: $id);
			return null;
		}

		$this->cacheLoadedObject(id: $id, object: $object);

		return $object;
	}//end loadReadableObject()

	/**
	 * Keep a loaded object in the local cache, by the id asked for and by its uuid.
	 *
	 * @param int|string   $id     The id the object was asked for by
	 * @param ObjectEntity $object The object
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cacheLoadedObject(int|string $id, ObjectEntity $object): void {
		$this->objectsCache[$id] = $object;
		if ($object->getUuid() !== null && $object->getUuid() !== '') {
			$this->objectsCache[$object->getUuid()] = $object;
		}
	}//end cacheLoadedObject()

	/**
	 * Clear all caches
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function clearCache(): void {
		$this->registersCache = [];
		$this->schemasCache = [];
		$this->objectsCache = [];
	}//end clearCache()

	/**
	 * Get the objects cache containing all extended/related objects indexed by UUID.
	 *
	 * This method returns all objects that were loaded during rendering (via _extend).
	 * Objects are indexed by their UUID for easy lookup by the frontend.
	 *
	 * @return array<string, array> Objects indexed by UUID, serialized as arrays
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function getObjectsCache(): array {
		$result = [];
		foreach ($this->objectsCache as $key => $object) {
			// Only include entries keyed by UUID (skip numeric IDs).
			if (is_string($key) === true && UuidFormat::isCanonical(value: $key) === true) {
				$result[$key] = $this->serializedCacheEntry(object: $object);
			}
		}

		return array_filter($result, static fn ($entry) => $entry !== null);
	}//end getObjectsCache()

	/**
	 * A cache entry as an array: an object as a reader may get it, an array as it is.
	 *
	 * @param mixed $object The cache entry.
	 *
	 * @return array|null The serialized entry, or null for anything else.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function serializedCacheEntry(mixed $object): ?array {
		if ($object instanceof ObjectEntity) {
			return $this->renderedCopy(object: $object);
		}

		if (is_array($object) === true) {
			return $object;
		}

		return null;
	}//end serializedCacheEntry()

	/**
	 * A cached object as a reader may get it: an object that was only loaded is rendered first.
	 *
	 * @param ObjectEntity $object The cached object.
	 *
	 * @return array The serialized object.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function renderedCopy(ObjectEntity $object): array {
		if (isset($this->renderedEntities[$object]) === true) {
			return $object->jsonSerialize();
		}

		return $this->renderRelated(object: $object);
	}//end renderedCopy()

	/**
	 * Attach the lightweight `\@self.files` ID list to a batch of un-rendered rows.
	 *
	 * @param array $rows Result rows by reference. Each row is mutated in place.
	 *
	 * @return void
	 *
	 * Used by list pipelines that bypass the full renderEntity pipeline (the
	 * cheap-path when no extend/fields/filter/unset is requested). Walks rows, collects UUIDs, issues a single
	 * batched FileMapper lookup, and writes the lightweight ID list onto each row's
	 * `\@self.files` (or the equivalent property on an ObjectEntity).
	 *
	 * Shape-tolerant: rows may be ObjectEntity instances or arrays. Rows whose UUID
	 * cannot be resolved get `\@self.files` set to []. Guarantees the spec contract
	 * that the field is always present on rendered list rows.
	 *
	 * Caller must not call this when rows already have full file metadata from
	 * renderRows() — this method overwrites with IDs.
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	#[\Override]
	public function attachLightweightFilesToRows(array &$rows): void {
		if (empty($rows) === true) {
			return;
		}

		// Collect UUIDs from heterogeneous row shapes.
		$uuidByIndex = array_map(static fn ($row) => self::extractRowUuid(row: $row), $rows);
		$idsByUuid = $this->readableFileIdsOf(uuids: $uuidByIndex);

		foreach ($rows as $index => &$row) {
			self::writeFilesToRow(row: $row, ids: ($idsByUuid[$uuidByIndex[$index] ?? ''] ?? []));
		}

		unset($row);
	}//end attachLightweightFilesToRows()

	/**
	 * The readable file IDs of objects, per UUID.
	 *
	 * @param array<int|string, string|null> $uuids The UUIDs; null entries are skipped.
	 *
	 * @return array<string, array<int, int>>
	 */
	private function readableFileIdsOf(array $uuids): array {
		$uniqueUuids = array_values(array_unique(array_filter($uuids, static fn ($uid) => $uid !== null)));
		if (empty($uniqueUuids) === true) {
			return [];
		}

		return $this->readableFileIds(idsByUuid: $this->stores->files->fileMapper->getFileIdsForObjects($uniqueUuids));
	}//end readableFileIdsOf()

	/**
	 * Resolve translatable properties on a batch of un-rendered list rows.
	 *
	 * List pipelines that bypass the full renderEntity pipeline (the cheap-path
	 * when no extend/fields/filter/unset is requested) never resolve translatable
	 * properties, so translatable fields come back as raw language-keyed maps
	 * (e.g. `{"nl":"Foo","en":"Bar"}`) instead of the single projected string the
	 * single-object read path returns. This method closes that gap by delegating
	 * each row to TranslationHandler::resolveTranslationsForRender(), mirroring
	 * the resolution done in renderEntity().
	 *
	 * Behaviour:
	 * - No-op when the request opts in to `?_translations=all` and when the row's
	 *   schema declares no translatable properties (both early-return inside the
	 *   translation handler), so there is no cost for non-translatable schemas.
	 * - Multi-schema results resolve each row against ITS OWN schema and register.
	 *
	 * Shape-tolerant: rows may be ObjectEntity instances or serialized arrays.
	 * Rows whose schema cannot be resolved are left untouched.
	 *
	 * @param array $rows Result rows by reference. Each row is mutated in place.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function resolveTranslationsForRows(array &$rows): void {
		if (empty($rows) === true) {
			return;
		}

		// Fast global skip: when `?_translations=all` is requested, no projection
		// happens at all — resolveTranslationsForRender early-returns per row, but
		// we short-circuit here to avoid resolving schemas/registers needlessly.
		if ($this->enrichers->translations->languageService->shouldReturnAllTranslations() === true) {
			return;
		}

		foreach ($rows as &$row) {
			$row = $this->translatedRow(row: $row);
		}

		unset($row);
	}//end resolveTranslationsForRows()

	/**
	 * One list row with its translations resolved; a row of another shape stays as it is.
	 *
	 * @param mixed $row The row.
	 *
	 * @return mixed The row.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function translatedRow(mixed $row): mixed {
		if ($row instanceof ObjectEntity === true) {
			$this->translateEntityRow(row: $row);
			return $row;
		}

		if (is_array($row) === true) {
			return $this->translateArrayRow(row: $row);
		}

		return $row;
	}//end translatedRow()

	/**
	 * Resolve the translations of one entity row; without a known schema it stays as it is.
	 *
	 * @param ObjectEntity $row The row, changed in place.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function translateEntityRow(ObjectEntity $row): void {
		$schema = $this->entityRowSchema(row: $row);
		if ($schema === null) {
			return;
		}

		$register = $this->entityRowRegister(row: $row);

		$translations = $this->enrichers->translations->translationHandler;
		$stored       = $row->getObject();
		$resolved     = $translations->resolveTranslationsForRender(objectData: $stored, scope: new TranslationScope(schema: $schema, register: $register));
		$row->setObject($resolved);

		$name = $translations->translatedName(stored: $stored, resolved: $resolved, schema: $schema, name: $row->getName());
		if ($name !== null) {
			$row->setName($name);
		}
	}//end translateEntityRow()

	/**
	 * The schema an entity row belongs to, when it names one.
	 *
	 * @param ObjectEntity $row The row.
	 *
	 * @return Schema|null
	 */
	private function entityRowSchema(ObjectEntity $row): ?Schema {
		if ($row->getSchema() === null) {
			return null;
		}

		return $this->getSchema(id: $row->getSchema());
	}//end entityRowSchema()

	/**
	 * The register an entity row belongs to, when it names one.
	 *
	 * @param ObjectEntity $row The row.
	 *
	 * @return Register|null
	 */
	private function entityRowRegister(ObjectEntity $row): ?Register {
		if ($row->getRegister() === null) {
			return null;
		}

		return $this->getRegister(id: $row->getRegister());
	}//end entityRowRegister()

	/**
	 * Resolve the translations of one serialized row; without a known schema it stays as it is.
	 *
	 * @param array $row The row.
	 *
	 * @return array The row with its translations resolved.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function translateArrayRow(array $row): array {
		$schema = $this->arrayRowSchema(row: $row);
		if ($schema === null) {
			return $row;
		}

		$translations = $this->enrichers->translations->translationHandler;
		$resolved     = $translations->resolveTranslationsForRender(
			objectData: $row,
			scope: new TranslationScope(schema: $schema, register: $this->arrayRowRegister(row: $row))
		);

		return self::withRowName(
			row: $resolved,
			name: $translations->translatedName(stored: $row, resolved: $resolved, schema: $schema, name: self::storedRowName(row: $row))
		);
	}//end translateArrayRow()

	/**
	 * A serialized row with its translated name in @self; unchanged without one.
	 *
	 * @param array       $row  The row, its translations resolved.
	 * @param string|null $name The translated name, or null when the name was not translated.
	 *
	 * @return array
	 */
	private static function withRowName(array $row, ?string $name): array {
		if ($name !== null) {
			$row['@self']['name'] = $name;
		}

		return $row;
	}//end withRowName()

	/**
	 * The name a serialized row carries in @self, when it is a string.
	 *
	 * @param array $row The row.
	 *
	 * @return string|null
	 */
	private static function storedRowName(array $row): ?string {
		$stored = ($row['@self']['name'] ?? null);
		if (is_string($stored) === false) {
			return null;
		}

		return $stored;
	}//end storedRowName()

	/**
	 * The schema a serialized row names in @self.
	 *
	 * @param array $row The row.
	 *
	 * @return Schema|null The schema, or null when the row names none that is known.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function arrayRowSchema(array $row): ?Schema {
		$schemaId = ($row['@self']['schema'] ?? null);
		if (is_int($schemaId) === true || is_string($schemaId) === true) {
			return $this->getSchema(id: $schemaId);
		}

		return null;
	}//end arrayRowSchema()

	/**
	 * The register a serialized row names in @self.
	 *
	 * @param array $row The row.
	 *
	 * @return Register|null The register, or null when the row names none that is known.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function arrayRowRegister(array $row): ?Register {
		$registerId = ($row['@self']['register'] ?? null);
		if (is_int($registerId) === true || is_string($registerId) === true) {
			return $this->getRegister(id: $registerId);
		}

		return null;
	}//end arrayRowRegister()

	/**
	 * Resolve the declared lenses on a batch of un-rendered list rows.
	 *
	 * The list fast paths bypass renderEntity, where a schema's lenses are
	 * resolved, so a lens property was absent from a list row while the same
	 * object read on its own carried it. Each ObjectEntity row is resolved
	 * against its own schema; a schema without lenses is skipped.
	 *
	 * @param array $rows  Result rows by reference; ObjectEntity rows are mutated in place.
	 * @param bool  $_rbac Whether the reader's access to the referenced object is checked.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The lens resolver takes the rbac flag
	 *
	 * @spec openspec/specs/object-lenses/spec.md
	 */
	#[\Override]
	public function applyLensesToRows(array &$rows, bool $_rbac=true): void {
		if ($this->runtime->extensions->lensResolver === null) {
			return;
		}

		foreach ($rows as $row) {
			if ($row instanceof ObjectEntity === true) {
				$this->applyLensToRow(row: $row, rbac: $_rbac);
			}
		}
	}//end applyLensesToRows()

	/**
	 * Resolve one entity row's lenses; a row whose schema declares none stays as it is.
	 *
	 * @param ObjectEntity $row  The row, changed in place.
	 * @param bool         $rbac Whether the reader's access to the referenced object is checked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lenses/spec.md
	 */
	private function applyLensToRow(ObjectEntity $row, bool $rbac): void {
		if ($row->getSchema() === null) {
			return;
		}

		$schema = $this->getSchema(id: $row->getSchema());
		if ($schema === null || $schema->getLenses() === []) {
			return;
		}

		$lensResolver = $this->runtime->extensions->lensResolver;
		if ($lensResolver !== null) {
			$row->setObject($lensResolver->apply(schema: $schema, data: $row->getObject(), _rbac: $rbac));
		}
	}//end applyLensToRow()

	/**
	 * Redact write-only properties from cheap-path list rows (openregister#380, ocon#147).
	 *
	 * The list cheap-path (no _extend/_fields/_filter/_unset) does NOT run rows through
	 * renderEntity() — for performance — so the write-only redaction enforced there never
	 * runs. That is exactly the path the OpenConnector leak used: `GET .../objects/{reg}/
	 * {schema}` is a LIST, so it took the cheap-path and returned every Source's apikey in
	 * cleartext even after the single-object read was redacted. This method closes that gap
	 * with the same rule, mirroring resolveTranslationsForRows()'s per-row schema
	 * resolution and object-vs-array handling.
	 *
	 * writeOnly stripping is a HARD render-boundary rule and is NOT rbac-gated, exactly as
	 * on the single-object path (renderEntity, #389): a `writeOnly: true` property — and a
	 * nested `x-openregister-writeonly-paths` dot-path (#459), which rides the same
	 * boundary — must never be returned on ANY read, including admin and `_rbac: false`
	 * renders. `ObjectsController` derives `_rbac` as `($isAdmin === false)`, so an ADMIN
	 * list/search read arrives here with `_rbac: false`; gating writeOnly on it returned
	 * every secret in cleartext (#460 — the list half of #389, which only ever fixed
	 * renderEntity). `_rbac: false` on an HTTP read means "this caller bypasses WHICH
	 * OBJECTS it may see", never "this caller may see secrets"; conflating the two was the
	 * bug. Internal code that needs a raw secret value reads ObjectEntity::getObject() from
	 * the mapper, or `find(..., _render: false)`, and never enters a render path.
	 *
	 * Property `authorization.read` (group-based) stripping and field decryption REMAIN
	 * `_rbac` / SystemOperationContext-gated: those are trusted-internal-read bypasses that
	 * mirror PermissionHandlerInterface::hasPermission(), and are unchanged by #460.
	 *
	 * Strips the object body AND the `@self.relations` search index copy (#429), which is a
	 * separate scalar mirror of reference-shaped values and therefore leaks a writeOnly
	 * secret independently of the body.
	 *
	 * @param array $rows Result rows by reference, mutated in place.
	 * @param bool $_rbac Whether this is a user-facing read (true) or system context (false).
	 *                    Gates ONLY the authorization.read strip — never writeOnly. Decryption
	 *                    follows the single-object read: skipped only in a system operation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-nested-writeonly-paths-must-never-be-returned-on-any-read
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A published signature callers pass by name; splitting it breaks consumers.
	 */
	#[\Override]
	public function redactWriteOnlyFromRows(array &$rows, bool $_rbac = true): void {
		if (empty($rows) === true) {
			return;
		}

		// The trusted-internal-read bypass applies to property `authorization.read` ONLY.
		// The writeOnly strip deliberately does not consult it.
		$pass = new RowRedaction();
		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		$pass->applyGatedStrips = ($_rbac !== false) && ((new SystemOperationContext())->isActive() === false);
		// Decryption follows the single-object read (decryptRenderedProperties): every
		// rendered read outside a system operation. `_rbac: false` here is an admin's
		// list (ObjectsController), which reads the same object decrypted on its own.
		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		$pass->decrypt = ((new SystemOperationContext())->isActive() === false);

		foreach ($rows as &$row) {
			$row = $this->redactedRow(pass: $pass, row: $row);
		}

		unset($row);
	}//end redactWriteOnlyFromRows()

	/**
	 * One row after the redaction pass; a row of another shape stays as it is.
	 *
	 * @param RowRedaction $pass The pass.
	 * @param mixed        $row  The row.
	 *
	 * @return mixed The row.
	 */
	private function redactedRow(RowRedaction $pass, mixed $row): mixed {
		if ($row instanceof ObjectEntity === true) {
			$this->redactEntityRow(pass: $pass, row: $row);
			return $row;
		}

		if (is_array($row) === true) {
			return $this->redactArrayRow(pass: $pass, row: $row);
		}

		return $row;
	}//end redactedRow()

	/**
	 * Record on the pass the schema of a row and which strips apply to it.
	 *
	 * @param RowRedaction $pass     The redaction pass.
	 * @param int|string   $schemaId The row's schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function planRowRedaction(RowRedaction $pass, int|string $schemaId): void {
		// A page is mostly one schema: its plan is made once, not per row.
		if ($pass->plannedFor !== null && (string)$pass->plannedFor === (string)$schemaId) {
			return;
		}

		$pass->plannedFor = $schemaId;
		$pass->schema = $this->getSchema(id: $schemaId);
		$pass->doWriteOnly = $this->schemaHasWriteOnlyRule(schema: $pass->schema);
		$pass->doGated = ($pass->applyGatedStrips === true && $this->schemaNeedsReadStrip(schema: $pass->schema) === true);
	}//end planRowRedaction()

	/**
	 * Decrypt a row's fields when the pass decrypts and the schema encrypts properties.
	 *
	 * Runs AFTER redaction: a field the strip removed is no longer a key, so
	 * decryptInScope() (which only acts on keys still present) skips it,
	 * and an unauthorized caller never reaches decryption for that field.
	 *
	 * @param RowRedaction $pass The redaction pass, on one row.
	 * @param array        $data The redacted data.
	 *
	 * @return array The data, decrypted where allowed.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function decryptRedactedRow(RowRedaction $pass, array $data): array {
		if ($pass->decrypt === true
			&& $this->runtime->extensions->fieldEncryption !== null
			&& $pass->schema !== null
			&& $pass->schema->hasEncryptedProperties() === true
		) {
			return $this->runtime->extensions->fieldEncryption->decryptInScope(
				data: $data,
				scope: new FieldDecryptionScope(schema: $pass->schema, throwOnFailure: false)
			);
		}

		return $data;
	}//end decryptRedactedRow()

	/**
	 * Redact one ObjectEntity row in place: body, masked reveals and the relations index.
	 *
	 * The gated path uses filterAuthorizedProperties, which strips writeOnly
	 * first and then applies the group-authorization filter. The writeOnly-only
	 * path (admin, `_rbac: false`, system context, or no property authorization)
	 * strips writeOnly unconditionally. Explicit-reveal values leave masked on
	 * every read. The `relations` search index is a separate scalar mirror
	 * surfaced as `@self.relations`, so a writeOnly secret leaks there unless
	 * it is stripped too (#429); encrypted values do not look like references,
	 * so only the writeOnly strip applies to it.
	 *
	 * @param RowRedaction $pass The redaction pass.
	 * @param ObjectEntity $row  The row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function redactEntityRow(RowRedaction $pass, ObjectEntity $row): void {
		$this->planRowRedaction(pass: $pass, schemaId: $row->getSchema());
		$this->redactEntityBody(pass: $pass, row: $row);
		$this->maskEntityReveals(entity: $row, schema: $pass->schema);
		$this->redactEntityRelations(pass: $pass, row: $row);
	}//end redactEntityRow()

	/**
	 * Filter a row's body when the pass strips anything, else only decrypt it.
	 *
	 * @param RowRedaction $pass The pass, planned for this row.
	 * @param ObjectEntity $row  The row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function redactEntityBody(RowRedaction $pass, ObjectEntity $row): void {
		if ($pass->doWriteOnly === true || $pass->doGated === true) {
			$this->redactEntityObject(pass: $pass, row: $row);
			return;
		}

		$row->setObject($this->decryptRedactedRow(pass: $pass, data: $row->getObject()));
	}//end redactEntityBody()

	/**
	 * Strip writeOnly values from a row's `relations` index, the mirror surfaced as `@self.relations` (#429).
	 *
	 * @param RowRedaction $pass The pass, planned for this row.
	 * @param ObjectEntity $row  The row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function redactEntityRelations(RowRedaction $pass, ObjectEntity $row): void {
		$relations = $row->getRelations();
		if ($pass->doWriteOnly === true && is_array($relations) === true) {
			$row->setRelations($this->propertyRbacHandler->stripWriteOnlyProperties(schema: $pass->schema, object: $relations));
		}
	}//end redactEntityRelations()

	/**
	 * Filter an entity's object data for the pass, and decrypt what stays.
	 *
	 * @param RowRedaction $pass The pass, planned for this row.
	 * @param ObjectEntity $row  The entity.
	 *
	 * @return void
	 */
	private function redactEntityObject(RowRedaction $pass, ObjectEntity $row): void {
		$object = $row->getObject();

		$object = match ($pass->doGated) {
			true => $this->filterAuthorizedProperties(read: new EntityRead(entity: $row, schema: $pass->schema), objectData: $object),
			false => $this->propertyRbacHandler->stripWriteOnlyProperties(schema: $pass->schema, object: $object),
		};

		$row->setObject($this->decryptRedactedRow(pass: $pass, data: $object));
	}//end redactEntityObject()

	/**
	 * Redact one array row: body, `@self` copies of removed properties, masked reveals and `@self.relations`.
	 *
	 * A row without a usable `@self.schema` is returned unchanged.
	 *
	 * @param RowRedaction $pass The redaction pass.
	 * @param array        $row  The row.
	 *
	 * @return array The redacted row.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function redactArrayRow(RowRedaction $pass, array $row): array {
		$schemaId = $row['@self']['schema'] ?? null;
		if (is_int($schemaId) === false && is_string($schemaId) === false) {
			return $row;
		}

		$this->planRowRedaction(pass: $pass, schemaId: $schemaId);
		if ($pass->doWriteOnly === false && $pass->doGated === false) {
			return $this->maskRowReveals(row: $this->decryptRedactedRow(pass: $pass, data: $row), schema: $pass->schema);
		}

		$row = $this->decryptRedactedRow(pass: $pass, data: $this->filteredArrayRow(pass: $pass, row: $row));
		return $this->withoutWriteOnlyRelations(pass: $pass, row: $this->maskRowReveals(row: $row, schema: $pass->schema));
	}//end redactArrayRow()

	/**
	 * An array row filtered for the pass, its copies withheld when the pass is gated.
	 *
	 * @param RowRedaction         $pass The pass, planned for this row.
	 * @param array<string, mixed> $row  The row.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function filteredArrayRow(RowRedaction $pass, array $row): array {
		if ($pass->doGated === false) {
			return $this->propertyRbacHandler->stripWriteOnlyProperties(schema: $pass->schema, object: $row);
		}

		$filtered = $this->propertyRbacHandler->filterReadableProperties(schema: $pass->schema, object: $row);
		$removed = $this->removedProperties(before: $row, after: $filtered);
		return $this->withholdRowCopies(row: $filtered, withheld: new WithheldProperties(schema: $pass->schema, removed: $removed));
	}//end filteredArrayRow()

	/**
	 * An array row whose `@self.relations` carry no write-only property.
	 *
	 * @param RowRedaction         $pass The pass, planned for this row.
	 * @param array<string, mixed> $row  The row.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function withoutWriteOnlyRelations(RowRedaction $pass, array $row): array {
		if ($pass->doWriteOnly === true && is_array($row['@self']['relations'] ?? null) === true) {
			$row['@self']['relations'] = $this->propertyRbacHandler->stripWriteOnlyProperties(
				schema: $pass->schema,
				object: $row['@self']['relations']
			);
		}

		return $row;
	}//end withoutWriteOnlyRelations()

	/**
	 * The largest file embedded as base64, in bytes.
	 *
	 * @var int
	 */
	private const MAX_BASE64_BYTES = (10 * 1024 * 1024);

	/**
	 * The `_extend` names that ask for the reader's watch markers (`watching`, `watchNotify`, `watcherCount`).
	 *
	 * @var array<int, string>
	 */
	public const WATCHER_EXTENDS = ['@self.watching', '@self.watcherCount'];

	/**
	 * Extend keys answered by the linked-entity enricher (mail, contacts, notes, ...).
	 */
	private const LINKED_ENTITY_EXTENDS = ['_mail', '_contacts', '_notes', '_todos', '_calendar', '_talk', '_deck'];

	/**
	 * Extend shorthands and the `@self` extend each one stands for.
	 *
	 * @var array<string, string>
	 */
	private const EXTEND_SHORTHANDS = [
		'_schema'   => '@self.schema',
		'_register' => '@self.register',
		'_files'    => '@self.files',
	];

	/**
	 * The `_extend` name that asks for the reader's `unread` marker.
	 *
	 * @var string
	 */
	public const UNREAD_EXTEND = '@self.unread';

	/**
	 * The schema configuration keys that copy a property into `@self` metadata.
	 *
	 * @var array<string, string> configuration key => `@self` field
	 */
	public const METADATA_COPIES = ObjectRenderingInterface::METADATA_COPIES;

	/**
	 * The properties a read filter removed from an object body.
	 *
	 * @param array<string, mixed> $before The body before filtering.
	 * @param array<string, mixed> $after  The body after filtering.
	 *
	 * @return array<int, string> The removed property names (`@`-keys excluded).
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 */
	private function removedProperties(array $before, array $after): array {
		$removed = [];
		foreach (array_keys($before) as $key) {
			$key = (string)$key;
			if (str_starts_with($key, '@') === false && array_key_exists($key, $after) === false) {
				$removed[] = $key;
			}
		}

		return $removed;
	}//end removedProperties()

	/**
	 * The explicit-reveal masker, or null where this class was built without a container.
	 *
	 * @return ExplicitRevealMasker|null
	 */
	private function revealMasker(): ?ExplicitRevealMasker {
		if ($this->revealMasker === null && $this->runtime->container !== null) {
			$this->revealMasker = $this->runtime->container->get(ExplicitRevealMasker::class);
		}

		return $this->revealMasker;
	}//end revealMasker()

	/**
	 * Mask a rendered object's explicit-reveal values and withhold their `@self` copies.
	 *
	 * @param EntityRead           $read       The entity rendered, with its schema.
	 * @param array<string, mixed> $objectData The rendered body.
	 *
	 * @return array<string, mixed> The body, masked.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function maskRenderedReveals(EntityRead $read, array $objectData): array {
		if ($this->masksReveals(schema: $read->schema) === false) {
			return $objectData;
		}

		[$objectData, $masked] = $this->revealMasker()->mask(
			run: new RevealMaskRun(schema: $read->schema, object: $objectData, objectIds: [(string)$read->entity->getUuid()])
		);
		$this->withholdEntityCopies(
			entity: $read->entity,
			withheld: new WithheldProperties(schema: $read->schema, removed: $masked)
		);

		return $objectData;
	}//end maskRenderedReveals()

	/**
	 * Whether a schema has properties that need an explicit reveal, and a masker can hide them.
	 *
	 * @param Schema|null $schema The schema.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function masksReveals(?Schema $schema): bool {
		return $schema !== null
			&& ExplicitRevealRules::explicitProperties(schema: $schema) !== []
			&& $this->revealMasker() !== null;
	}//end masksReveals()

	/**
	 * Mask a list entity's explicit-reveal values in place.
	 *
	 * @param ObjectEntity $entity The entity.
	 * @param Schema|null  $schema Its schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function maskEntityReveals(ObjectEntity $entity, ?Schema $schema): void {
		$object = $entity->getObject();
		$read = new EntityRead(entity: $entity, schema: $schema);
		$entity->setObject($this->maskRenderedReveals(read: $read, objectData: $object));
	}//end maskEntityReveals()

	/**
	 * Mask an array row's explicit-reveal values and withhold their `@self` copies.
	 *
	 * @param array<string, mixed> $row    The row.
	 * @param Schema|null          $schema Its schema.
	 *
	 * @return array<string, mixed> The row, masked.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function maskRowReveals(array $row, ?Schema $schema): array {
		if ($this->masksReveals(schema: $schema) === false) {
			return $row;
		}

		[$row, $masked] = $this->revealMasker()->maskObject(schema: $schema, object: $row);

		return $this->withholdRowCopies(row: $row, withheld: new WithheldProperties(schema: $schema, removed: $masked));
	}//end maskRowReveals()

	/**
	 * Remove the copies of withheld properties from an entity's `@self`.
	 *
	 * 🔴 THE BODY IS NOT THE ONLY COPY OF A PROPERTY. The `relations` mirror
	 * holds every reference-shaped scalar, and `objectNameField` /
	 * `objectDescriptionField` / `objectSummaryField` / `objectImageField` copy
	 * a property into `@self.name|description|summary|image` at save time. The
	 * read filter removed the property from the body and left both copies, so
	 * an anonymous caller read a value the schema withholds from it through
	 * `@self` (found live on the Rotterdam stack: a contact person's uuid and
	 * two document references in `@self.relations`, a long description in
	 * `@self.description`). Whatever the filter removed from the body is
	 * removed from its copies, by the same decision.
	 *
	 * @param ObjectEntity       $entity   The rendered entity (mutated in memory only).
	 * @param WithheldProperties $withheld What is withheld.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 */
	private function withholdEntityCopies(ObjectEntity $entity, WithheldProperties $withheld): void {
		if ($withheld->removed === []) {
			return;
		}

		$relations = $entity->getRelations();
		if (is_array($relations) === true && $relations !== []) {
			$entity->setRelations($this->withoutRelationKeys(relations: $relations, removed: $withheld->removed));
		}

		foreach ($this->withheldMetadataFields(schema: $withheld->schema, removed: $withheld->removed) as $field) {
			$setter = 'set' . ucfirst($field);
			$entity->$setter(null);
		}
	}//end withholdEntityCopies()

	/**
	 * Remove the copies of withheld properties from an array row's `@self`.
	 *
	 * The array-row twin of {@see self::withholdEntityCopies()}.
	 *
	 * @param array<string, mixed> $row      The filtered row.
	 * @param WithheldProperties   $withheld What is withheld.
	 *
	 * @return array<string, mixed> The row with its `@self` copies withheld.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 */
	private function withholdRowCopies(array $row, WithheldProperties $withheld): array {
		if ($withheld->removed === [] || is_array($row['@self'] ?? null) === false) {
			return $row;
		}

		$row['@self'] = $this->withheldSelf(meta: $row['@self'], withheld: $withheld);
		return $row;
	}//end withholdRowCopies()

	/**
	 * A row's `@self` without the relations and metadata that copy withheld properties.
	 *
	 * @param array<string, mixed> $meta     The `@self` of the row.
	 * @param WithheldProperties   $withheld What is withheld.
	 *
	 * @return array<string, mixed> The `@self`.
	 */
	private function withheldSelf(array $meta, WithheldProperties $withheld): array {
		if (is_array($meta['relations'] ?? null) === true) {
			$meta['relations'] = $this->withoutRelationKeys(relations: $meta['relations'], removed: $withheld->removed);
		}

		$fields = $this->withheldMetadataFields(schema: $withheld->schema, removed: $withheld->removed);
		foreach (array_intersect($fields, array_keys($meta)) as $field) {
			$meta[$field] = null;
		}

		return $meta;
	}//end withheldSelf()

	/**
	 * Drop relation keys that belong to a removed property.
	 *
	 * A key is the property itself or a dotted path under it (`members.0`).
	 *
	 * @param array<string, mixed> $relations The relations mirror.
	 * @param array<int, string>   $removed   Properties the read filter removed.
	 *
	 * @return array<string, mixed> The mirror without them.
	 */
	private function withoutRelationKeys(array $relations, array $removed): array {
		foreach (array_keys($relations) as $key) {
			$key = (string)$key;
			foreach ($removed as $property) {
				if ($key === $property || str_starts_with($key, $property . '.') === true) {
					unset($relations[$key]);
					break;
				}
			}
		}

		return $relations;
	}//end withoutRelationKeys()

	/**
	 * The `@self` metadata fields whose source property was removed.
	 *
	 * @param Schema             $schema  The schema whose configuration names the sources.
	 * @param array<int, string> $removed Properties the read filter removed.
	 *
	 * @return array<int, string> `@self` fields to blank.
	 */
	private function withheldMetadataFields(Schema $schema, array $removed): array {
		$configuration = ($schema->getConfiguration() ?? []);
		$fields = [];
		foreach (self::METADATA_COPIES as $configKey => $field) {
			$source = trim((string)($configuration[$configKey] ?? ''));
			if ($source === '') {
				continue;
			}

			$topLevel = explode('.', $source)[0];
			if (in_array($topLevel, $removed, true) === true) {
				$fields[] = $field;
			}
		}

		return $fields;
	}//end withheldMetadataFields()

	/**
	 * Whether a schema has any read-strip rule (property-level read authorization or a
	 * write-only property). Mirrors the guard in renderEntity's read-strip block, so the
	 * cheap-path and the single-object path agree on when to strip.
	 *
	 * @param Schema|null $schema The row's schema.
	 *
	 * @return bool
	 */
	private function schemaNeedsReadStrip(?Schema $schema): bool {
		return $schema !== null
			&& ((new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === true
				|| $this->schemaHasWriteOnlyRule(schema: $schema) === true
				|| $schema->hasEncryptedProperties() === true);
	}//end schemaNeedsReadStrip()

	/**
	 * Whether a schema carries ANY write-only rule — a declared property with
	 * `writeOnly: true`, or a nested dot-path declared via
	 * `x-openregister-writeonly-paths`.
	 *
	 * Both spellings answer the same question ("must this render strip secrets?") and
	 * ride the same unconditional render boundary, so every gate asks it through here
	 * rather than checking one and forgetting the other — which is precisely how the
	 * nested paths would have ended up as a phantom annotation.
	 *
	 * @param Schema|null $schema The schema to inspect.
	 *
	 * @return bool True when the render path must apply write-only stripping.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-nested-writeonly-paths-must-never-be-returned-on-any-read
	 */
	private function schemaHasWriteOnlyRule(?Schema $schema): bool {
		return $schema !== null
			&& ($schema->hasWriteOnlyProperties() === true || $schema->hasWriteOnlyPaths() === true);
	}//end schemaHasWriteOnlyRule()

	/**
	 * Extract the UUID from a list-row of unknown shape (ObjectEntity or array).
	 *
	 * @param mixed $row The row to inspect.
	 *
	 * @return string|null Resolved UUID or null when unrecognized.
	 */
	private static function extractRowUuid($row): ?string {
		if ($row instanceof ObjectEntity === true) {
			return $row->getUuid();
		}

		if (is_array($row) === false) {
			return null;
		}

		// Magic-mapper rows expose the UUID at @self.id.
		$candidates = [($row['@self']['id'] ?? null), ($row['@self']['uuid'] ?? null), ($row['id'] ?? null)];
		$uuids = array_filter($candidates, 'is_string');

		return array_shift($uuids);
	}//end extractRowUuid()

	/**
	 * Write the lightweight file-IDs list to a row's @self.files of unknown shape.
	 *
	 * @param mixed $row Row by reference.
	 * @param int[] $ids File IDs to attach.
	 *
	 * @return void
	 */
	private static function writeFilesToRow(&$row, array $ids): void {
		if ($row instanceof ObjectEntity === true) {
			$row->setFiles($ids);
			return;
		}

		if (is_array($row) === true) {
			if (isset($row['@self']) === false || is_array($row['@self']) === false) {
				$row['@self'] = [];
			}

			$row['@self']['files'] = $ids;
		}
	}//end writeFilesToRow()

	/**
	 * Decide whether the request opts in to full @self.files metadata.
	 *
	 * Recognizes the canonical form `@self.files` and the equivalent shorthand
	 * `_files`. Accepts both array and comma-separated string forms.
	 *
	 * The blanket `all` token is intentionally NOT recognized here. The
	 * proposal pins `@self.files` as a strict, explicit opt-in — and `all`
	 * is propagated to sub-entity renders via `array_merge(['all'], $keyExtends)`,
	 * which would silently pay full file-metadata cost on every linked
	 * sub-object whenever a top-level request used `_extend[]=all`. Consumers
	 * that want full file metadata must spell it explicitly.
	 *
	 * @param array|string|null $extend Extend parameter from the request.
	 *
	 * @return bool True when full file metadata should be rendered.
	 */
	private static function shouldExtendFiles(array|string|null $extend): bool {
		if (is_string($extend) === true) {
			$extend = array_filter(array_map('trim', explode(',', $extend)));
		}

		$requested = ($extend ?? []);
		return in_array('@self.files', $requested, true) === true || in_array('_files', $requested, true) === true;
	}//end shouldExtendFiles()

	/**
	 * Attach the lightweight default for @self.files: a list of integer file IDs.
	 *
	 * Uses the renderRows batch cache when available (populated before the
	 * per-entity loop for list endpoints) to avoid per-row FileMapper queries.
	 * Falls back to a single-UUID FileMapper call for one-off renders (show paths).
	 *
	 * @param ObjectEntity $entity The entity to attach the lightweight file IDs to.
	 *
	 * @return ObjectEntity The same entity with $entity->setFiles($ids) applied.
	 */
	private function setLightweightFileIds(ObjectEntity $entity): ObjectEntity {
		$uuid = $entity->getUuid();
		if ($uuid === null) {
			$entity->setFiles([]);
			return $entity;
		}

		// Distinguish "UUID was in the batch and had zero files" from "UUID was not
		// in the batch at all". The batch cache is populated by renderRows()
		// with only the top-level page entity UUIDs; sub-entities reached via
		// relation extends are NOT in it. For a sub-entity we must fall through
		// to a single-UUID lookup, otherwise its `@self.files` would silently
		// emit `[]` even when the entity has attached files.
		if ($this->memo()->batchFileIds !== null && array_key_exists(key: $uuid, array: $this->memo()->batchFileIds) === true) {
			$entity->setFiles($this->memo()->batchFileIds[$uuid]);
			return $entity;
		}

		$idsByUuid = $this->readableFileIds(idsByUuid: $this->stores->files->fileMapper->getFileIdsForObjects([$uuid]));
		$entity->setFiles($idsByUuid[$uuid] ?? []);
		return $entity;
	}//end setLightweightFileIds()

	/**
	 * Add formatted files to the files array in the entity using FileMapper.
	 *
	 * This method retrieves files for an object using the FileMapper's getFilesForObject method,
	 * which handles both folder property lookup and UUID-based fallback search.
	 * The retrieved files are then formatted to match the FileService->formatFile() structure.
	 * Share information is now included directly from the FileMapper database query.
	 *
	 * @param ObjectEntity $object The entity to add the files to
	 *
	 * @return ObjectEntity The updated object with files information
	 *
	 * @throws \RuntimeException If multiple nodes are found for the object's uuid
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function renderFiles(ObjectEntity $object): ObjectEntity {
		// Use FileMapper to get files for the object (handles folder property and UUID fallback).
		$fileRecords = $this->withoutRestrictedFiles(fileRecords: $this->stores->files->fileMapper->getFilesForObject($object));

		// If no files found, set empty array and return.
		if (empty($fileRecords) === true) {
			$object->setFiles([]);
			return $object;
		}

		$labelsPerFile = $this->tagLabels(fileIds: array_map(fn ($f) => (string)$f['fileid'], $fileRecords));
		$formattedFiles = [];
		foreach ($fileRecords as $fileRecord) {
			$formattedFiles[] = $this->fileShape(fileRecord: $fileRecord, labels: $labelsPerFile[(string)$fileRecord['fileid']]);
		}

		$object->setFiles($formattedFiles);

		return $object;
	}//end renderFiles()

	/**
	 * The visible tag names of each file, by file id, loaded in two queries for all files.
	 *
	 * @param list<string> $fileIds The file ids
	 *
	 * @return array<string, list<string>>
	 */
	private function tagLabels(array $fileIds): array {
		// OCP declares this `array<string, list<string>>`, but file ids are
		// canonical numeric strings, so PHP coerces every key to INT on the way
		// in; PHP applies the same coercion on lookup, so `$tagIdsPerFile["123"]`
		// finds the row stored under 123.
		// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- PHPStan only reads @var from a /** */ block.
		/** @var array<int|string, list<string>> $tagIdsPerFile */
		$tagIdsPerFile = $this->stores->files->systemTagMapper->getTagIdsForObjects(objIds: $fileIds, objectType: 'files');
		$tagNames = $this->visibleTagNames(tagIdsPerFile: $tagIdsPerFile);

		$labels = [];
		foreach ($fileIds as $fileId) {
			$known = array_filter($tagIdsPerFile[$fileId] ?? [], fn ($tagId) => isset($tagNames[$tagId]));
			$labels[$fileId] = array_values(array_map(fn ($tagId) => $tagNames[$tagId], $known));
		}

		return $labels;
	}//end tagLabels()

	/**
	 * Get the tags associated with a file.
	 *
	 * This method implements the same logic as FileService->getFileTags() to retrieve
	 * tags associated with a file by its ID. It filters out internal 'object:' tags.
	 *
	 * @param string $fileId The ID of the file
	 *
	 * @psalm-return   list<string>
	 * @phpstan-return array<int, string>
	 *
	 * @return array List of file tags
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function getFileTags(string $fileId): array {
		// PERF-1: serve from the request-scoped batch cache when present (page render).
		if (array_key_exists($fileId, $this->memo()->fileTags) === true) {
			return $this->memo()->fileTags[$fileId];
		}

		$tagIds = $this->stores->files->systemTagMapper->getTagIdsForObjects(objIds: [$fileId], objectType: 'files');

		// PERF-1: back-fill the request cache.
		$this->memo()->fileTags[$fileId] = $this->fileTagNames(tagIds: ($tagIds[$fileId] ?? []));
		return $this->memo()->fileTags[$fileId];
	}//end getFileTags()

	/**
	 * The names of tags, without the internal `object:` tags.
	 *
	 * @param array<int, string> $tagIds The tag IDs.
	 *
	 * @return list<string> The names.
	 */
	private function fileTagNames(array $tagIds): array {
		if ($tagIds === []) {
			return [];
		}

		$tags = $this->stores->files->systemTagManager->getTagsByIds(tagIds: $tagIds);
		$names = array_map(static fn ($tag) => $tag->getName(), $tags);

		return array_values(array_filter($names, static fn ($name) => !str_starts_with($name, 'object:')));
	}//end fileTagNames()

	/**
	 * Hydrates file properties by replacing file IDs with actual file objects.
	 *
	 * This method processes object properties that are configured as file types in the schema,
	 * replacing stored file IDs with complete file objects for presentation. It handles both
	 * single file properties and arrays of files.
	 *
	 * @param ObjectEntity $entity The entity to process.
	 *
	 * @psalm-param   ObjectEntity $entity
	 * @phpstan-param ObjectEntity $entity
	 *
	 * @return ObjectEntity The entity with hydrated file properties.
	 *
	 * @psalm-return   ObjectEntity
	 * @phpstan-return ObjectEntity
	 *
	 * @throws Exception If schema or file operations fail.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) File property handling requires multiple type checks
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function renderFileProperties(ObjectEntity $entity): ObjectEntity {
		try {
			$this->hydrateFilesOf(entity: $entity);
		} catch (Exception $e) {
			// Rendering goes on with the entity as it is.
			$this->runtime->logger->warning(
				message: '[RenderObject] Could not render the file properties',
				context: [
					'uuid' => $entity->getUuid(),
					'exception' => $e->getMessage(),
				]
			);
		}//end try

		return $entity;
	}//end renderFileProperties()

	/**
	 * Hydrate the file properties of an entity; without a schema the entity stays as it is.
	 *
	 * @param ObjectEntity $entity The entity.
	 *
	 * @return void
	 */
	private function hydrateFilesOf(ObjectEntity $entity): void {
		$fileProperties = $this->filePropertiesOf(entity: $entity);
		if ($fileProperties === []) {
			return;
		}

		$objectData = self::withEmptyFileArrays(objectData: $entity->getObject(), fileProperties: $fileProperties);
		$entity->setObject(
			$this->hydrateFileValues(
				objectData: $objectData,
				files: new OwnFolderFiles(fileProperties: $fileProperties, ownFileIds: $this->ownFileIds(entity: $entity))
			)
		);
	}//end hydrateFilesOf()

	/**
	 * The file-typed properties of the entity's schema, empty when the schema is unknown.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 *
	 * @return array<string, array> The file property configurations, by name.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function filePropertiesOf(ObjectEntity $entity): array {
		$schema = $this->getSchema(id: $entity->getSchema());
		if ($schema === null) {
			return [];
		}

		return array_filter(
			$schema->getProperties(),
			fn (array $config): bool => $this->isFilePropertyConfig(propertyConfig: $config)
		);
	}//end filePropertiesOf()

	/**
	 * The ids of the files in an object's own folder, keyed by themselves.
	 *
	 * A file property only ever names one of these: a stored id outside the
	 * folder is not the object's file, so it renders as no file.
	 *
	 * @param ObjectEntity $entity The entity.
	 *
	 * @return array<int, int> The file ids, keyed by themselves.
	 */
	private function ownFileIds(ObjectEntity $entity): array {
		$uuid = $entity->getUuid();
		if ($uuid === null || $uuid === '') {
			return [];
		}

		$fileIds = ($this->memo()->ownFileIds[$uuid] ?? null);
		if ($fileIds === null) {
			$fileIds = ($this->stores->files->fileMapper->getFileIdsForObjects([$uuid])[$uuid] ?? []);
		}

		$fileIds = array_map('intval', $fileIds);

		return array_combine($fileIds, $fileIds);
	}//end ownFileIds()

	/**
	 * Object data in which every unset file array property is an empty array.
	 *
	 * @param array|null                          $objectData     The object data.
	 * @param array<string, array<string, mixed>> $fileProperties The file properties of the schema.
	 *
	 * @return array|null The object data.
	 */
	private static function withEmptyFileArrays(?array $objectData, array $fileProperties): ?array {
		foreach ($fileProperties as $propertyName => $propertyConfig) {
			if (($propertyConfig['type'] ?? '') === 'array') {
				$objectData[$propertyName] ??= [];
			}
		}

		return $objectData;
	}//end withEmptyFileArrays()

	/**
	 * Object data with its file properties hydrated; `@` properties and `id` stay as they are.
	 *
	 * Only the files in the object's own folder are hydrated; any other stored file id renders as no file.
	 *
	 * @param array|null     $objectData The object data.
	 * @param OwnFolderFiles $files      The file properties of the schema and the files in the object's folder.
	 *
	 * @return array|null The object data.
	 */
	private function hydrateFileValues(?array $objectData, OwnFolderFiles $files): ?array {
		foreach ($objectData ?? [] as $propertyName => $propertyValue) {
			if ($files->isFileKey(key: $propertyName) === true) {
				$objectData[$propertyName] = $this->hydrateFileProperty(
					propertyValue: $files->ownedPart(key: $propertyName, value: $propertyValue),
					propertyConfig: $files->config(key: $propertyName)
				);
			}
		}

		return $objectData;
	}//end hydrateFileValues()

	/**
	 * Checks if a property configuration indicates a file property.
	 *
	 * @param array $propertyConfig The property configuration from schema.
	 *
	 * @psalm-param   array<string, mixed> $propertyConfig
	 * @phpstan-param array<string, mixed> $propertyConfig
	 *
	 * @return bool True if this is a file property configuration.
	 *
	 * @psalm-return   bool
	 * @phpstan-return bool
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function isFilePropertyConfig(array $propertyConfig): bool {
		$type = ($propertyConfig['type'] ?? '');
		return $type === 'file' || ($type === 'array' && ($propertyConfig['items']['type'] ?? '') === 'file');
	}//end isFilePropertyConfig()

	/**
	 * Hydrates a file property by replacing file IDs with file objects or base64 content.
	 *
	 * If the property config has `format: base64`, returns the file content as a base64
	 * data URI string. Otherwise, returns the file metadata object with URLs.
	 *
	 * The value holds only the object's own files already (OwnFolderFiles::ownedPart()).
	 *
	 * @param mixed $propertyValue  The property value (file ID or array of file IDs).
	 * @param array $propertyConfig The property configuration from schema.
	 *
	 * @psalm-param   mixed $propertyValue
	 * @psalm-param   array<string, mixed> $propertyConfig
	 * @phpstan-param mixed $propertyValue
	 * @phpstan-param array<string, mixed> $propertyConfig
	 *
	 * @return mixed The hydrated property value (file object, base64 string, or array).
	 *
	 * @psalm-return   mixed
	 * @phpstan-return mixed
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function hydrateFileProperty($propertyValue, array $propertyConfig) {
		if (($propertyConfig['type'] ?? '') === 'array') {
			return $this->hydrateFileArray(
				propertyValue: $propertyValue,
				base64: $this->embedsBase64(fileConfig: ($propertyConfig['items'] ?? []))
			);
		}

		if (is_numeric($propertyValue) === false) {
			// Not a file ID (or a file outside the object's folder, already null).
			return $propertyValue;
		}

		return $this->hydrateFileId(fileId: $propertyValue, base64: $this->embedsBase64(fileConfig: $propertyConfig));
	}//end hydrateFileProperty()

	/**
	 * Whether a file property renders as base64 content.
	 *
	 * PERF-11: never embed base64 file content on a list/collection (page) render:
	 * reading whole files into memory per file per row blows up peak memory. On a
	 * page render the lightweight file reference is used instead; the full base64
	 * content is still produced on single-object GETs (size-capped).
	 *
	 * @param array<string, mixed> $fileConfig The configuration of the file itself.
	 *
	 * @return bool
	 */
	private function embedsBase64(array $fileConfig): bool {
		return ($fileConfig['format'] ?? '') === 'base64' && $this->pageRenderActive() === false;
	}//end embedsBase64()

	/**
	 * The files of an array property; a value that is not an array stays as it is.
	 *
	 * @param mixed $propertyValue The file IDs, all in the object's own folder.
	 * @param bool  $base64        Whether to render base64 content.
	 *
	 * @return mixed The readable files.
	 */
	private function hydrateFileArray($propertyValue, bool $base64) {
		if (is_array($propertyValue) === false) {
			return $propertyValue;
		}

		$hydrated = array_map(
			fn ($fileId) => $this->hydrateFileId(fileId: $fileId, base64: $base64),
			array_values($propertyValue)
		);

		return array_values(array_filter($hydrated, static fn ($file): bool => $file !== null));
	}//end hydrateFileArray()

	/**
	 * One file as base64 content or as a file object.
	 *
	 * @param mixed $fileId The file ID.
	 * @param bool  $base64 Whether to render base64 content.
	 *
	 * @return array|string|null The file, or null when it cannot be read.
	 */
	private function hydrateFileId($fileId, bool $base64): array|string|null {
		if ($base64 === true) {
			return $this->getFileAsBase64(fileId: $fileId);
		}

		return $this->getFileObject(fileId: $fileId);
	}//end hydrateFileId()

	/**
	 * Gets a file's content as a base64 data URI string.
	 *
	 * @param mixed $fileId The file ID to retrieve.
	 *
	 * @return string|null The base64 data URI or null if file not found.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function getFileAsBase64($fileId): ?string {
		try {
			$file = $this->readableFile(fileId: (int)$fileId);
			if ($file === null || $this->exceedsBase64Cap(file: $file, fileId: (int)$fileId) === true) {
				return null;
			}

			return self::dataUriOf(file: $file);
		} catch (Exception $e) {
			return null;
		}//end try
	}//end getFileAsBase64()

	/**
	 * A file's content as a data URI.
	 *
	 * @param mixed $file The file.
	 *
	 * @return string|null The data URI, or null for a file without content.
	 */
	private static function dataUriOf($file): ?string {
		$fileContent = $file->getContent();
		if ($fileContent === null || $fileContent === '') {
			return null;
		}

		return 'data:' . ($file->getMimeType() ?? 'application/octet-stream') . ';base64,' . base64_encode($fileContent);
	}//end dataUriOf()

	/**
	 * The file behind an ID, when the reader may read it.
	 *
	 * @param int $fileId The file ID.
	 *
	 * @return mixed The file, or null.
	 */
	private function readableFile(int $fileId) {
		if ($fileId <= 0 || $this->withoutRestrictedFiles(fileRecords: [['fileid' => $fileId]]) === []) {
			return null;
		}

		return $this->stores->files->fileService->getFileById($fileId);
	}//end readableFile()

	/**
	 * Whether a file is over the size embedded as base64.
	 *
	 * PERF-11: a single oversized attachment must not exhaust memory, also on the
	 * single-object path. The caller still has the file reference through the
	 * non-base64 path and @self.files. A size that cannot be read counts as under
	 * the cap, and getContent() decides.
	 *
	 * @param mixed $file   The file.
	 * @param int   $fileId The file ID.
	 *
	 * @return bool
	 */
	private function exceedsBase64Cap($file, int $fileId): bool {
		$fileSize = $this->fileSizeOf(file: $file);
		if ($fileSize <= self::MAX_BASE64_BYTES) {
			return false;
		}

		$this->runtime->logger->warning(
			message: '[RenderObject] Refusing to base64-embed oversized file',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'size' => $fileSize, 'cap' => self::MAX_BASE64_BYTES]
		);
		return true;
	}//end exceedsBase64Cap()

	/**
	 * The size of a file.
	 *
	 * @param mixed $file The file.
	 *
	 * @return int The size in bytes, 0 when it cannot be read.
	 */
	private function fileSizeOf($file): int {
		try {
			return (int)$file->getSize();
		} catch (\Throwable $sizeError) {
			$this->runtime->logger->debug(
				'[RenderObject] Could not determine file size for base64 cap: ' . $sizeError->getMessage()
			);
			return 0;
		}
	}//end fileSizeOf()

	/**
	 * Hydrates metadata (@self) from file properties after they've been converted to file objects.
	 *
	 * This method extracts metadata like image URLs from file properties that have been
	 * hydrated with accessUrl, downloadUrl, etc.
	 *
	 * @param ObjectEntity $entity The entity to hydrate metadata for.
	 *
	 * @return ObjectEntity The entity with hydrated metadata.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Metadata extraction requires multiple conditional checks
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function hydrateMetadataFromFileProperties(ObjectEntity $entity): ObjectEntity {
		try {
			$this->applyObjectImage(entity: $entity);
		} catch (\Exception $e) {
			// Rendering goes on with the entity as it is.
			$this->runtime->logger->warning(
				message: '[RenderObject] Could not hydrate the image metadata from file properties',
				context: [
					'uuid' => $entity->getUuid(),
					'exception' => $e->getMessage(),
				]
			);
		}//end try

		return $entity;
	}//end hydrateMetadataFromFileProperties()

	/**
	 * Set the entity's image from the file property its schema names as `objectImageField`, if any.
	 *
	 * @param ObjectEntity $entity The entity.
	 *
	 * @return void
	 */
	private function applyObjectImage(ObjectEntity $entity): void {
		$schema = $this->getSchema(id: $entity->getSchema());
		$imageField = ($schema?->getConfiguration()['objectImageField'] ?? null);
		if (empty($imageField) === true) {
			return;
		}

		$value = $this->getValueFromPath(data: $entity->getObject(), path: $imageField);
		$entity->setImage(self::fileUrlOf(value: $value));
	}//end applyObjectImage()

	/**
	 * The URL of a file object, preferring its download URL.
	 *
	 * @param mixed $value The value of the image field.
	 *
	 * @return mixed The URL, or null for a value that is not a file object.
	 */
	private static function fileUrlOf($value): mixed {
		if (is_array($value) === false) {
			return null;
		}

		return ($value['downloadUrl'] ?? $value['accessUrl'] ?? null);
	}//end fileUrlOf()

	/**
	 * Helper method to get a value from a nested path in an array.
	 *
	 * @param array $data The data array.
	 * @param string $path The path (e.g., 'logo' or 'nested.field').
	 *
	 * @return mixed|null The value at the path or null if not found.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function getValueFromPath(array $data, string $path) {
		$keys = explode('.', $path);
		$value = $data;

		foreach ($keys as $key) {
			if (is_array($value) === false || (($value[$key] ?? null) === null)) {
				return null;
			}

			$value = $value[$key];
		}

		return $value;
	}//end getValueFromPath()

	/**
	 * Gets a file object by its ID using the FileService.
	 *
	 * @param mixed $fileId The file ID to retrieve.
	 *
	 * @psalm-param mixed $fileId
	 *
	 * @phpstan-param mixed $fileId
	 *
	 * @return (int|null|string[])[]|null
	 *
	 * @psalm-return   array{id: numeric-string, path: string, title: string,
	 *     accessUrl: null|string, downloadUrl: null|string, type: string,
	 *     extension: string, size: int, hash: string, published: null|string,
	 *     modified: int|null, labels: list<string>}|null
	 * @phpstan-return array<string, mixed>|null
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function getFileObject($fileId): ?array {
		try {
			if ($this->mayServeFile(fileId: $fileId) === false) {
				return null;
			}

			return $this->cachedFileObject(fileId: (string)$fileId);
		} catch (Exception $e) {
			return null;
		}//end try
	}//end getFileObject()

	/**
	 * Whether a value is a file ID the reader may read.
	 *
	 * The batch cache is the same for every caller; the restriction is not.
	 *
	 * @param mixed $fileId The value.
	 *
	 * @return bool
	 */
	private function mayServeFile(mixed $fileId): bool {
		if (is_numeric($fileId) === false && is_string($fileId) === false) {
			return false;
		}

		return $this->withoutRestrictedFiles(fileRecords: [['fileid' => (string)$fileId]]) !== [];
	}//end mayServeFile()

	/**
	 * A file object from the request-scoped batch cache, back-filling it on a miss (PERF-1).
	 *
	 * @param string $fileId The file ID.
	 *
	 * @return array|null The file object, or null when there is no such file.
	 */
	private function cachedFileObject(string $fileId): ?array {
		if (array_key_exists($fileId, $this->memo()->fileObjects) === false) {
			$this->memo()->fileObjects[$fileId] = $this->loadFileObject(fileId: $fileId);
		}

		return $this->memo()->fileObjects[$fileId];
	}//end cachedFileObject()

	/**
	 * A file's record, formatted.
	 *
	 * @param string $fileId The file ID.
	 *
	 * @return array|null The file object, or null when there is no such file.
	 */
	private function loadFileObject(string $fileId): ?array {
		$fileRecord = $this->stores->files->fileMapper->getFile((int)$fileId);
		if (empty($fileRecord) === true) {
			return null;
		}

		return $this->formatFileRecord(fileRecord: $fileRecord);
	}//end loadFileObject()

	/**
	 * The file records without the restricted files the caller is not admitted to.
	 *
	 * Without a container (legacy fixtures) nothing is filtered.
	 *
	 * @param array<int, array<string, mixed>> $fileRecords FileMapperInterface records carrying `fileid`.
	 *
	 * @return array<int, array<string, mixed>> The readable records.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-openregister-file-path-honours-the-restriction-req-pfrr-003
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-areas-reference-only-lower-areas
	 */
	private function withoutRestrictedFiles(array $fileRecords): array {
		if ($this->runtime->container === null || $fileRecords === []) {
			return $fileRecords;
		}

		$verdicts = $this->runtime->container->get(FileReadRestrictionInterface::class)->readable(
			fileIds: array_map(static fn (array $record): int => (int)($record['fileid'] ?? 0), $fileRecords)
		);

		return array_values(
			array_filter(
				$fileRecords,
				static fn (array $record): bool => ($verdicts[(int)($record['fileid'] ?? 0)] ?? false) === true
			)
		);
	}//end withoutRestrictedFiles()

	/**
	 * The file ids per object without the restricted files the caller is not admitted to.
	 *
	 * All objects are judged in one lookup, so a page costs one guard call.
	 *
	 * @param array<string, array<int, int>> $idsByUuid The file ids, by object UUID.
	 *
	 * @return array<string, array<int, int>> The readable file ids, by object UUID.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-openregister-file-path-honours-the-restriction-req-pfrr-003
	 */
	private function readableFileIds(array $idsByUuid): array {
		$records = array_map(
			static fn (int $fileId): array => ['fileid' => $fileId],
			array_merge(...array_values($idsByUuid))
		);
		$readable = array_flip(array_column($this->withoutRestrictedFiles(fileRecords: $records), 'fileid'));

		return array_map(
			static fn (array $fileIds): array => array_values(
				array_filter($fileIds, static fn (int $fileId): bool => isset($readable[$fileId]))
			),
			$idsByUuid
		);
	}//end readableFileIds()

	/**
	 * Format a raw FileMapper file record into the rendered file object shape (PERF-1).
	 *
	 * Shared by getFileObject() and the page-level batch prefetch so both paths emit
	 * an identical structure.
	 *
	 * @param array $fileRecord The raw file record from FileMapperInterface
	 *
	 * @return array The formatted file object (same structure as renderFiles()).
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function formatFileRecord(array $fileRecord): array {
		return $this->fileShape(fileRecord: $fileRecord, labels: $this->getFileTags(fileId: (string)$fileRecord['fileid']));
	}//end formatFileRecord()

	/**
	 * The rendered shape of one file record with its labels.
	 *
	 * @param array<string, mixed> $fileRecord The raw file record from FileMapperInterface
	 * @param list<string>         $labels     The file's tag names
	 *
	 * @return array<string, mixed>
	 */
	private function fileShape(array $fileRecord, array $labels): array {
		return [
			'id' => (string)$fileRecord['fileid'],
			'path' => $fileRecord['path'],
			'title' => $fileRecord['name'],
			'accessUrl' => $fileRecord['accessUrl'] ?? null,
			'downloadUrl' => $fileRecord['downloadUrl'] ?? null,
			...self::fileProperties(fileRecord: $fileRecord),
			'labels' => $labels,
		];
	}//end fileShape()

	/**
	 * The content properties of a file record.
	 *
	 * @param array<string, mixed> $fileRecord The file record.
	 *
	 * @return array<string, mixed>
	 */
	private static function fileProperties(array $fileRecord): array {
		return [
			'type' => $fileRecord['mimetype'] ?? 'application/octet-stream',
			'extension' => pathinfo($fileRecord['name'], PATHINFO_EXTENSION),
			'size' => (int)$fileRecord['size'],
			'hash' => $fileRecord['etag'] ?? '',
			'published' => $fileRecord['published'] ?? null,
			'modified' => $fileRecord['mtime'] ?? null,
		];
	}//end fileProperties()

	/**
	 * Renders an entity with optional extensions and filters.
	 *
	 * This method takes an ObjectEntity and applies extensions and filters to it.
	 * It maintains the object's structure while allowing for property extension
	 * and filtering based on the provided parameters. Additionally, it accepts
	 * preloaded registers, schemas, and objects to enhance rendering performance.
	 *
	 * @param ObjectEntity $entity The entity to render
	 * @param array|string|null $_extend Properties to extend the entity with
	 * @param int $depth The depth level for nested rendering
	 * @param array|null $filter Filters to apply to the rendered entity
	 * @param array|null $fields Specific fields to include in the output
	 * @param array|null $unset Properties to remove from the rendered entity
	 * @param array|null $registers Preloaded registers to use
	 * @param array|null $schemas Preloaded schemas to use
	 * @param array|null $objects Preloaded objects to use
	 * @param array|null $visitedIds All ids we already handled
	 * @param bool $_rbac Whether to apply RBAC checks (default: true).
	 * @param bool $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity The rendered entity with applied extensions and filters
	 *
	 * @deprecated Since this release; removed in the next major. Call render() with a RenderRequest instead.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Required for flexible rendering options
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)    RBAC and multitenancy flags control security behavior
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function renderEntity(
		ObjectEntity $entity,
		array|string|null $_extend = [],
		int $depth = 0,
		array|null $filter = [],
		array|null $fields = [],
		array|null $unset = [],
		array|null $registers = [],
		array|null $schemas = [],
		array|null $objects = [],
		array|null $visitedIds = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): ObjectEntity {
		$selection = new RenderSelection(extend: $_extend, filter: $filter, fields: $fields, unset: $unset);
		$preloads  = new RenderPreloads(registers: $registers, schemas: $schemas, objects: $objects);
		$request   = new RenderRequest(selection: $selection, preloads: $preloads, path: new RenderPath(depth: $depth, visitedIds: $visitedIds));
		return $this->render(entity: $entity, request: $request, _rbac: $_rbac, _multitenancy: $_multitenancy);
	}//end renderEntity()

	/**
	 * Render an entity with the extensions, filters and field selection a request asks for.
	 *
	 * @param ObjectEntity  $entity        The entity to render
	 * @param RenderRequest $request       The selection, the preloaded registers, schemas and objects, and the path
	 * @param bool          $_rbac         Whether to apply RBAC checks (default: true).
	 * @param bool          $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity The rendered entity with applied extensions and filters
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) RBAC and multitenancy flags control security behavior
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function render(ObjectEntity $entity, RenderRequest $request, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
		if (self::isVisited(entity: $entity, visitedIds: $request->path->visitedIds) === true) {
			// @psalm-suppress NullableReturnStatement - setObject() returns $this (ObjectEntity) despite void annotation
			$entity->setObject(['@circular' => true, 'id' => $entity->getUuid()]);
			return $entity;
		}

		if ($request->path->depth === 0) {
			$this->applyReadRule(rbac: $_rbac, multitenancy: $_multitenancy);
		}

		$context = new RenderContext(
			self::withIdentitySelection(selection: $request->selection), $request->preloads,
			new RenderPath($request->path->depth, self::withVisitedId(entity: $entity, visitedIds: $request->path->visitedIds)), $_rbac
		);
		$this->primeRenderCaches(context: $context);

		return $this->markRendered(rendered: $this->renderWithContext(entity: $entity, context: $context));
	}//end render()

	/**
	 * The selection with the identity fields added when the caller selected fields.
	 *
	 * @param RenderSelection $selection The caller's selection
	 *
	 * @return RenderSelection
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function withIdentitySelection(RenderSelection $selection): RenderSelection {
		return new RenderSelection(
			extend: $selection->extend,
			filter: $selection->filter,
			fields: self::withIdentityFields(fields: $selection->fields),
			unset: $selection->unset
		);
	}//end withIdentitySelection()

	/**
	 * Remember that an entity went through a render, so `@self.objects` can tell it from a loaded one.
	 *
	 * @param ObjectEntity $rendered The rendered entity
	 *
	 * @return ObjectEntity The same entity
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function markRendered(ObjectEntity $rendered): ObjectEntity {
		$this->renderedEntities ??= new WeakMap();
		$this->renderedEntities[$rendered] = true;

		return $rendered;
	}//end markRendered()

	/**
	 * Render an entity once its options are gathered in a RenderContext.
	 *
	 * Caller-controlled projection (`fields`, `filter`, `unset`) runs before the
	 * write-only redaction, so none of it can widen what is redacted.
	 *
	 * @param ObjectEntity  $entity  The entity to render
	 * @param RenderContext $context The render options
	 *
	 * @return ObjectEntity The rendered entity
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function renderWithContext(ObjectEntity $entity, RenderContext $context): ObjectEntity {
		$run = new RenderRun(entity: $this->hydrateEntityFiles(entity: $entity, extend: $context->selection->extend), context: $context);

		// The object before any caller-supplied projection. The lifecycle state's
		// field rules are resolved against this, so `?fields=onderwerp` cannot change
		// which rules apply by hiding the lifecycle field from the resolver.
		$unprojectedData = $run->entity->getObject();

		$run->data = $unprojectedData;
		$run->data = $this->applyFieldSelection(run: $run);
		if (self::matchesFilter(objectData: $run->data, filter: $context->selection->filter) === false) {
			$run->entity->setObject([]);
			return $run->entity;
		}

		$this->transformAndExtend(run: $run, context: $context);

		return $this->finishRender(run: $run, unprojectedData: $unprojectedData);
	}//end renderWithContext()

	/**
	 * Unset, redact and inverse the run's data, then apply the normalised extends to it.
	 *
	 * @param RenderRun $run The render run, updated in place.
	 * @param RenderContext $context The render context of the call.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function transformAndExtend(RenderRun $run, RenderContext $context): void {
		$run->data = $this->applyUnset(run: $run);
		$run->data = $this->redactWriteOnlyForRbac(run: $run);
		$run->data = $this->applyInversedProperties(run: $run);

		$run->context = $context->withExtend(self::normalizeExtend(extend: $context->selection->extend, objectData: $run->data));
		$run->data    = $this->applyExtensions(run: $run);
		$this->enrichLinkedEntities(entity: $run->entity, extend: $run->context->selection->extend);
	}//end transformAndExtend()

	/**
	 * Apply the read boundary, the presentation steps and the render markers.
	 *
	 * @param RenderRun $run             The render, with the data after projection and extension
	 * @param array     $unprojectedData The object data before caller projection
	 *
	 * @return ObjectEntity The rendered entity
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function finishRender(RenderRun $run, array $unprojectedData): ObjectEntity {
		$this->applyReadBoundary(run: $run, unprojectedData: $unprojectedData);

		$run->schema = $this->getSchema(id: $run->entity->getSchema());
		$run->data   = $this->resolveRenderTranslations(run: $run);
		$run->data   = $this->applyRequestedCalculations(run: $run);
		$run->data   = $this->applyTemporalValues(run: $run);
		$run->data   = $this->applyLens(run: $run);

		$run->entity->setObject($run->data);
		$this->applyRenderMarkers(run: $run);
		$this->attachConfidentiality(run: $run, unprojectedData: $unprojectedData);

		return $run->entity;
	}//end finishRender()

	/**
	 * Annotate the rendered entity with its confidentiality, judged on the stored data.
	 *
	 * @param RenderRun $run             The render, with the entity and its schema
	 * @param array     $unprojectedData The object data before caller projection
	 *
	 * @return void
	 */
	private function attachConfidentiality(RenderRun $run, array $unprojectedData): void {
		(new RecordAnnotations(logger: $this->runtime->logger))->attachConfidentiality(
			entity: $run->entity,
			reading: new ConfidentialityReading(schema: $run->schema, stored: $unprojectedData)
		);
	}//end attachConfidentiality()

	/**
	 * The read boundary: read-time values, the unreadable strip, field rules, decryption and reveal masks.
	 *
	 * @param RenderRun $run             The render, with the data after projection and extension
	 * @param array     $unprojectedData The object data before caller projection
	 *
	 * @return void
	 */
	private function applyReadBoundary(RenderRun $run, array $unprojectedData): void {
		$run->schema = $this->getSchema(id: $run->entity->getSchema());
		$run->data   = $this->applyReadTimeValues(run: $run);

		$run->schema ??= $this->getSchema(id: $run->entity->getSchema());
		$run->data     = $this->stripUnreadableProperties(run: $run);

		// Publish the lifecycle state's field rules beside the object. It runs after
		// the strip because the two must agree: what was just removed is what
		// `hidden` names. StateFieldRuleListener still enforces them on save.
		$this->attachFieldRules(run: $run, stored: $unprojectedData);
		$this->attachReadOnlyProperties(run: $run, stored: $unprojectedData);

		$run->data = $this->decryptRenderedProperties(schema: $run->schema, objectData: $run->data);

		// Explicit-reveal values leave masked on every read, admins and `_rbac: false` included,
		// after decryption so the mask is of the value and not of its ciphertext.
		$run->data = $this->maskRenderedReveals(read: new EntityRead(entity: $run->entity, schema: $run->schema), objectData: $run->data);
	}//end applyReadBoundary()

	/**
	 * Add preloaded registers, schemas and objects to the render caches.
	 *
	 * @param RenderContext $context The render options, with the preloaded registers, schemas and objects
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function primeRenderCaches(RenderContext $context): void {
		self::primeCache(cache: $this->registersCache, entries: $context->preloads->registers);
		self::primeCache(cache: $this->schemasCache, entries: $context->preloads->schemas);
		self::primeCache(cache: $this->objectsCache, entries: $context->preloads->objects);
	}//end primeRenderCaches()

	/**
	 * Add preloaded entries to one render cache.
	 *
	 * @param array      $cache   The cache, changed in place
	 * @param array|null $entries The preloaded entries keyed by id
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function primeCache(array &$cache, ?array $entries): void {
		foreach ($entries ?? [] as $id => $entry) {
			$cache[$id] = $entry;
		}
	}//end primeCache()

	/**
	 * Whether this entity was already rendered on the current path.
	 *
	 * @param ObjectEntity $entity     The entity being rendered
	 * @param array|null   $visitedIds The uuids already rendered on this path
	 *
	 * @return bool
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function isVisited(ObjectEntity $entity, ?array $visitedIds): bool {
		$key = self::visitKey(object: $entity);
		return $key !== null && in_array($key, $visitedIds ?? [], true) === true;
	}//end isVisited()

	/**
	 * The key an object is known by on a render path: its uuid, or, when its
	 * identifier is not a uuid, the identifier qualified by its schema.
	 *
	 * A record served by an object-source provider (a virtual register over a
	 * database table) is identified by the table's key, so a permit and its
	 * applicant can both be `1`. Keyed on the bare identifier, the applicant
	 * read as the permit visited again and was rendered as a cycle.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null The key, or null when the object has no identifier.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private static function visitKey(ObjectEntity $object): ?string {
		$uuid = $object->getUuid();
		if ($uuid === null || $uuid === '') {
			return null;
		}

		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $uuid) === 1) {
			return $uuid;
		}

		return 'schema:'.(string) $object->getSchema().':'.$uuid;
	}//end visitKey()

	/**
	 * The visited ids with this entity's uuid added, when it has one.
	 *
	 * @param ObjectEntity $entity     The entity being rendered
	 * @param array|null   $visitedIds The uuids already rendered on this path
	 *
	 * @return array|null
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function withVisitedId(ObjectEntity $entity, ?array $visitedIds): ?array {
		$key = self::visitKey(object: $entity);
		if ($key !== null) {
			$visitedIds[] = $key;
		}

		return $visitedIds;
	}//end withVisitedId()

	/**
	 * The requested fields plus `@self` and `id`, which a selection always keeps.
	 *
	 * @param array|null $fields The requested fields
	 *
	 * @return array|null The fields unchanged when none were requested
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function withIdentityFields(?array $fields): ?array {
		if (empty($fields) === true) {
			return $fields;
		}

		$fields[] = '@self';
		$fields[] = 'id';

		return $fields;
	}//end withIdentityFields()

	/**
	 * Attach file data to the entity.
	 *
	 * `@self.files` is opt-in via _extend (capability files-render-extension): by
	 * default the entity carries a lightweight list of file ids, and
	 * `_extend[]=@self.files`, `_extend[]=_files` or `_extend[]=all` give full
	 * file metadata. File properties and the metadata derived from them are
	 * hydrated either way.
	 *
	 * @param ObjectEntity      $entity The entity to hydrate
	 * @param array|string|null $extend The extend parameter
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function hydrateEntityFiles(ObjectEntity $entity, array|string|null $extend): ObjectEntity {
		if (self::shouldExtendFiles(extend: $extend) === true) {
			$entity = $this->renderFiles(object: $entity);
		}

		if (self::shouldExtendFiles(extend: $extend) === false) {
			$entity = $this->setLightweightFileIds(entity: $entity);
		}

		$entity = $this->renderFileProperties(entity: $entity);

		return $this->hydrateMetadataFromFileProperties(entity: $entity);
	}//end hydrateEntityFiles()

	/**
	 * Keep only the requested fields that hold a non-null value.
	 *
	 * The requested fields come from the run's selection, `@self` and `id` included.
	 *
	 * @param RenderRun $run The render
	 *
	 * @return array The selected data, or the data unchanged when no fields were requested
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyFieldSelection(RenderRun $run): array {
		$fields = $run->context->selection->fields;
		if (empty($fields) === true) {
			return $run->data;
		}

		$filteredData = [];
		foreach ($fields as $field) {
			if (($run->data[$field] ?? null) !== null) {
				$filteredData[$field] = $run->data[$field];
			}
		}

		$run->entity->setObject($filteredData);

		return $filteredData;
	}//end applyFieldSelection()

	/**
	 * Whether the object matches every filter it holds a non-null value for.
	 *
	 * @param array      $objectData The object data
	 * @param array|null $filter     Property values the object must match
	 *
	 * @return bool
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function matchesFilter(array $objectData, ?array $filter): bool {
		foreach ($filter ?? [] as $key => $value) {
			if (($objectData[$key] ?? null) !== null && $objectData[$key] !== $value) {
				return false;
			}
		}

		return true;
	}//end matchesFilter()

	/**
	 * Remove the named properties from the response.
	 *
	 * @param RenderRun $run The render; its selection names the properties to remove
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyUnset(RenderRun $run): array {
		$objectData = $run->data;
		if (empty($run->context->selection->unset) === true) {
			return $objectData;
		}

		foreach ($run->context->selection->unset as $property) {
			if (($objectData[$property] ?? null) !== null) {
				unset($objectData[$property]);
			}
		}

		$run->entity->setObject($objectData);

		return $objectData;
	}//end applyUnset()

	/**
	 * Redact write-only properties on an access-controlled read (openregister#380, ocon#147).
	 *
	 * Runs after every caller-controlled projection (`fields`, `filter`, `unset`)
	 * so none of them can widen it. `writeOnly` is JSON Schema's word for "may be
	 * sent by the client, never returned by the server"; a property is affected only
	 * once its schema marks it so.
	 *
	 * Gated on `$rbac`: a `_rbac: false` caller is trusted internal code (the
	 * synchronisation engine, the credential engine, configuration import/export)
	 * that needs the full object. The `relations` search-index copy, surfaced as
	 * `@self.relations`, is redacted too, because it mirrors every scalar property.
	 *
	 * @param RenderRun $run The render; its context's rbac flag says whether access control applies
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function redactWriteOnlyForRbac(RenderRun $run): array {
		$objectData = $run->data;
		$writeOnly  = $this->writeOnlyToRedact(run: $run);
		if (empty($writeOnly) === true) {
			return $objectData;
		}

		$redacted = self::withoutKeys(data: $objectData, keys: $writeOnly);
		if ($redacted !== $objectData) {
			$run->entity->setObject($redacted);
		}

		self::redactRelations(entity: $run->entity, writeOnly: $writeOnly);

		return $redacted;
	}//end redactWriteOnlyForRbac()

	/**
	 * The write-only properties to redact: none when RBAC is off for the run or its data is empty.
	 *
	 * @param RenderRun $run The render run.
	 *
	 * @return array The write-only property names.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function writeOnlyToRedact(RenderRun $run): array {
		if ($run->context->rbac !== true || empty($run->data) === true) {
			return [];
		}

		return $this->getWriteOnlyProperties(schemaId: $run->entity->getSchema());
	}//end writeOnlyToRedact()

	/**
	 * Remove write-only properties from an entity's `relations` search-index copy.
	 *
	 * @param ObjectEntity $entity    The entity being rendered
	 * @param array        $writeOnly The write-only property names
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function redactRelations(ObjectEntity $entity, array $writeOnly): void {
		$relations = $entity->getRelations();
		if (is_array($relations) === false || empty($relations) === true) {
			return;
		}

		$redactedRelations = self::withoutKeys(data: $relations, keys: $writeOnly);
		if ($redactedRelations !== $relations) {
			$entity->setRelations($redactedRelations);
		}
	}//end redactRelations()

	/**
	 * The data without the given keys.
	 *
	 * @param array $data The data
	 * @param array $keys The keys to remove
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function withoutKeys(array $data, array $keys): array {
		foreach ($keys as $key) {
			if (array_key_exists($key, $data) === true) {
				unset($data[$key]);
			}
		}

		return $data;
	}//end withoutKeys()

	/**
	 * Populate inversed properties, only when an inverse property is extended.
	 *
	 * Inverse lookups search all magic tables, so they run only on request.
	 *
	 * @param RenderRun $run The render
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyInversedProperties(RenderRun $run): array {
		$context = $run->context;
		if ($context->path->depth >= 10 || empty($context->selection->extend) === true) {
			return $run->data;
		}

		if ($this->extendsInverseProperty(entity: $run->entity, extend: $context->selection->extend) === false) {
			return $run->data;
		}

		return $this->inverseRelations()->handleInversedProperties(entity: $run->entity, objectData: $run->data);
	}//end applyInversedProperties()

	/**
	 * Set the read rule of a top-level render; what it extends stays under that rule.
	 *
	 * The object caches hold what one rule admitted, so a change empties them.
	 *
	 * @param bool $rbac         False for a trusted read.
	 * @param bool $multitenancy False for a read across organisations.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function applyReadRule(bool $rbac, bool $multitenancy): void {
		if ($this->extendReads()->applyRule(rbac: $rbac, multitenancy: $multitenancy) === true) {
			$this->inverseSupport()->objects->cache->clear();
			$this->objectsCache = [];
		}
	}//end applyReadRule()

	/**
	 * The read rule of the current render.
	 *
	 * @return ExtendTargetReads
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function extendReads(): ExtendTargetReads {
		$this->extendTargetReads ??= new ExtendTargetReads(
			mapper: $this->stores->mappers->catalog->tables(),
			mayRead: fn (ObjectEntity $object): bool => $this->mayReadInverse(object: $object)
		);

		return $this->extendTargetReads;
	}//end extendReads()

	/**
	 * The extend targets the caller may read.
	 *
	 * The preload behind an extend applies no access rule. Filtering here, before the
	 * objects are cached, keeps them out of the extended property and out of
	 * `@self.objects`. Without a container (legacy fixtures) nothing is filtered.
	 *
	 * @param ObjectEntity[] $objects The objects found.
	 *
	 * @return ObjectEntity[] The readable objects.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function readableExtendTargets(array $objects): array {
		$scope = (new SystemOperationContext());
		if ($this->runtime->container === null || $this->extendReads()->checked() === false || $scope->isActive() === true) {
			return $objects;
		}

		return $this->extendReads()->readable(objects: $objects);
	}//end readableExtendTargets()

	/**
	 * Keep the readable preloaded objects in the objects cache and note the others as refused.
	 *
	 * @param ObjectEntity[] $objects The objects the preload found.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function cacheExtendTargets(array $objects): void {
		$readable = $this->readableExtendTargets(objects: $objects);
		foreach ($readable as $object) {
			$this->objectsCache[$object->getUuid()] = $object;
			$this->objectsCache[$object->getId()] = $object;
		}

		foreach ($objects as $object) {
			if (in_array($object, $readable, true) === false) {
				$this->extendReads()->refuse(id: (string)$object->getUuid());
			}
		}
	}//end cacheExtendTargets()

	/**
	 * The inverse results the caller may read.
	 *
	 * The lookups filter on organisation only. Filtering here, where the objects are
	 * loaded, keeps them out of the inverse property and out of `@self.objects`.
	 * Without a container (legacy fixtures) nothing is filtered.
	 *
	 * @param ObjectEntity[] $objects The objects that point back.
	 *
	 * @return ObjectEntity[] The readable objects.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function readableInverseObjects(array $objects): array {
		if ($this->runtime->container === null || $this->extendReads()->checked() === false) {
			return $objects;
		}

		return array_values(array_filter($objects, fn (ObjectEntity $object): bool => $this->mayReadInverse(object: $object)));
	}//end readableInverseObjects()

	/**
	 * Whether the caller may read one inverse result; a failed check answers no.
	 *
	 * @param ObjectEntity $object The object that points back.
	 *
	 * @return bool True when the caller may read it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function mayReadInverse(ObjectEntity $object): bool {
		try {
			$schema = $this->getSchema(id: $object->getSchema());
			if ($schema === null) {
				return false;
			}

			return $this->runtime->container->get(PermissionHandlerInterface::class)->hasPermission(
				ask: self::inverseReadAsk(schema: $schema, object: $object)
			);
		} catch (\Throwable $e) {
			$this->logRenderFailure(failure: 'inverse read check failed for '.(string) $object->getUuid(), error: $e);
			return false;
		}
	}//end mayReadInverse()

	/**
	 * The read permission ask for an inverse-related object, with its owner when that is a string.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The related object.
	 *
	 * @return PermissionAsk The ask.
	 */
	private static function inverseReadAsk(Schema $schema, ObjectEntity $object): PermissionAsk {
		return (new PermissionAsk(schema: $schema, action: 'read'))
			->askedBy(userId: null, objectOwner: self::stringOwnerOf(entity: $object))
			->about(object: $object, register: null);
	}//end inverseReadAsk()

	/**
	 * The entity's owner when it is a string, otherwise null.
	 *
	 * @param ObjectEntity $entity The entity.
	 *
	 * @return string|null The owner.
	 */
	private static function stringOwnerOf(ObjectEntity $entity): ?string {
		$owner = $entity->getOwner();
		if (is_string($owner) === false) {
			return null;
		}

		return $owner;
	}//end stringOwnerOf()

	/**
	 * Whether the extend list names one of the schema's inversed properties, or `all`.
	 *
	 * @param ObjectEntity $entity The entity being rendered
	 * @param array|string $extend The extend list, as an array or a comma-separated string
	 *
	 * @return bool False when the schema cannot be found
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendsInverseProperty(ObjectEntity $entity, array|string $extend): bool {
		$schema = $this->getSchema(id: $entity->getSchema());
		if ($schema === null) {
			return false;
		}

		$inversePropertyNames = array_keys($this->inversePreload()->getInversedProperties(schema: $schema));

		$extendArray = $extend;
		if (is_array($extend) === false) {
			$extendArray = explode(',', (string) $extend);
		}

		return in_array('all', $extendArray, true) === true
			|| array_intersect($inversePropertyNames, $extendArray) !== [];
	}//end extendsInverseProperty()

	/**
	 * Normalise the extend parameter to the list extendObject() expects.
	 *
	 * A comma-separated string becomes an array, `all` (in an array) expands to
	 * every property whose value is not the object's own id or origin id, and the
	 * shorthands `_schema`, `_register` and `_files` become their `@self` paths.
	 *
	 * @param array|string|null $extend     The extend parameter
	 * @param array             $objectData The object data
	 *
	 * @return array|null
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function normalizeExtend(array|string|null $extend, array $objectData): ?array {
		$extend = self::expandedExtend(extend: $extend, objectData: $objectData);
		if (is_array($extend) === false) {
			return $extend;
		}

		foreach (self::EXTEND_SHORTHANDS as $shorthand => $full) {
			$key = array_search($shorthand, $extend, true);
			if ($key !== false) {
				$extend[$key] = $full;
			}
		}

		return $extend;
	}//end normalizeExtend()

	/**
	 * An extend parameter as a list: a string split on commas, `all` in a list expanded.
	 *
	 * @param array|string|null $extend     The extend parameter
	 * @param array             $objectData The object data
	 *
	 * @return array|null
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function expandedExtend(array|string|null $extend, array $objectData): array|null {
		if (is_string($extend) === true) {
			return explode(',', $extend);
		}

		if (is_array($extend) === true && in_array('all', $extend, true) === true) {
			return self::expandExtendAll(extend: $extend, objectData: $objectData);
		}

		return $extend;
	}//end expandedExtend()

	/**
	 * Add every property whose value is not the object's id or origin id to the extend list.
	 *
	 * @param array $extend     The extend list containing `all`
	 * @param array $objectData The object data
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function expandExtendAll(array $extend, array $objectData): array {
		$id       = $objectData['id'] ?? null;
		$originId = $objectData['originId'] ?? null;

		foreach ($objectData as $key => $value) {
			if (in_array($key, ['id', 'originId'], true) === true) {
				continue;
			}

			if ($value !== $id && $value !== $originId) {
				$extend[] = $key;
			}
		}

		return $extend;
	}//end expandExtendAll()

	/**
	 * Extend the object's references while the depth limit is not reached.
	 *
	 * @param RenderRun $run The render, with a normalised extend list
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyExtensions(RenderRun $run): array {
		if (empty($run->context->selection->extend) === true || $run->context->path->depth >= 10) {
			return $run->data;
		}

		return $this->extendObject(render: $run);
	}//end applyExtensions()

	/**
	 * Enrich linked entity metadata columns requested via _extend (e.g. `_extend[]=_mail`).
	 *
	 * @param ObjectEntity      $entity The entity being rendered
	 * @param array|string|null $extend The normalised extend list
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function enrichLinkedEntities(ObjectEntity $entity, array|string|null $extend): void {
		if (is_array($extend) === false) {
			return;
		}

		$linkedExtend = array_intersect_key(array_flip($extend), array_flip(self::LINKED_ENTITY_EXTENDS));
		if (empty($linkedExtend) === true) {
			return;
		}

		$enriched = $this->enrichers->derivations->linkedEntityEnricher->enrich($entity->jsonSerialize(), $linkedExtend);
		self::setLinkedValues(entity: $entity, values: array_intersect_key($enriched, $linkedExtend));
	}//end enrichLinkedEntities()

	/**
	 * Set each non-null linked-entity value on the entity through its setter.
	 *
	 * @param ObjectEntity $entity The entity to set the values on.
	 * @param array $values The values, keyed by linked-entity extend.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function setLinkedValues(ObjectEntity $entity, array $values): void {
		foreach ($values as $key => $value) {
			if ($value !== null) {
				$setter = 'set'.ucfirst(ltrim($key, '_'));
				$entity->$setter($value);
			}
		}
	}//end setLinkedValues()

	/**
	 * Evaluate read-time computed fields and enrich recurrence properties.
	 *
	 * Computed fields with `evaluateOn: 'read'` are calculated here and never
	 * stored. Recurrence properties get their upcoming occurrences under
	 * `_occurrences`; the RRULE string itself is left unchanged.
	 *
	 * @param RenderRun $run The render: the entity, its schema and the data so far
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyReadTimeValues(RenderRun $run): array {
		if ($run->schema === null) {
			return $run->data;
		}

		if ($this->enrichers->derivations->computedFieldHandler->hasComputedProperties($run->schema) === true) {
			$run->data = $this->enrichers->derivations->computedFieldHandler->evaluateComputedFields(
				data: $run->data,
				pass: new ComputedPass(schema: $run->schema, evaluateOn: 'read')
			);
			$run->entity->setObject($run->data);
		}

		$run->data = (new RecurrenceOccurrences(request: $this->runtime->request))->enrich(objectData: $run->data, schema: $run->schema);
		$run->entity->setObject($run->data);

		return $run->data;
	}//end applyReadTimeValues()

	/**
	 * Strip the properties the reader must not see: writeOnly and property `authorization.read`.
	 *
	 * Runs after the caller-supplied `fields`/`unset` selection, so a caller can
	 * never re-surface a stripped property by naming it (e.g. `?fields=apiToken`).
	 *
	 * writeOnly stripping, nested write-only paths included, is a hard
	 * render-boundary rule and is not rbac-gated: an admin HTTP read renders with
	 * `_rbac: false`, so gating it leaked plaintext secrets (#389). Code that
	 * needs a raw secret reads ObjectEntity::getObject() from the mapper.
	 *
	 * Property `authorization.read` stripping is rbac-gated: it is bypassed for
	 * `_rbac: false` reads and during a SystemOperationContext, mirroring
	 * PermissionHandlerInterface::hasPermission().
	 *
	 * @param RenderRun $run The render: the entity, its schema, the data so far and whether access control applies
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function stripUnreadableProperties(RenderRun $run): array {
		$doWriteOnly = $this->schemaHasWriteOnlyRule(schema: $run->schema);
		$doAuthz     = $this->stripsAuthorizedProperties(schema: $run->schema, rbac: $run->context->rbac);
		if ($doWriteOnly === false && $doAuthz === false) {
			return $run->data;
		}

		$run->data = match ($doAuthz) {
			true => $this->filterAuthorizedProperties(read: new EntityRead(entity: $run->entity, schema: $run->schema), objectData: $run->data),
			false => $this->propertyRbacHandler->stripWriteOnlyProperties(schema: $run->schema, object: $run->data),
		};

		if ($doWriteOnly === true) {
			$this->stripWriteOnlyRelationsMirror(entity: $run->entity, schema: $run->schema);
		}

		return $run->data;
	}//end stripUnreadableProperties()

	/**
	 * Whether a read strips by property `authorization.read`.
	 *
	 * @param Schema|null $schema The object's schema
	 * @param bool        $rbac   Whether access control applies
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The rbac flag gates the authorization strip
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function stripsAuthorizedProperties(?Schema $schema, bool $rbac): bool {
		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		return $rbac !== false
			&& (new SystemOperationContext())->isActive() === false
			&& $schema !== null
			&& (new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === true;
	}//end stripsAuthorizedProperties()

	/**
	 * Strip the properties the reader's groups may not read, writeOnly included.
	 *
	 * Property authorization can reference `@self.organisation` or `_organisation`,
	 * so the rules read a temporary `@self` built from the record's own metadata,
	 * never one the data carries. The data's own `@self`, if any, is put back
	 * afterwards (jsonSerialize re-adds the record's).
	 *
	 * @param EntityRead $read       The entity being rendered, with its schema
	 * @param array      $objectData The object data
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function filterAuthorizedProperties(EntityRead $read, array $objectData): array {
		$schema = $read->schema;
		$filtered = $read->entity->filterAsRecord(
			data: $objectData,
			filter: fn (array $probe): array => $this->propertyRbacHandler->filterReadableProperties(schema: $schema, object: $probe)
		);
		$removed = $this->removedProperties(before: $objectData, after: $filtered);
		$this->withholdEntityCopies(entity: $read->entity, withheld: new WithheldProperties(schema: $schema, removed: $removed));

		return $filtered;
	}//end filterAuthorizedProperties()

	/**
	 * Strip writeOnly values from the `relations` search-index copy.
	 *
	 * Reference-shaped scalar values are mirrored into `relations`, surfaced as
	 * `@self.relations`, so the body strip alone would still leak them. This runs
	 * on the same unconditional boundary as the body strip (#420, the mirror half of #389).
	 *
	 * @param ObjectEntity $entity The entity being rendered
	 * @param Schema|null  $schema The object's schema
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function stripWriteOnlyRelationsMirror(ObjectEntity $entity, ?Schema $schema): void {
		$relations = $entity->getRelations();
		if (is_array($relations) === false || empty($relations) === true) {
			return;
		}

		$entity->setRelations(
			$this->propertyRbacHandler->stripWriteOnlyProperties(schema: $schema, object: $relations)
		);
	}//end stripWriteOnlyRelationsMirror()

	/**
	 * Decrypt properties flagged `x-openregister-encrypted: true`.
	 *
	 * Runs after the read strip and nowhere earlier: a stripped property is no
	 * longer a key, so decryptInScope() skips it and an unauthorized reader
	 * never reaches decryption. A value that is not an envelope passes through;
	 * one that fails to decrypt becomes an error marker (see FieldEncryptionHandler).
	 *
	 * @param Schema|null $schema     The object's schema
	 * @param array       $objectData The object data
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function decryptRenderedProperties(?Schema $schema, array $objectData): array {
		if ($this->runtime->extensions->fieldEncryption === null || $schema === null || $schema->hasEncryptedProperties() === false) {
			return $objectData;
		}

		return $this->runtime->extensions->fieldEncryption->decryptInScope(
			data: $objectData,
			scope: new FieldDecryptionScope(schema: $schema, throwOnFailure: false)
		);
	}//end decryptRenderedProperties()

	/**
	 * Resolve translatable properties to the requested language.
	 *
	 * With `?_translationMeta=true` a `_meta.languageMeta` envelope describes each
	 * translatable property's served and source language and workflow status;
	 * it is opt-in to keep the payload flat by default.
	 *
	 * @param RenderRun $run The render: the entity, its schema and the data so far
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function resolveRenderTranslations(RenderRun $run): array {
		$register = $this->getRegister(id: $run->entity->getRegister());
		if ($run->schema === null) {
			return $run->data;
		}

		$preResolveData = $this->translateRun(run: $run, register: $register);
		$subject        = new LanguageMetaSubject(
			entity: $run->entity,
			schema: $run->schema,
			registerDefault: ($register?->getDefaultLanguage() ?? 'nl'),
			preResolveData: $preResolveData
		);
		return $this->withLanguageMeta(run: $run, subject: $subject);
	}//end resolveRenderTranslations()

	/**
	 * Resolve the render's data to the requested language and rename the entity to its translated name.
	 *
	 * @param RenderRun     $run      The render, with a schema
	 * @param Register|null $register The entity's register
	 *
	 * @return array The data as it was before translation
	 */
	private function translateRun(RenderRun $run, ?Register $register): array {
		$preResolveData = $run->data;
		$run->data      = $this->enrichers->translations->translationHandler->resolveTranslationsForRender(
			objectData: $run->data,
			scope: new TranslationScope(schema: $run->schema, register: $register)
		);
		$this->applyTranslatedName(run: $run, preResolveData: $preResolveData);

		return $preResolveData;
	}//end translateRun()

	/**
	 * Rename the entity to its translated name, when the schema's name property was translated.
	 *
	 * @param RenderRun $run            The render, its data already resolved to the requested language
	 * @param array     $preResolveData The data as stored, before translation
	 *
	 * @return void
	 */
	private function applyTranslatedName(RenderRun $run, array $preResolveData): void {
		$name = $this->enrichers->translations->translationHandler->translatedName(
			stored: $preResolveData,
			resolved: $run->data,
			schema: $run->schema,
			name: $run->entity->getName()
		);
		if ($name !== null) {
			$run->entity->setName($name);
		}
	}//end applyTranslatedName()

	/**
	 * The translated data with its `_meta.languageMeta` envelope when the request opts in to it;
	 * the data alone otherwise, or when attaching fails.
	 *
	 * @param RenderRun           $run     The render, its data already resolved to the requested language
	 * @param LanguageMetaSubject $subject The entity, its schema, register default language and stored data
	 *
	 * @return array
	 */
	private function withLanguageMeta(RenderRun $run, LanguageMetaSubject $subject): array {
		if ($this->shouldAttachLanguageMeta() === false) {
			return $run->data;
		}

		try {
			return $this->attachLanguageMeta(objectData: $run->data, subject: $subject);
		} catch (\Throwable $e) {
			$this->logRenderFailure(failure: 'languageMeta attach failed for '.(string) $run->entity->getUuid(), error: $e);
		}

		return $run->data;
	}//end withLanguageMeta()

	/**
	 * Evaluate virtual calculations (`materialise: false`) when `calculations` is extended.
	 *
	 * Materialised calculations are already in the data (CalculationOnSaveListener).
	 *
	 * @param RenderRun $run The render: the entity, its schema, the data so far and the normalised extend list
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) VirtualCalculations is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function applyRequestedCalculations(RenderRun $run): array {
		if (in_array('calculations', self::extendAsList(extend: $run->context->selection->extend), true) === false) {
			return $run->data;
		}

		$calculations = new VirtualCalculations(evaluator: $this->enrichers->derivations->calculationEvaluator, logger: $this->runtime->logger);

		return array_replace(
			$run->data,
			$calculations->values(
				calculations: VirtualCalculations::declaredBy(schema: $run->schema),
				payload: (new CalculationPayload())->withSelf(data: $run->data, entity: $run->entity)
			)
		);
	}//end applyRequestedCalculations()

	/**
	 * Replace the stored value of every temporal calculation the data carries with today's value.
	 *
	 * Runs on every render, so a single read, a list page, an export and a flow read agree.
	 * A temporal calculation that reads a reference keeps its stored value.
	 *
	 * @param RenderRun $run The render: the entity, its schema and the data so far
	 *
	 * @return array The data with the temporal values replaced.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	private function applyTemporalValues(RenderRun $run): array {
		$payload = (new CalculationPayload())->withSelf(data: $run->data, entity: $run->entity);

		return array_replace($run->data, $this->temporalValues(schema: $run->schema, payload: $payload));
	}//end applyTemporalValues()

	/**
	 * Today's values of a schema's read-time temporal calculations over one payload.
	 *
	 * @param Schema|null          $schema  The object's schema.
	 * @param array<string, mixed> $payload The object's data with `@self`.
	 *
	 * @return array<string, mixed> The values by name; none when no temporal-values port is wired.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) VirtualCalculations is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function temporalValues(?Schema $schema, array $payload): array {
		$temporal = $this->enrichers->derivations->temporalValues;
		if ($temporal === null) {
			return [];
		}

		return $temporal->currentValues(declared: VirtualCalculations::declaredBy(schema: $schema), payload: $payload);
	}//end temporalValues()

	/**
	 * Replace the stored temporal values on a batch of un-rendered list rows.
	 *
	 * The direct mapper list paths bypass renderEntity(); this gives their rows the
	 * values a single read returns. Rows that are not entities, or whose schema
	 * cannot be resolved, are left untouched.
	 *
	 * @param array $rows Result rows by reference. Each entity row is changed in place.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	#[\Override]
	public function applyTemporalValuesToRows(array &$rows): void {
		foreach ($rows as $row) {
			if ($row instanceof ObjectEntity === true) {
				$this->applyTemporalValuesToEntity(row: $row);
			}
		}
	}//end applyTemporalValuesToRows()

	/**
	 * Replace the stored temporal values of one entity row.
	 *
	 * @param ObjectEntity $row The row, changed in place.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	private function applyTemporalValuesToEntity(ObjectEntity $row): void {
		$data   = $row->getObject();
		$values = $this->temporalValues(
			schema: $this->entityRowSchema(row: $row),
			payload: (new CalculationPayload())->withSelf(data: $data, entity: $row)
		);
		if ($values !== []) {
			$row->setObject(array_replace($data, $values));
		}
	}//end applyTemporalValuesToEntity()

	/**
	 * The extend selection as a list: an array as is, null as none, any other value as its only entry.
	 *
	 * @param mixed $extend The extend selection.
	 *
	 * @return array The extend entries.
	 */
	private static function extendAsList(mixed $extend): array {
		if (is_array($extend) === true) {
			return $extend;
		}

		if ($extend === null) {
			return [];
		}

		return [$extend];
	}//end extendAsList()

	/**
	 * Apply the schema's lens, if a lens resolver is available.
	 *
	 * A lens is not behind `_extend`: a field that shows only when the caller
	 * asked for it is a field two readers disagree about. A schema declaring no
	 * lens gets its data back untouched.
	 *
	 * @param RenderRun $run The render: the schema, the data so far and whether access control applies
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyLens(RenderRun $run): array {
		if ($this->runtime->extensions->lensResolver === null) {
			return $run->data;
		}

		return $this->runtime->extensions->lensResolver->apply(schema: $run->schema, data: $run->data, _rbac: $run->context->rbac);
	}//end applyLens()

	/**
	 * Set the render-time `@self` metadata: URN, translation and registry state,
	 * the reader's markers, retention and external links.
	 *
	 * The archival steps run in order because each reads the previous one's output,
	 * and the external links run last so a template sees the values the reader sees.
	 *
	 * @param RenderRun $run The render: the rendered entity, its schema and the normalised extend list
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyRenderMarkers(RenderRun $run): void {
		$this->applyUrn(entity: $run->entity);
		$this->applyTranslationCompleteness(entity: $run->entity, schema: $run->schema);
		$this->applyRegistryState(entity: $run->entity, schema: $run->schema);
		$extend = $run->context->selection->extend;
		if (self::asksFor(extend: $extend, names: self::WATCHER_EXTENDS) === true) {
			$this->applyWatcherMarkers(entity: $run->entity);
		}

		if (self::asksFor(extend: $extend, names: [self::UNREAD_EXTEND]) === true) {
			$this->applyReadStateMarkers(entity: $run->entity);
		}

		$this->applyUpdateRightMarker(run: $run);
		$this->applyRecordAnnotations(run: $run);
	}//end applyRenderMarkers()

	/**
	 * Attach the record annotations (retention, decision, retention clocks, external links, key), in that order.
	 *
	 * @param RenderRun $run The render: entity and schema.
	 *
	 * @return void
	 */
	private function applyRecordAnnotations(RenderRun $run): void {
		$annotations = new RecordAnnotations(logger: $this->runtime->logger, archival: $this->runtime->extensions->archivalReading);
		$annotations->attachRetention(entity: $run->entity, schema: $run->schema);
		$annotations->attachDecision(entity: $run->entity);
		$this->applyRetentionClocks(entity: $run->entity);
		$annotations->attachExternalLinks(entity: $run->entity, schema: $run->schema);
		$annotations->attachKey(entity: $run->entity, schema: $run->schema);
	}//end applyRecordAnnotations()

	/**
	 * Set the object's RFC 8141 URN; a derivation failure never breaks rendering.
	 *
	 * @param ObjectEntity $entity The rendered entity
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyUrn(ObjectEntity $entity): void {
		try {
			$entity->setUrn($this->enrichers->derivations->urnService->buildForObject($entity));
		} catch (\Throwable $e) {
			$this->logRenderFailure(failure: 'URN derivation failed for object '.(string) $entity->getUuid(), error: $e);
		}
	}//end applyUrn()

	/**
	 * Set the per-language translation completeness, when the schema has translatable properties.
	 *
	 * @param ObjectEntity $entity The rendered entity
	 * @param Schema|null  $schema The object's schema
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyTranslationCompleteness(ObjectEntity $entity, ?Schema $schema): void {
		if ($schema === null || $entity->getUuid() === null) {
			return;
		}

		try {
			$this->setTranslationCompleteness(entity: $entity, schema: $schema);
		} catch (\Throwable $e) {
			$this->logRenderFailure(failure: 'translation completeness lookup failed for '.(string) $entity->getUuid(), error: $e);
		}
	}//end applyTranslationCompleteness()

	/**
	 * Set the completeness the translation status answers, when it has any.
	 *
	 * @param ObjectEntity $entity The rendered entity
	 * @param Schema       $schema The object's schema
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function setTranslationCompleteness(ObjectEntity $entity, Schema $schema): void {
		$primed = ($this->memo()->completeness[(string) $entity->getUuid()] ?? null);
		$completeness = match (true) {
			$primed !== null && $primed['schema'] === $schema->getId() => $primed['completeness'],
			default => $this->enrichers->translations->translationStatus->completenessForObject((string) $entity->getUuid(), $schema),
		};

		if (count($completeness) > 0) {
			$entity->setTranslationCompleteness($completeness);
		}
	}//end setTranslationCompleteness()

	/**
	 * Set the registry subscription state, only for a schema declaring `x-openregister-registry`.
	 *
	 * @param ObjectEntity $entity The rendered entity
	 * @param Schema|null  $schema The object's schema
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function applyRegistryState(ObjectEntity $entity, ?Schema $schema): void {
		if ($schema === null || $entity->getUuid() === null) {
			return;
		}

		try {
			$this->setRegistryState(entity: $entity, schema: $schema);
		} catch (\Throwable $e) {
			$this->logRenderFailure(failure: 'registry subscription state lookup failed for '.(string) $entity->getUuid(), error: $e);
		}
	}//end applyRegistryState()

	/**
	 * Set the subscription state of an object whose schema declares a registry.
	 *
	 * @param ObjectEntity $entity The rendered entity
	 * @param Schema       $schema The object's schema
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function setRegistryState(ObjectEntity $entity, Schema $schema): void {
		if ($this->runtime->container === null) {
			return;
		}

		$registrySubscriptions = $this->runtime->container->get(RegistrySubscriptionService::class);
		if ($registrySubscriptions->annotationFor(schema: $schema) === null) {
			return;
		}

		$registryState = $this->registryStateOf(registrySubscriptions: $registrySubscriptions, uuid: (string) $entity->getUuid());
		if ($registryState !== null) {
			$entity->setRegistryState($registryState);
		}
	}//end setRegistryState()

	/**
	 * The subscription state of one object: from the page memo when the page asked it, else on its own.
	 *
	 * @param RegistrySubscriptionService $registrySubscriptions The registry subscription service.
	 * @param string                      $uuid                  The object uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	private function registryStateOf(RegistrySubscriptionService $registrySubscriptions, string $uuid): ?array {
		$primed = ($this->memo()->registryStates ?? []);
		if (array_key_exists($uuid, $primed) === true) {
			return $primed[$uuid];
		}

		return $registrySubscriptions->stateFor($uuid);
	}//end registryStateOf()

	/**
	 * Log a render step that failed without failing the render.
	 *
	 * @param string     $failure What failed, ending with the object uuid
	 * @param \Throwable $error   The failure
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function logRenderFailure(string $failure, \Throwable $error): void {
		$this->runtime->logger->debug(
			sprintf('[RenderObject] %s: %s', $failure, $error->getMessage())
		);
	}//end logRenderFailure()

	/**
	 * Attach `@self.fieldRules` to a rendered object.
	 *
	 * The rules are resolved against the object as stored rather than against
	 * what survived the strip above: a `hidden` field is gone from the payload
	 * by this point, and resolving from the payload would make a rule whose
	 * condition reads a hidden value silently stop applying.
	 *
	 * An object whose schema declares no state rules gets no key at all, so a
	 * register that does not use them pays nothing and its responses do not
	 * change shape.
	 *
	 * The rules ride the transient `@self` mechanism rather than being written
	 * into the payload's own `@self` key, because `ObjectEntity::getObjectArray()`
	 * rebuilds that envelope from the entity and keeps only a whitelist from
	 * the payload: a key set on the array here would be dropped on serialisation,
	 * silently, which is the same shape of no-op this change exists to refuse.
	 *
	 * @param RenderRun            $run    The render: the entity and its schema.
	 * @param array<string, mixed> $stored The object before any projection or strip.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function attachFieldRules(RenderRun $run, array $stored): void {
		if ($run->schema === null) {
			return;
		}

		try {
			$rules = $this->propertyRbacHandler->stateFieldRulesFor(schema: $run->schema, object: $stored);
		} catch (\Throwable $e) {
			// The hint is a courtesy on a read. Losing it must never cost the
			// object, and the save path refuses the same write either way.
			$this->logUnresolvedHint(what: 'field rules could not be resolved for '.(string)$run->entity->getUuid(), error: $e);
			return;
		}

		if ($rules->isEmpty() === true) {
			return;
		}

		$run->entity->setFieldRules($rules->jsonSerialize());
	}//end attachFieldRules()

	/**
	 * Publish `@self.readOnlyProperties`: the properties this reader may read
	 * but not change, from the property-level authorization the API enforces.
	 *
	 * A hint for a form to disable those inputs; the save path refuses the same
	 * write either way. Only on an RBAC read, and only when there is something
	 * to list, so an admin and a schema without property authorization carry
	 * nothing. A failure is logged and swallowed, as the field-rules hint is.
	 *
	 * @param RenderRun $run    The render, with the resolved schema.
	 * @param array     $stored The object data before caller projection, for a rule's `match` condition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-the-client-knows-which-fields-it-may-not-change
	 */
	private function attachReadOnlyProperties(RenderRun $run, array $stored): void {
		if ($run->schema === null || $run->context->rbac === false) {
			return;
		}

		try {
			$readOnly = $this->propertyRbacHandler->readOnlyProperties(schema: $run->schema, object: $stored);
		} catch (\Throwable $e) {
			$this->logUnresolvedHint(what: 'read-only properties could not be resolved for '.(string)$run->entity->getUuid(), error: $e);
			return;
		}

		if ($readOnly === []) {
			return;
		}

		$run->entity->setReadOnlyProperties($readOnly);
	}//end attachReadOnlyProperties()

	/**
	 * Log, at debug, that a read hint could not be resolved for the rendered object.
	 *
	 * @param string     $what  What could not be resolved, for which object.
	 * @param \Throwable $error Why it failed.
	 *
	 * @return void
	 */
	private function logUnresolvedHint(string $what, \Throwable $error): void {
		$this->runtime->logger->debug(sprintf('[RenderObject] %s: %s', $what, $error->getMessage()));
	}//end logUnresolvedHint()

	/**
	 * Attach `@self._clocks`: the AVG date and the Archiefwet date, each with
	 * its rule.
	 *
	 * Resolved through the container rather than the constructor for the same
	 * reason the watcher markers are: this class already takes twenty-two
	 * collaborators and a records-management read has no business widening
	 * that list further.
	 *
	 * Skipped entirely for an object that carries neither a processing
	 * activity nor an archiefactiedatum, so listing a register of ordinary
	 * objects costs nothing. Failures are logged and swallowed: a retention
	 * edge case must never take out object rendering.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function applyRetentionClocks(ObjectEntity $entity): void {
		if ($this->runtime->container === null) {
			return;
		}

		if (self::hasRetentionClock(entity: $entity) === false) {
			return;
		}

		try {
			$clocks = $this->runtime->container->get(RetentionClockService::class);
			$entity->setRetentionClocks($clocks->clocksFor(object: $entity));
		} catch (\Throwable $e) {
			$this->logSkippedStep(step: '[RenderObject] retention clocks skipped for '.(string)$entity->getUuid(), error: $e);
		}
	}//end applyRetentionClocks()

	/**
	 * Log, at debug level, a render step skipped for one object.
	 *
	 * @param string     $step  What was skipped, naming the object's UUID
	 * @param \Throwable $error Why the step was skipped
	 *
	 * @return void
	 */
	private function logSkippedStep(string $step, \Throwable $error): void {
		$this->runtime->logger->debug($step.': '.$error->getMessage());
	}//end logSkippedStep()

	/**
	 * Whether an object carries a processing activity or an archiefactiedatum, the two things a retention clock runs on.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 *
	 * @return bool
	 */
	private static function hasRetentionClock(ObjectEntity $entity): bool {
		$hasActivity   = (($entity->getProcessingActivityId() ?? '') !== '');
		$hasActionDate = (($entity->getRetention() ?? [])['archiefactiedatum'] ?? null) !== null;
		return $hasActivity === true || $hasActionDate === true;
	}//end hasRetentionClock()

	/**
	 * Attach `@self.watching`, `@self.watchNotify` and, for an editor, `@self.watcherCount`.
	 *
	 * `@self.favourite` is no longer looked up: it is `watching` under its old
	 * name for one release (`merge-follow-and-favourites`), so the same one
	 * query answers both.
	 *
	 * Resolved through the container rather than the constructor so the render
	 * layer does not acquire a hard dependency on the subscription primitive:
	 * the same lazy posture the registry-subscription lookup above uses, and for
	 * the same reason, since WatcherService resolves permissions and would
	 * otherwise close a construction cycle.
	 *
	 * Failures are logged and swallowed: whether somebody follows an object is
	 * never worth failing the read of that object.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	private function applyWatcherMarkers(ObjectEntity $entity): void {
		$uuid = $this->markerUuid(entity: $entity);
		if ($uuid === null) {
			return;
		}

		try {
			$this->setWatcherMarkers(entity: $entity, uuid: $uuid);
		} catch (\Throwable $e) {
			// A subscription lookup must never take out object rendering.
			$this->runtime->logger->debug(
				sprintf('[RenderObject] watcher markers skipped for %s: %s', $uuid, $e->getMessage())
			);
		}
	}//end applyWatcherMarkers()

	/**
	 * The uuid to look markers up for, or null when there is no container or no uuid.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	private function markerUuid(ObjectEntity $entity): ?string {
		if ($this->runtime->container === null) {
			return null;
		}

		$uuid = (string)$entity->getUuid();
		if ($uuid === '') {
			return null;
		}

		return $uuid;
	}//end markerUuid()

	/**
	 * Set the caller's own watch state, and the watcher count for a reader who may edit the object.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 * @param string       $uuid   Its uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	private function setWatcherMarkers(ObjectEntity $entity, string $uuid): void {
		$watchers = $this->runtime->container->get(ObjectWatchMarkersInterface::class);

		// Anonymous reads get no marker at all: there is no "you" to answer
		// for, and a hard false would read as "you do not follow this",
		// which is a different claim.
		if ($watchers->callerUid() === null) {
			return;
		}

		$entity->setWatching(
			$watchers->isWatchedByCaller(objectUuid: $uuid),
			$watchers->notifyForCaller(objectUuid: $uuid)
		);

		// The count is a fact about the object's audience, so it is only
		// told to a reader who may edit the object.
		if ($watchers->maySeeWatchers(object: $entity) === true) {
			$this->primePageWatcherCounts(watchers: $watchers);
			$entity->setWatcherCount($watchers->watcherCount(objectUuid: $uuid));
		}
	}//end setWatcherMarkers()

	/**
	 * Ask the watcher counts of the page being rendered in one go, once.
	 *
	 * Called by the first row whose reader may see a count, so a reader who may
	 * see none costs no query. Outside a page render every row asks on its own
	 * as before.
	 *
	 * @param ObjectWatchMarkersInterface $watchers The watcher service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	private function primePageWatcherCounts(ObjectWatchMarkersInterface $watchers): void {
		if ($this->memo()->watchCountUuids === null || $this->memo()->watchCountUuids === []) {
			return;
		}

		$uuids = $this->memo()->watchCountUuids;
		$this->memo()->watchCountUuids = [];
		$watchers->primeWatcherCounts(objectUuids: $uuids);
	}//end primePageWatcherCounts()

	/**
	 * Attach `@self.unread` and the per-sub-resource badge counts.
	 *
	 * Resolved through the container rather than the constructor, for the same
	 * reason as `applyWatcherMarkers()` above: the render layer does not acquire
	 * a hard dependency on the read-state primitive, which resolves a session
	 * and would otherwise close a construction cycle.
	 *
	 * ONLY the marker is attached here, never the sub-resource badge counts.
	 * Counting a sub-resource means looking at the object's files and its dated
	 * arrays, so doing it on this path would pay that cost for every row of
	 * every list, which is exactly what the memoised marker exists to avoid. A
	 * list carries the marker; the single-object read in ObjectsController::show()
	 * adds the badges, because that is the only caller that can be sure it is
	 * rendering one object.
	 *
	 * Failures are logged and swallowed: whether you have seen an object is
	 * never worth failing the read of that object.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function applyReadStateMarkers(ObjectEntity $entity): void {
		$uuid = $this->markerUuid(entity: $entity);
		if ($uuid === null) {
			return;
		}

		try {
			$this->markUnreadForCaller(entity: $entity, uuid: $uuid);
		} catch (\Throwable $e) {
			// A read-state lookup must never take out object rendering.
			$this->runtime->logger->debug(
				sprintf('[RenderObject] read state markers skipped for %s: %s', $uuid, $e->getMessage())
			);
		}
	}//end applyReadStateMarkers()

	/**
	 * Set the unread marker of the entity for the calling user, priming the page's markers first.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 * @param string       $uuid   Its UUID (non-empty).
	 *
	 * @return void
	 */
	private function markUnreadForCaller(ObjectEntity $entity, string $uuid): void {
		$readState = $this->runtime->container->get(ObjectUnreadMarkerInterface::class);

		// Anonymous reads get no marker at all: there is no "you" to answer
		// for, and a hard false would read as "you have seen this", which is
		// a different claim.
		if ($readState->callerUid() === null) {
			return;
		}

		$this->primePageUnreadMarkers(readState: $readState);
		$entity->setUnread($readState->isUnreadForCaller(objectUuid: $uuid));
	}//end markUnreadForCaller()

	/**
	 * Ask the read state of the page being rendered in one go, once.
	 *
	 * Called by the first row with a signed-in reader. Outside a page render
	 * every row is answered from the reader's seen set as before.
	 *
	 * @param ObjectUnreadMarkerInterface $readState The read-state service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private function primePageUnreadMarkers(ObjectUnreadMarkerInterface $readState): void {
		if ($this->memo()->unreadUuids === null || $this->memo()->unreadUuids === []) {
			return;
		}

		$uuids = $this->memo()->unreadUuids;
		$this->memo()->unreadUuids = [];
		$readState->primeUnreadMarkers(objectUuids: $uuids);
	}//end primePageUnreadMarkers()

	/**
	 * Attach `@self.can`: whether the reader may update this object, and run each declared action on it.
	 *
	 * Opt-in through `_extend[]=@self.can`, because it costs one permission
	 * evaluation per row and only the records list's in-place editor asks for
	 * it. The verdict is PermissionHandlerInterface's own (schema, owner and conditional
	 * rules), so the list never offers an edit the save would refuse on rights.
	 * Resolved through the container like the markers above, to keep the
	 * render layer free of a construction cycle. A failure leaves the marker
	 * out, which the list reads as "no editor": the safe side.
	 *
	 * @param RenderRun $run The render: the entity, its schema and the _extend parameter.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-002-a-cell-in-the-records-list-can-be-edited-in-place
	 */
	private function applyUpdateRightMarker(RenderRun $run): void {
		if ($run->schema === null || self::asksForRights(extend: $run->context->selection->extend) === false) {
			return;
		}

		try {
			$this->setRightsMarker(entity: $run->entity, schema: $run->schema);
		} catch (\Throwable $e) {
			$this->runtime->logger->debug(
				sprintf('[RenderObject] update right marker skipped for %s: %s', (string)$run->entity->getUuid(), $e->getMessage())
			);
		}
	}//end applyUpdateRightMarker()

	/**
	 * Whether an extend parameter asks for `@self.can`.
	 *
	 * @param array|string|null $extend The _extend parameter.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-002-a-cell-in-the-records-list-can-be-edited-in-place
	 */
	private static function asksForRights(array|string|null $extend): bool {
		return self::asksFor(extend: $extend, names: ['@self.can']);
	}//end asksForRights()

	/**
	 * Whether an extend parameter asks for any of the given `@self` extras.
	 *
	 * @param array|string|null  $extend The _extend parameter.
	 * @param array<int, string> $names  The extras, such as `@self.unread`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	private static function asksFor(array|string|null $extend, array $names): bool {
		if (is_string($extend) === true) {
			$extend = array_map('trim', explode(',', $extend));
		}

		return array_intersect($names, ($extend ?? [])) !== [];
	}//end asksFor()

	/**
	 * Set the `can` marker: the actions the caller may run, and PermissionHandlerInterface's verdict on update.
	 *
	 * @param ObjectEntity $entity The entity being rendered.
	 * @param Schema       $schema The object's schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-002-a-cell-in-the-records-list-can-be-edited-in-place
	 */
	private function setRightsMarker(ObjectEntity $entity, Schema $schema): void {
		if ($this->runtime->container === null) {
			return;
		}

		$permissions = $this->runtime->container->get(PermissionHandlerInterface::class);
		$owner       = self::stringOwnerOf(entity: $entity);

		$can = $this->runtime->container->get(RunnableActionsInterface::class)->canRun(object: $entity, schema: $schema);
		$can['update'] = $permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'update'))
				->askedBy(userId: null, objectOwner: $owner)
				->about(object: $entity, register: null)
		) && $this->updateReachesOrganisation(entity: $entity, schema: $schema);
		$can['manage'] = $this->mayManage(entity: $entity, owner: $owner);
		$entity->setCan(self::keepSourceDenials(can: $can, source: $entity->getCan()));
	}//end setRightsMarker()

	/**
	 * Whether an update of this row stays within what the save allows across organisations.
	 *
	 * The save refuses a change to another organisation's row that no update rule
	 * marked `crossOrganisation: true` admits (ObjectService::refuseACrossingUpdate),
	 * even when a cross-organisation read rule shows the row. The marker asks the
	 * same question, so a participant who only reads a shared row is not offered
	 * Edit. A row without an organisation, or inside the caller's organisations
	 * (which holds every row with multitenancy off or the admin override on), is
	 * left to the update rule. When the question cannot be asked the marker keeps
	 * the update rule's answer; the save still decides.
	 *
	 * @param ObjectEntity $entity The row being rendered.
	 * @param Schema       $schema Its schema.
	 *
	 * @return bool False when the save would refuse the update as crossing organisations.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function updateReachesOrganisation(ObjectEntity $entity, Schema $schema): bool {
		if (trim((string)$entity->getOrganisation()) === '') {
			return true;
		}

		try {
			return $this->callerOrganisationsMayUpdate(entity: $entity, schema: $schema);
		} catch (\Throwable $e) {
			$this->runtime->logger->debug(
				sprintf('[RenderObject] organisation check of the update right skipped for %s: %s', (string)$entity->getUuid(), $e->getMessage())
			);
			return true;
		}
	}//end updateReachesOrganisation()

	/**
	 * Whether the caller's organisations hold the row, or the schema lets an update cross organisations.
	 *
	 * @param ObjectEntity $entity The rendered object.
	 * @param Schema       $schema Its schema.
	 *
	 * @return bool True when the update reaches the row's organisation.
	 */
	private function callerOrganisationsMayUpdate(ObjectEntity $entity, Schema $schema): bool {
		if ($this->runtime->container->get(MagicAccessPredicateInterface::class)->callerOrganisationsHold(row: $entity) === true) {
			return true;
		}

		$permissions = $this->runtime->container->get(PermissionHandlerInterface::class);
		return $permissions instanceof PermissionCheckInterface
			&& $permissions->updateCrossesOrganisations(schema: $schema, row: $entity) === true;
	}//end callerOrganisationsMayUpdate()

	/**
	 * The rights, less any an object's external source already denied.
	 *
	 * A source-backed record (an organisation, say) arrives with its provider's
	 * verdict; the schema's rules cannot widen it, since the provider refuses
	 * the write anyway.
	 *
	 * @param array<string, bool>      $can    The rights the schema's rules give.
	 * @param array<string, bool>|null $source The rights the provider set, if any.
	 *
	 * @return array<string, bool>
	 *
	 * @spec openspec/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
	 */
	private static function keepSourceDenials(array $can, ?array $source): array {
		foreach (($source ?? []) as $right => $allowed) {
			if ($allowed === false) {
				$can[$right] = false;
			}
		}

		return $can;
	}//end keepSourceDenials()

	/**
	 * Whether the reader may manage the object: its owner, a member of its owning group, or an administrator.
	 *
	 * The same decision `WatcherService` takes before it changes who follows an
	 * object, so the followers popover offers "Add a colleague" only to a caller
	 * the watchers endpoint will admit. `false` when the decision cannot be taken.
	 *
	 * @param ObjectEntity $entity The rendered entity.
	 * @param string|null  $owner  The object's owner.
	 *
	 * @return bool True when the reader may manage the object.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function mayManage(ObjectEntity $entity, ?string $owner): bool {
		try {
			[$uid, $groups] = $this->currentUserAndGroups();

			return $this->runtime->container->get(ObjectScopeResolver::class)->admitsUnconditionally(
				userId: $uid,
				userGroups: $groups,
				objectOwner: $owner,
				authorization: $entity->getAuthorization()
			);
		} catch (\Throwable $e) {
			$this->logSkippedStep(step: '[RenderObject] manage right marker false for '.(string)$entity->getUuid(), error: $e);
			return false;
		}
	}//end mayManage()

	/**
	 * The current user's id and group ids; null and none for an anonymous request.
	 *
	 * @return array{0: string|null, 1: array}
	 */
	private function currentUserAndGroups(): array {
		$user = $this->runtime->container->get(\OCP\IUserSession::class)->getUser();
		if ($user === null) {
			return [null, []];
		}

		return [$user->getUID(), $this->runtime->container->get(\OCP\IGroupManager::class)->getUserGroupIds($user)];
	}//end currentUserAndGroups()

	/**
	 * Check whether the current request opts in to the `_translationMeta`
	 * envelope.
	 *
	 * @return bool True when `?_translationMeta=true`/`1` was passed.
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private function shouldAttachLanguageMeta(): bool {
		if ($this->runtime->request === null) {
			return false;
		}

		$raw = $this->runtime->request->getParam('_translationMeta', null);
		if ($raw === null) {
			return false;
		}

		if (is_string($raw) === false) {
			return ($raw === true || $raw === 1);
		}

		$normalised = strtolower(trim($raw));
		return in_array($normalised, ['1', 'true', 'yes', 'on'], true);
	}//end shouldAttachLanguageMeta()

	/**
	 * Attach the `_meta.languageMeta` envelope, keeping any existing `_meta` keys.
	 *
	 * Each translatable property gets its served language, source language,
	 * whether the served language is the source, and the workflow status of
	 * its translation in the served language.
	 *
	 * @param array               $objectData The rendered object data
	 * @param LanguageMetaSubject $subject    The entity, schema, register default and raw data
	 *
	 * @return array The object data with the envelope, or unchanged without translatable properties
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private function attachLanguageMeta(array $objectData, LanguageMetaSubject $subject): array {
		$languageMeta = $this->languageMetaFor(subject: $subject);
		if (count($languageMeta) === 0) {
			return $objectData;
		}

		$existingMeta = $objectData['_meta'] ?? [];
		if (is_array($existingMeta) === false) {
			$existingMeta = [];
		}

		$existingMeta['languageMeta'] = $languageMeta;
		$objectData['_meta'] = $existingMeta;
		return $objectData;
	}//end attachLanguageMeta()

	/**
	 * The language meta of every translatable property of the subject.
	 *
	 * The source language comes from the object body override, then the schema
	 * property, then the register default ('nl' without a register).
	 *
	 * @param LanguageMetaSubject $subject The entity, schema, register default and raw data
	 *
	 * @return array<string, array{served: string, sourceLanguage: string, isSource: bool, status: string}>
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private function languageMetaFor(LanguageMetaSubject $subject): array {
		$translatableProps = $this->enrichers->translations->translationHandler->getTranslatableProperties($subject->schema);
		if (count($translatableProps) === 0) {
			return [];
		}

		$served = $this->enrichers->translations->languageService->getPreferredLanguage();
		$languageMeta = [];
		foreach ($translatableProps as $property) {
			$sourceLanguage = $this->resolveSourceLanguageForProperty(subject: $subject, property: $property);
			$languageMeta[$property] = $this->languageEntry(served: $served, sourceLanguage: $sourceLanguage);
		}

		return $this->withSidecarStatus(languageMeta: $languageMeta, uuid: (string) ($subject->entity->getUuid() ?? ''));
	}//end languageMetaFor()

	/**
	 * The language meta of one property before its sidecar status is known.
	 *
	 * @param string $served         The served language
	 * @param string $sourceLanguage The property's source language
	 *
	 * @return array{served: string, sourceLanguage: string, isSource: bool, status: string}
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private function languageEntry(string $served, string $sourceLanguage): array {
		return ['served' => $served, 'sourceLanguage' => $sourceLanguage, 'isSource' => ($served === $sourceLanguage), 'status' => 'source'];
	}//end languageEntry()

	/**
	 * Set the status of every property served in another language than its
	 * source from the translation sidecar: the row's status (draft when unset),
	 * or 'missing' when there is no row or it cannot be read.
	 *
	 * Without a uuid every status stays 'source'.
	 *
	 * @param array  $languageMeta The language meta per property
	 * @param string $uuid         The object uuid
	 *
	 * @return array The language meta with sidecar statuses
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private function withSidecarStatus(array $languageMeta, string $uuid): array {
		foreach ($languageMeta as $property => $entry) {
			if ($uuid === '' || $entry['isSource'] === true) {
				continue;
			}

			$slot = new TranslationSlot(objectUuid: $uuid, property: $property, language: $entry['served']);
			$languageMeta[$property]['status'] = $this->sidecarStatusOf(slot: $slot);
		}

		return $languageMeta;
	}//end withSidecarStatus()

	/**
	 * The sidecar status of one slot: from the page memo when the page asked it, else from its own row.
	 *
	 * @param TranslationSlot $slot The object, property and served language.
	 *
	 * @return string The row's status, or 'missing' when there is no row or it cannot be read.
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private function sidecarStatusOf(TranslationSlot $slot): string {
		$primed = $this->memo()->sidecarStatuses;
		if ($primed !== null && $primed['language'] === $slot->language && array_key_exists($slot->objectUuid, $primed['rows']) === true) {
			return ($primed['rows'][$slot->objectUuid][$slot->property] ?? 'missing');
		}

		try {
			return ($this->enrichers->translations->translationMapper->rowStatus(slot: $slot) ?? 'missing');
		} catch (\Throwable $e) {
			return 'missing';
		}
	}//end sidecarStatusOf()

	/**
	 * Resolve the source language for a single property from object override
	 * → schema modifier → register default.
	 *
	 * @param LanguageMetaSubject $subject  The schema, the register default and the raw object data with its `_translationMeta` block intact.
	 * @param string              $property The translatable property name.
	 *
	 * @return string Resolved BCP-47 source language.
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private function resolveSourceLanguageForProperty(LanguageMetaSubject $subject, string $property): string {
		$rule = new PropertySourceLanguage(schema: $subject->schema, registerDefault: $subject->registerDefault);
		return $rule->forProperty(body: $subject->preResolveData, property: $property);
	}//end resolveSourceLanguageForProperty()

	/**
	 * Handle extends containing a wildcard ($)
	 *
	 * @param ExtendDotRun $run     The pass: the data to extend, as a Dot, and the current depth
	 * @param array        $_extend The fields that should be extended; its wildcard entries leave it
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function handleWildcardExtends(ExtendDotRun $run, array &$_extend): array {
		if ($run->depth >= 10) {
			return $run->data->all();
		}

		foreach (self::takeWildcardExtends(extend: $_extend) as $root => $extends) {
			$run->key = (string)$root;
			$run->keyExtends = $extends;
			$this->extendWildcardRoot(run: $run);
		}

		return $run->data->all();
	}//end handleWildcardExtends()

	/**
	 * Take the wildcard entries off an extend list, grouped by the list property they apply to.
	 *
	 * @param array $extend The extend list; its wildcard entries leave it.
	 *
	 * @return array<string, array> The extends below each root, keeping a named override's path.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function takeWildcardExtends(array &$extend): array {
		$wildcardExtends = array_filter($extend, fn (string $key) => str_contains($key, '.$.'));

		$extendedRoots = [];
		foreach ($wildcardExtends as $key => $wildcardExtend) {
			unset($extend[$key]);

			[$root, $extends] = explode(separator: '.$.', string: $wildcardExtend, limit: 2);

			if (is_numeric($key) === true) {
				$extendedRoots[$root][] = $extends;
				continue;
			}

			[$root, $path] = explode(separator: '.$.', string: $key, limit: 2);
			$extendedRoots[$root][$path] = $extends;
		}

		return $extendedRoots;
	}//end takeWildcardExtends()

	/**
	 * Extend every entry of the list at the run's key with the key's nested extends.
	 *
	 * Only object entries have nested keys to extend; a scalar entry, such as a
	 * uuid in a list of references, is left as it is.
	 *
	 * @param ExtendDotRun $run The extend pass, on one wildcard root.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendWildcardRoot(ExtendDotRun $run): void {
		$data = $run->data->get(key: $run->key);
		if (is_iterable($data) === false) {
			return;
		}

		foreach ($data as $key => $date) {
			if (is_array($date) === true) {
				$data[$key] = $this->extendWildcardItem(run: $run, item: $date);
			}
		}

		$run->data->set($run->key, $data);
	}//end extendWildcardRoot()

	/**
	 * Extend one array item under a wildcard root, at the run's depth.
	 *
	 * @param ExtendDotRun $run The run of the wildcard root.
	 * @param array $item The item to extend.
	 *
	 * @return array The extended item.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendWildcardItem(ExtendDotRun $run, array $item): array {
		$nested = new ExtendDotRun();
		$nested->depth = $run->depth;
		return $this->handleExtendDot(request: new ExtendDotRequest(data: $item, extend: $run->keyExtends), run: $nested);
	}//end extendWildcardItem()

	/**
	 * Handle extends on a dot array
	 *
	 * @param ExtendDotRequest $request The data, the fields to extend and the links' exposure.
	 * @param ExtendDotRun     $run     The extend pass: its depth, whether all relations
	 *                                  extend, and the ids already handled on this path.
	 *
	 * @return array
	 *
	 * @throws \OCP\DB\Exception
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function handleExtendDot(ExtendDotRequest $request, ExtendDotRun $run): array {
		$_extend   = $request->extend;
		$data      = $this->handleWildcardExtends(run: self::wildcardRun(data: $request->data, depth: $run->depth + 1), _extend: $_extend);
		$run->data = new Dot($data);

		foreach ($_extend as $override => $key) {
			// Skip keys that are absent, and special '@' fields.
			if ($run->data->has(keys: $key) === false || str_starts_with($key, '@') === true) {
				continue;
			}

			$run->override = $override;
			$run->key      = $key;
			$this->extendDotEntry(request: $request, run: $run);
		}

		return $run->data->jsonSerialize();
	}//end handleExtendDot()

	/**
	 * Extend one key of the dot pass, with its exposure descriptor and the extends nested below it.
	 *
	 * @param ExtendDotRequest $request The pass: its extend list and exposure descriptors
	 * @param ExtendDotRun     $run     The pass state, its data and current override and key set
	 *
	 * @return void
	 */
	private function extendDotEntry(ExtendDotRequest $request, ExtendDotRun $run): void {
		$key             = $run->key;
		$run->descriptor = ($request->exposures[$key] ?? null);
		$run->keyExtends = self::nestedExtends(extend: $request->extend, key: $key);
		$this->extendDotKey(run: $run);
	}//end extendDotEntry()

	/**
	 * The extend entries below one key, relative to it: `owner.address` under `owner` is `address`.
	 *
	 * @param array  $extend The extend list
	 * @param string $key    The extended key
	 *
	 * @return array The nested extends, keyed as in the extend list
	 */
	private static function nestedExtends(array $extend, string $key): array {
		return array_map(
			fn (string $extendedKey) => substr(string: $extendedKey, offset: strlen($key) + 1),
			array_filter(
				$extend,
				fn (string $singleKey) => str_starts_with(haystack: $singleKey, needle: $key . '.')
			)
		);
	}//end nestedExtends()

	/**
	 * A wildcard pass over the data at the given depth.
	 *
	 * @param array $data  The data to extend
	 * @param int   $depth The depth of the pass
	 *
	 * @return ExtendDotRun
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function wildcardRun(array $data, int $depth): ExtendDotRun {
		$run        = new ExtendDotRun();
		$run->data  = new Dot($data);
		$run->depth = $depth;

		return $run;
	}//end wildcardRun()

	/**
	 * Extend the value at the run's key: a list of references or a single one.
	 *
	 * @param ExtendDotRun $run The extend pass, on one key.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendDotKey(ExtendDotRun $run): void {
		$value = $run->data->get(key: $run->key);

		// Make sure arrays are arrays.
		if ($value instanceof Dot) {
			$value = $value->jsonSerialize();
		}

		if ($value === null) {
			return;
		}

		if (is_array($value) === true) {
			$this->extendDotArray(run: $run, value: $value);
			return;
		}

		$this->extendDotSingle(run: $run, value: $value);
	}//end extendDotKey()

	/**
	 * Extend an array at the run's key: an already rendered object stays one object, anything else is a list of references.
	 *
	 * @param ExtendDotRun $run   The extend pass, on one key.
	 * @param array        $value The array at the key.
	 *
	 * @return void
	 */
	private function extendDotArray(ExtendDotRun $run, array $value): void {
		if (array_is_list($value) === false && (isset($value['id']) === true || isset($value['@self']) === true)) {
			// A single reference the nested render already extended: keep the object, not a list of its fields.
			self::storeExtended(run: $run, value: $this->applyLinkExposure(rendered: $value, descriptor: $run->descriptor));
			return;
		}

		$this->extendDotList(run: $run, value: $value);
	}//end extendDotArray()

	/**
	 * Put an extended value where the run's extend entry sends it: its non-numeric list key, else the dot path.
	 *
	 * @param ExtendDotRun $run   The extend pass, on one key.
	 * @param mixed        $value The extended value.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function storeExtended(ExtendDotRun $run, mixed $value): void {
		if (is_numeric($run->override) === false) {
			$run->data->set(keys: $run->override, value: $value);
			return;
		}

		$run->data->set(keys: $run->key, value: $value);
	}//end storeExtended()

	/**
	 * Extend a list of references, skipping nulls and '@' values, and reset its keys.
	 *
	 * @param ExtendDotRun $run   The extend pass, on one key.
	 * @param array        $value The list at the key.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendDotList(ExtendDotRun $run, array $value): void {
		$value = array_filter(
			$value,
			fn ($v) => $v !== null
				&& (is_string($v) === false || str_starts_with(haystack: $v, needle: '@') === false)
		);
		$renderedValue = array_map(
			fn ($identifier) => $this->extendDotListItem(run: $run, identifier: $identifier),
			$value
		);

		self::storeExtended(run: $run, value: array_values(array_filter($renderedValue, fn ($v) => $v !== null)));
	}//end extendDotList()

	/**
	 * Extend one entry of a list of references.
	 *
	 * An entry that is already an extended object (it has 'id' or '@self')
	 * still gets the link exposure: an extend that arrives pre-rendered is the
	 * same far record reached through the same link, and skipping the
	 * projection would be a control any caller can step around by asking for
	 * the wildcard form. Projecting twice is harmless. A reference whose object
	 * is not found keeps its original identifier, so imported external
	 * references stay intact.
	 *
	 * @param ExtendDotRun $run        The extend pass, on one key.
	 * @param mixed        $identifier The list entry.
	 *
	 * @return mixed The rendered entry, the kept identifier, or null to drop it.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendDotListItem(ExtendDotRun $run, mixed $identifier): mixed {
		if (is_array($identifier) === true) {
			return $this->exposedListItem(run: $run, item: $identifier);
		}

		$object = $this->getObject(id: $identifier);
		if ($object === null) {
			return $this->missingListItem(identifier: $identifier);
		}

		if (in_array(self::visitKey(object: $object), $run->visitedIds, true) === true) {
			return ['@circular' => true, 'id' => $object->getUuid()];
		}

		return $this->renderExtendedObject(run: $run, object: $object);
	}//end extendDotListItem()

	/**
	 * Log a list item that is not in the preloaded cache and keep its identifier.
	 *
	 * @param mixed $identifier The identifier of the missing item.
	 *
	 * @return mixed The identifier, unchanged.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function missingListItem(mixed $identifier): mixed {
		$this->logExtendMiss(
			message: '[RenderObject] Object not found in preloaded cache - preserving original UUID',
			context: ['identifier' => $identifier, 'context' => 'extend_array_processing']
		);
		return $identifier;
	}//end missingListItem()

	/**
	 * A list entry that is already an array: an extended object gets the link exposure, anything else is dropped.
	 *
	 * @param ExtendDotRun $run  The extend pass, on one key.
	 * @param array        $item The list entry.
	 *
	 * @return array|null The projected entry, or null to drop it.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function exposedListItem(ExtendDotRun $run, array $item): ?array {
		if (isset($item['id']) === true || isset($item['@self']) === true) {
			return $this->applyLinkExposure(rendered: $item, descriptor: $run->descriptor);
		}

		return null;
	}//end exposedListItem()

	/**
	 * Log a reference the extend could not find.
	 *
	 * @param string $message The log message.
	 * @param array  $context The identifier and the extend path it was on.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function logExtendMiss(string $message, array $context): void {
		$this->runtime->logger->debug(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $context);
	}//end logExtendMiss()

	/**
	 * Render an extended object one level deeper, with the key's nested extends and link exposure.
	 *
	 * @param ExtendDotRun $run    The extend pass, on one key.
	 * @param ObjectEntity $object The object to render.
	 *
	 * @return array The rendered object.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RenderRequest is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function renderExtendedObject(ExtendDotRun $run, ObjectEntity $object): array {
		$subExtend = self::subExtendOf(run: $run);
		$memoKey = $this->pageExtendedRenderKey(run: $run, object: $object);
		if ($memoKey !== null && array_key_exists($memoKey, $this->memo()->extendedRenders) === true) {
			return $this->applyLinkExposure(rendered: $this->memo()->extendedRenders[$memoKey], descriptor: $run->descriptor);
		}

		$rendered = $this->render(
			entity: $object,
			request: RenderRequest::nested(extend: $subExtend, path: new RenderPath(depth: $run->depth + 1, visitedIds: $run->visitedIds))
		)->jsonSerialize();
		if ($memoKey !== null) {
			$this->memo()->extendedRenders[$memoKey] = $rendered;
		}

		return $this->applyLinkExposure(rendered: $rendered, descriptor: $run->descriptor);
	}//end renderExtendedObject()

	/**
	 * The extends a nested render gets: the run's key extends, led by `all` when the run carries it.
	 *
	 * @param ExtendDotRun $run The extend run.
	 *
	 * @return array The extends for the nested render.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function subExtendOf(ExtendDotRun $run): array {
		if ($run->allFlag === true) {
			return array_merge(['all'], $run->keyExtends);
		}

		return $run->keyExtends;
	}//end subExtendOf()

	/**
	 * Whether a full page render is in progress (PERF-8).
	 *
	 * @return bool
	 */
	private function pageRenderActive(): bool {
		return $this->memo()->extendedRenders !== null;
	}//end pageRenderActive()

	/**
	 * The page-render memo key of an extended object, or null when its rendering may differ per row.
	 *
	 * Only an object with nothing further to extend is kept: its rendering
	 * then depends on the object, the depth and whether it closes a cycle on
	 * this row's path, never on the rest of the path. An extend that reaches
	 * further (`caseType.status`, `all`) walks the row's own path, so it is
	 * rendered per row as before.
	 *
	 * @param ExtendDotRun $run    The extend pass, on one key.
	 * @param ObjectEntity $object The extended object.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-list-renders-each-extended-object-once
	 */
	private function pageExtendedRenderKey(ExtendDotRun $run, ObjectEntity $object): ?string {
		$key = self::visitKey(object: $object);
		if ($this->memo()->extendedRenders === null || self::extendsFurther(run: $run) === true || $key === null) {
			return null;
		}

		$closesCycle = in_array($key, $run->visitedIds, true);
		return $key.'|'.($run->depth + 1).'|'.(int) $closesCycle;
	}//end pageExtendedRenderKey()

	/**
	 * Whether the extended object extends something in turn (`caseType.status`, `all`).
	 *
	 * @param ExtendDotRun $run The extend pass, on one key.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-list-renders-each-extended-object-once
	 */
	private static function extendsFurther(ExtendDotRun $run): bool {
		return $run->keyExtends !== [] || $run->allFlag === true;
	}//end extendsFurther()

	/**
	 * Extend a single reference, by UUID or by URL ending in it.
	 *
	 * Values starting with '@' or '_' are left alone. An object that was not
	 * preloaded is skipped rather than queried, to prevent N+1 queries.
	 *
	 * @param ExtendDotRun $run   The extend pass, on one key.
	 * @param mixed        $value The value at the key.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendDotSingle(ExtendDotRun $run, mixed $value): void {
		if (self::isReservedValue(value: $value) === true) {
			return;
		}

		$value = self::identifierOf(value: $value);

		$object = $this->getObject(id: $value);
		if ($object === null) {
			$this->logMissingSingle(identifier: $value);
			return;
		}

		self::storeExtended(run: $run, value: $this->renderedSingle(run: $run, object: $object));
	}//end extendDotSingle()

	/**
	 * Render a single reference, replaced by a cycle marker when it closes a cycle.
	 *
	 * @param ExtendDotRun $run    The extend run.
	 * @param ObjectEntity $object The referenced object.
	 *
	 * @return array The rendered object, or the cycle marker.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function renderedSingle(ExtendDotRun $run, ObjectEntity $object): array {
		// A single reference is rendered even when it closes a cycle; the cycle marker then replaces it.
		$rendered = $this->renderExtendedObject(run: $run, object: $object);
		if (in_array(self::visitKey(object: $object), $run->visitedIds, true) === true) {
			return ['@circular' => true, 'id' => $object->getUuid()];
		}

		return $rendered;
	}//end renderedSingle()

	/**
	 * Log a single reference that is not in the preloaded cache.
	 *
	 * @param mixed $identifier The identifier of the missing object.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function logMissingSingle(mixed $identifier): void {
		$this->logExtendMiss(
			message: '[RenderObject] Single object not found in preloaded cache - skipping to prevent N+1 query',
			context: ['identifier' => $identifier, 'context' => 'extend_single_processing']
		);
	}//end logMissingSingle()

	/**
	 * Whether a value is a string starting with '@' or '_', which an extend leaves alone.
	 *
	 * @param mixed $value The value at the key.
	 *
	 * @return bool
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function isReservedValue(mixed $value): bool {
		return is_string($value) === true
			&& (str_starts_with(haystack: $value, needle: '@') === true || str_starts_with(haystack: $value, needle: '_') === true);
	}//end isReservedValue()

	/**
	 * The identifier a value names: the last path segment of a URL, else the value itself.
	 *
	 * @param mixed $value The value at the key.
	 *
	 * @return mixed The identifier.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function identifierOf(mixed $value): mixed {
		if (filter_var($value, FILTER_VALIDATE_URL) === false) {
			return $value;
		}

		$pathExploded = explode('/', parse_url($value, PHP_URL_PATH));

		return end($pathExploded);
	}//end identifierOf()


	/**
	 * The relation descriptors that declare a field set, keyed by property.
	 *
	 * Resolved through {@see RelationTypeResolver}, which is the one reader of
	 * `x-openregister-relation-types`. Reading the annotation here instead
	 * would be a second reader of one vocabulary, and the two would drift.
	 *
	 * Empty for a schema that declares no exposure, which is every schema
	 * written before this change: an undeclared `exposes` narrows nothing.
	 *
	 * @param Schema|null $schema The schema being rendered.
	 *
	 * @return array<string, array<string, mixed>> The descriptors, keyed by property name.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function exposuresFor(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		$this->relationTypes ??= new RelationTypeResolver();

		$exposures = [];
		foreach ($this->relationTypes->descriptors(schema: $schema) as $property => $descriptor) {
			if ($this->exposureRules()->declaresExposure(relationType: $descriptor) === true) {
				$exposures[(string)$property] = $descriptor;
			}
		}

		return $exposures;
	}//end exposuresFor()

	/**
	 * The link exposure rules.
	 *
	 * @return LinkExposure
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function exposureRules(): LinkExposure {
		$this->linkExposure ??= new LinkExposure();

		return $this->linkExposure;
	}//end exposureRules()

	/**
	 * Narrow one extended far record to what its link declares it exposes.
	 *
	 * 🔑 THERE IS NO SECOND PERMISSION EVALUATOR HERE, and that is the design
	 * (D-4). The record reached this point through the read check of the extend,
	 * and the readable set is whatever survived `renderEntity()`, which has
	 * already run the far schema's own property rules through
	 * `PropertyRbacHandler`. This takes that answer as its argument and
	 * intersects the declared set with it, so a link never shows more than the
	 * reader may read on the far record.
	 *
	 * `id` is the render envelope and is never withheld. `@self` keeps what
	 * {@see LinkExposure::envelope()} leaves of it.
	 *
	 * @param array<string, mixed>      $rendered   The far record as renderEntity answered it.
	 * @param array<string, mixed>|null $descriptor The relation descriptor, or null when the link declares none.
	 *
	 * @return array<string, mixed> The projection.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function applyLinkExposure(array $rendered, ?array $descriptor): array {
		if ($descriptor === null) {
			return $rendered;
		}

		[$envelope, $body] = self::splitEnvelope(rendered: $rendered);

		$projected = $this->exposureRules()->project(
			farObject: $body,
			visible: $this->exposureRules()->visibleProperties(relationType: $descriptor, readable: array_map('strval', array_keys($body)))
		);

		if (is_array($envelope['@self'] ?? null) === true) {
			$envelope['@self'] = $this->exposureRules()->envelope(self: $envelope['@self'], shown: $projected);
		}

		return array_merge($projected, $envelope);
	}//end applyLinkExposure()

	/**
	 * Split a rendered record into its envelope (`id` and `@` keys) and its body.
	 *
	 * @param array<string, mixed> $rendered The rendered record.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The envelope and the body.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private static function splitEnvelope(array $rendered): array {
		$envelope = [];
		$body = [];
		foreach ($rendered as $property => $value) {
			$property = (string)$property;
			if ($property === 'id' || str_starts_with($property, '@') === true) {
				$envelope[$property] = $value;
				continue;
			}

			$body[$property] = $value;
		}

		return [$envelope, $body];
	}//end splitEnvelope()

	/**
	 * Extends an object with additional data based on the extension configuration
	 *
	 * @param RenderRun $render The render: the entity, its data so far and the extend list, depth and visited ids
	 *
	 * @return array The extended object data
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendObject(RenderRun $render): array {
		$context = $render->context;

		// Add register and schema context to @self if requested.
		$objectData = $this->withExtendedSelf(render: $render);

		// Object-source relations first: a property whose `$ref` targets a
		// schema served by an object-source provider must resolve through THAT
		// provider — its raw key (often a plain integer) would otherwise be
		// looked up against native object storage and can match an unrelated
		// object entirely. Resolved keys are removed from the extend list so the
		// generic path below never sees them.
		$run = self::sourceRefRun(entity: $render->entity, context: $context);
		$run->objectData = $objectData;
		$this->extendObjectSourceRefs(run: $run);

		$this->preloadOwnExtendTargets(run: $run);

		return $this->extendRemaining(run: $run, context: $context);
	}//end extendObject()

	/**
	 * Merge the requested register and schema context into `@self`.
	 *
	 * @param RenderRun $render The render: the entity, its data so far and the extend list
	 *
	 * @return array The object data, `@self` enriched when `@self.register` or `@self.schema` is extended
	 */
	private function withExtendedSelf(RenderRun $render): array {
		$objectData = $render->data;
		$extend     = $render->context->selection->extend;
		if (in_array('@self.register', $extend) === false && in_array('@self.schema', $extend) === false) {
			return $objectData;
		}

		$objectData['@self'] = array_replace(
			($objectData['@self'] ?? []),
			$this->extendedSelf(entity: $render->entity, extend: $extend)
		);
		return $objectData;
	}//end withExtendedSelf()

	/**
	 * The generic extend pass over what the object-source pass left in the extend list.
	 *
	 * @param SourceRefRun  $run     The object-source pass: the entity, its data and remaining extend list
	 * @param RenderContext $context The render context, for its depth and visited ids
	 *
	 * @return array The extended object data
	 */
	private function extendRemaining(SourceRefRun $run, RenderContext $context): array {
		$dotRun = new ExtendDotRun();
		$dotRun->depth      = $context->path->depth;
		$dotRun->allFlag    = in_array('all', $run->extend, true);
		$dotRun->visitedIds = $context->path->visitedIds;

		$request = new ExtendDotRequest(
			data: $run->objectData,
			extend: $run->extend,
			exposures: $this->exposuresFor(schema: $this->getSchema(id: $run->entity->getSchema()))
		);

		return $this->handleExtendDot(request: $request, run: $dotRun);
	}//end extendRemaining()

	/**
	 * The object-source pass for an entity's extend list.
	 *
	 * @param ObjectEntity  $entity  The entity being extended.
	 * @param RenderContext $context The render options.
	 *
	 * @return SourceRefRun The pass, without the object data.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private static function sourceRefRun(ObjectEntity $entity, RenderContext $context): SourceRefRun {
		$run = new SourceRefRun();
		$run->entity = $entity;
		$run->extend = $context->selection->extend;
		$run->depth = $context->path->depth;
		$run->visitedIds = ($context->path->visitedIds ?? []);

		return $run;
	}//end sourceRefRun()

	/**
	 * Batch preload all UUIDs the extend will resolve, in a SINGLE database query.
	 *
	 * During a full page render renderRows() has already batch-preloaded every
	 * extend UUID for the whole page into $objectsCache, so depth 0 skips it while a
	 * page render is active; nested (depth > 0) extends still preload their own children.
	 *
	 * @param SourceRefRun $run The finished object-source pass.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function preloadOwnExtendTargets(SourceRefRun $run): void {
		if ($this->pageRenderActive() === true && $run->depth === 0) {
			return;
		}

		$this->preloadExtendTargets(
			run: $run,
			uuids: $this->collectUuidsForExtend(objectData: $run->objectData, extend: $run->extend)
		);
	}//end preloadOwnExtendTargets()

	/**
	 * The register and schema of an entity that its extend list asks to put on @self.
	 *
	 * @param ObjectEntity $entity The entity being extended.
	 * @param array        $extend The extend list.
	 *
	 * @return array<string, array> The serialized register and schema, each only when asked for and found.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendedSelf(ObjectEntity $entity, array $extend): array {
		$self = [];
		if (in_array('@self.register', $extend) === true) {
			$self['register'] = $this->getRegister(id: $entity->getRegister())?->jsonSerialize();
		}

		if (in_array('@self.schema', $extend) === true) {
			$self['schema'] = $this->getSchema(id: $entity->getSchema())?->jsonSerialize();
		}

		return array_filter($self, static fn ($part): bool => $part !== null);
	}//end extendedSelf()

	/**
	 * Load the objects an extend will resolve in one query and keep them in the render's object cache.
	 *
	 * @param SourceRefRun $run   The object-source pass: the entity being extended, whose register scopes the
	 *                            load, and its extend list, whose referenced schemas scope the load first.
	 * @param array        $uuids The identifiers to load.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function preloadExtendTargets(SourceRefRun $run, array $uuids): void {
		if (empty($uuids) === true) {
			return;
		}

		$preloadedObjects = $this->stores->mappers->objectCacheService->preloadObjects(
			identifiers: $uuids,
			registerId: $this->registerIdOf(entity: $run->entity),
			schemaIds: $this->extendTargetSchemaIds(entities: [$run->entity], extend: $run->extend)
		);
		$this->cacheExtendTargets(objects: $preloadedObjects);

		$this->logPreloaded(purpose: 'extend', counts: ['requestedUuids' => count($uuids), 'loadedObjects' => count($preloadedObjects)]);
	}//end preloadExtendTargets()

	/**
	 * The register id an entity lives in, or null when it has none.
	 *
	 * @param ObjectEntity $entity The entity.
	 *
	 * @return int|null The register id.
	 */
	private function registerIdOf(ObjectEntity $entity): ?int {
		$register = $entity->getRegister();
		if ($register === null || is_numeric($register) === false) {
			return null;
		}

		return (int)$register;
	}//end registerIdOf()

	/**
	 * The register every entity on a page lives in, or null when they differ.
	 *
	 * @param array<int, mixed> $entities The page's entities.
	 *
	 * @return int|null The shared register id.
	 */
	private function sharedRegisterIdOf(array $entities): ?int {
		$registerIds = [];
		foreach ($entities as $entity) {
			if ($entity instanceof ObjectEntity === true) {
				$registerIds[] = $this->registerIdOf(entity: $entity);
			}
		}

		$distinct = array_values(array_unique($registerIds));
		if (count($distinct) !== 1) {
			return null;
		}

		return $distinct[0];
	}//end sharedRegisterIdOf()

	/**
	 * Resolve explicitly-extended `$ref` properties whose target schema is
	 * served by an object-source provider.
	 *
	 * The stored value of such a property is the EXTERNAL system's raw key
	 * (for a database-backed schema: the row's primary key, often a small
	 * integer). Resolving that key against native object storage — what the
	 * generic extend path does — can match an unrelated native object. Each
	 * matching key is resolved through the target schema's provider instead
	 * and removed from the extend list.
	 *
	 * Explicit extend keys only: `_extend=all` does not traverse object-source
	 * references (their raw keys are preserved un-expanded).
	 *
	 * @param SourceRefRun $run The pass over an entity; resolved references land in its data, their keys leave its extends.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function extendObjectSourceRefs(SourceRefRun $run): void {
		if ($this->runtime->extensions->objectSourceRegistry === null || $run->extend === []) {
			return;
		}

		$schema = $this->getSchema(id: $run->entity->getSchema());
		foreach (($schema?->getProperties() ?? []) as $name => $definition) {
			if ($this->isSourceRefProperty(run: $run, property: [$name => $definition]) === true) {
				$this->resolveSourceRefProperty(run: $run, name: $name);
			}
		}
	}//end extendObjectSourceRefs()

	/**
	 * Whether an extended property references an enabled object source.
	 *
	 * @param SourceRefRun $run      The pass; receives the target, provider, config and register.
	 * @param array        $property The property definition, keyed by the property name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function isSourceRefProperty(SourceRefRun $run, array $property): bool {
		$definition = reset($property);

		return is_array($definition) === true
			&& in_array(key($property), $run->extend, true) === true
			&& $this->sourceRefTarget(run: $run, definition: $definition) === true;
	}//end isSourceRefProperty()

	/**
	 * Find the enabled object-source provider a property's `$ref` points at, and the entity's register.
	 *
	 * An INT is as valid a `$ref` as a slug: ImportHandler rewrites a slug
	 * `$ref` to the resolved schema id, and getSchema() accepts both.
	 *
	 * @param SourceRefRun $run        The pass; receives the target, provider, config and register.
	 * @param array        $definition The property definition.
	 *
	 * @return bool True when the property references an enabled object source in a known register.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function sourceRefTarget(SourceRefRun $run, array $definition): bool {
		$objectSource = $this->targetObjectSource(run: $run, definition: $definition);
		if ($objectSource === null) {
			return false;
		}

		$run->provider = $this->runtime->extensions->objectSourceRegistry->get((string)$objectSource['provider']);
		if ($run->provider?->isEnabled() !== true) {
			return false;
		}

		$run->register ??= $this->getRegister(id: $run->entity->getRegister());
		$run->config = ($objectSource['config'] ?? []);
		return $run->register !== null;
	}//end sourceRefTarget()

	/**
	 * Set the run's target schema from the property's `$ref` and return that schema's object source.
	 *
	 * @param SourceRefRun $run The source-ref run; its target is set.
	 * @param array $definition The property definition.
	 *
	 * @return array|null The object source, or null when the property has no schema ref or the target has no object source.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function targetObjectSource(SourceRefRun $run, array $definition): ?array {
		$ref = ($definition['$ref'] ?? ($definition['items']['$ref'] ?? null));
		if (self::isSchemaRef(ref: $ref) === false) {
			return null;
		}

		$run->target = $this->getSchema(id: $ref);
		return $run->target?->getObjectSource();
	}//end targetObjectSource()

	/**
	 * Whether a `$ref` value can name a schema: an integer or a non-empty string.
	 *
	 * @param mixed $ref The `$ref` value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private static function isSchemaRef(mixed $ref): bool {
		return is_int($ref) === true || (is_string($ref) === true && $ref !== '');
	}//end isSchemaRef()

	/**
	 * Resolve one property's raw external keys through its provider, and take the property off the extend list.
	 *
	 * An associative array is an object already embedded by an earlier extend
	 * pass, so its values are never treated as ids. The generic extend path
	 * must never see the key: a raw external key resolved against native
	 * storage can match a foreign object.
	 *
	 * @param SourceRefRun $run  The pass, on one property's target.
	 * @param mixed        $name The property name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function resolveSourceRefProperty(SourceRefRun $run, mixed $name): void {
		$value = ($run->objectData[$name] ?? null);
		if (is_array($value) === true) {
			if (array_is_list($value) === true) {
				$run->objectData[$name] = array_map(fn ($identifier) => $this->resolveSourceRef(run: $run, identifier: $identifier), $value);
			}
		} elseif ($value !== null) {
			$run->objectData[$name] = $this->resolveSourceRef(run: $run, identifier: $value);
		}

		$run->extend = self::extendWithout(extend: $run->extend, name: $name);
	}//end resolveSourceRefProperty()

	/**
	 * The extends without the given property and its dotted sub-extends.
	 *
	 * @param array $extend The extends.
	 * @param mixed $name The property name.
	 *
	 * @return array The remaining extends, re-indexed.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private static function extendWithout(array $extend, mixed $name): array {
		return array_values(
			array_filter(
				$extend,
				fn ($key) => ((string)$key) !== $name
					&& str_starts_with((string)$key, $name . '.') === false
			)
		);
	}//end extendWithout()

	/**
	 * Render the external row a raw key names, or keep the raw key when it is not scalar or the row is absent.
	 *
	 * @param SourceRefRun $run        The pass, on one property's target.
	 * @param mixed        $identifier The raw key.
	 *
	 * @return mixed The rendered row, or the raw key.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RenderRequest is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function resolveSourceRef(SourceRefRun $run, mixed $identifier): mixed {
		if (is_scalar($identifier) === false) {
			return $identifier;
		}

		$related = $this->findSourceRow(run: $run, identifier: (string) $identifier);
		if ($related === null) {
			return $identifier;
		}

		return $this->render(
			entity: $related,
			request: RenderRequest::nested(extend: [], path: new RenderPath(depth: ($run->depth + 1), visitedIds: $run->visitedIds))
		)->jsonSerialize();
	}//end resolveSourceRef()

	/**
	 * The external row a raw key names: asked once per page render, every time outside one.
	 *
	 * A list extends the same few external rows on many rows; during a page render
	 * the first answer (found or absent) is kept, by provider, register, target,
	 * source config and key, until the page ends. A single read asks as before.
	 *
	 * @param SourceRefRun $run        The pass, on one property's target.
	 * @param string       $identifier The raw key.
	 *
	 * @return ObjectEntity|null The row, or null when the source has none.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function findSourceRow(SourceRefRun $run, string $identifier): ?ObjectEntity {
		$source = new SourcedTable(table: new RegisterSchema(register: $run->register, schema: $run->target), config: $run->config);
		if ($this->pageRenderActive() === false) {
			return $run->provider->find(source: $source, id: $identifier);
		}

		$key = self::sourceRowKey(run: $run, identifier: $identifier);
		if (array_key_exists($key, $this->memo()->sourceRows) === false) {
			$this->memo()->sourceRows[$key] = $run->provider->find(source: $source, id: $identifier);
		}

		return $this->memo()->sourceRows[$key];
	}//end findSourceRow()

	/**
	 * The page memo key of one source row: provider, register, target schema, source config and identifier.
	 *
	 * @param SourceRefRun $run        The source reference being resolved.
	 * @param string       $identifier The row identifier.
	 *
	 * @return string The memo key.
	 */
	private static function sourceRowKey(SourceRefRun $run, string $identifier): string {
		return implode(
			'|',
			[
				spl_object_id($run->provider),
				(string) $run->register?->getId(),
				(string) $run->target?->getId(),
				md5((string) json_encode($run->config)),
				$identifier,
			]
		);
	}//end sourceRowKey()

	/**
	 * Collect all UUIDs from object data for properties that will be extended.
	 *
	 * This method scans the object data for all UUIDs in properties that match
	 * the extend configuration, so they can be batch-loaded in a single query.
	 *
	 * @param array $objectData The object data to scan
	 * @param array $extend The properties to extend
	 *
	 * @return array Array of UUIDs to preload
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function collectUuidsForExtend(array $objectData, array $extend): array {
		$uuids = [];
		$dataDot = new Dot($objectData);

		foreach ($extend as $key) {
			// Get the base property name (before any dots for nested extends).
			$baseProp = explode('.', $key)[0];

			// Skip special keys.
			if (str_starts_with($key, '@') === false && $dataDot->has($baseProp) === true) {
				$uuids = array_merge($uuids, $this->uuidsIn(value: $dataDot->get($baseProp)));
			}
		}

		return array_unique($uuids);
	}//end collectUuidsForExtend()

	/**
	 * The UUIDs in a property value: a single one, or the ones in a list.
	 *
	 * Validates with a regex to support non-RFC 4122 compliant UUIDs (e.g.,
	 * GEMMA ArchiMate UUIDs which have non-standard variant bits).
	 *
	 * @param mixed $value The property value.
	 *
	 * @return array The UUIDs.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function uuidsIn(mixed $value): array {
		$candidates = [$value];
		if (is_array($value) === true) {
			$candidates = $value;
		}

		return array_values(
			array_filter($candidates, fn ($item) => is_string($item) === true && $this->isUuidLike(value: $item) === true)
		);
	}//end uuidsIn()

	/**
	 * The inverse relation batch loader.
	 *
	 * @return InverseRelationPreload
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function inversePreload(): InverseRelationPreload {
		$this->inversePreload ??= new InverseRelationPreload(support: $this->inverseSupport());

		return $this->inversePreload;
	}//end inversePreload()

	/**
	 * The inverse property filler.
	 *
	 * @return InverseRelationRender
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function inverseRelations(): InverseRelationRender {
		$this->inverseRender ??= new InverseRelationRender(
			support: $this->inverseSupport(),
			preload: $this->inversePreload()
		);

		return $this->inverseRender;
	}//end inverseRelations()

	/**
	 * The lookups inverse relation rendering takes from this renderer.
	 *
	 * @return InverseRenderSupport
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function inverseSupport(): InverseRenderSupport {
		if ($this->inverseSupport !== null) {
			return $this->inverseSupport;
		}

		$this->inverseSupport = new InverseRenderSupport(
			mapper: $this->stores->mappers->catalog->tables(),
			logger: $this->runtime->logger,
			schemas: new InverseSchemaLookups(
				find: fn (int|string $id): ?Schema => $this->getSchema(id: $id),
				resolveId: fn (string $ref): string => $this->resolveSchemaReference(schemaRef: $ref)
			),
			objects: $this->inverseObjectHooks(),
		);

		return $this->inverseSupport;
	}//end inverseSupport()

	/**
	 * The object hooks inverse relation rendering calls back into: caching, rendering and the read check.
	 *
	 * @return InverseObjectHooks
	 */
	private function inverseObjectHooks(): InverseObjectHooks {
		return new InverseObjectHooks(
			cache: new InverseRelationCache(
				remember: function (ObjectEntity $object): void {
					$this->objectsCache[$object->getUuid()] = $object;
				}
			),
			render: fn (ObjectEntity $object): array => $this->renderRelated(object: $object),
			rememberBehind: fn (array $objects) => $this->cacheReferencingObjects(objects: $objects),
			readable: fn (array $objects): array => $this->readableInverseObjects(objects: $objects)
		);
	}//end inverseObjectHooks()

	/**
	 * Render a related object to its full data, as a regular _extend does.
	 *
	 * @param ObjectEntity $object The related object.
	 *
	 * @return array The rendered data.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RenderRequest is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function renderRelated(ObjectEntity $object): array {
		return $this->render(entity: $object, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 1, visitedIds: [])))->jsonSerialize();
	}//end renderRelated()

	/**
	 * Put referencing objects with a UUID into the objects cache, ahead of what it already holds.
	 *
	 * @param ObjectEntity[] $objects The referencing objects.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cacheReferencingObjects(array $objects): void {
		$objectsToCache = [];
		foreach ($objects as $object) {
			if ($object->getUuid() !== null) {
				$objectsToCache[$object->getUuid()] = $object;
			}
		}

		$this->objectsCache = array_merge($objectsToCache, $this->objectsCache);
	}//end cacheReferencingObjects()

	/**
	 * Resolve schema reference to actual schema ID
	 *
	 * @param string $schemaRef The schema reference (ID, UUID, path, or slug)
	 *
	 * @return string The resolved schema ID
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function resolveSchemaReference(string $schemaRef): string {
		// Remove query parameters if present (e.g., "schema?key=value" -> "schema").
		$cleanSchemaRef = $this->removeQueryParameters(reference: $schemaRef);

		// If it's already a numeric ID, return it.
		if (is_numeric($cleanSchemaRef) === true) {
			return $cleanSchemaRef;
		}

		// If all else fails, try to use the reference as-is.
		return ($this->schemaIdByUuid(reference: $cleanSchemaRef)
			?? $this->schemaIdByPath(reference: $cleanSchemaRef)
			?? $this->schemaIdBySlug(slug: $cleanSchemaRef)
			?? $cleanSchemaRef);
	}//end resolveSchemaReference()

	/**
	 * The id of the schema a UUID names.
	 *
	 * @param string $reference The schema reference.
	 *
	 * @return string|null The id, or null when the reference is no UUID or no schema answers to it.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function schemaIdByUuid(string $reference): ?string {
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $reference) !== 1) {
			return null;
		}

		try {
			return (string)$this->stores->mappers->catalog->schemas()->find($reference)->getId();
		} catch (\Exception $e) {
			return null;
		}
	}//end schemaIdByUuid()

	/**
	 * The id of the schema a JSON Schema path names by its last segment (e.g. "#/components/schemas/organisatie").
	 *
	 * Bypasses RBAC and multi-tenancy: this is an internal schema resolution.
	 *
	 * @param string $reference The schema reference.
	 *
	 * @return string|null The id, or null when the reference is no path or no slug matches, ignoring case.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function schemaIdByPath(string $reference): ?string {
		if (str_contains($reference, '/') === false) {
			return null;
		}

		// Remove any file extension or fragment.
		$lastSegment = preg_replace('/\.[^.]*$/', '', basename($reference));
		return $this->firstSchemaIdWithSlug(slug: strtolower(preg_replace('/#.*$/', '', $lastSegment)));
	}//end schemaIdByPath()

	/**
	 * The id of the first schema whose slug is the given one, case-insensitively.
	 *
	 * @param string $slug The lower-case slug to look for.
	 *
	 * @return string|null The schema id, or null when none matches or the lookup fails.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function firstSchemaIdWithSlug(string $slug): ?string {
		try {
			$schemas = $this->stores->mappers->catalog->schemas()->findAll(_rbac: false, _multitenancy: false);
		} catch (\Exception $e) {
			return null;
		}

		$matches = array_filter($schemas, static fn ($schema) => strtolower($schema->getSlug() ?? '') === $slug);
		if ($matches === []) {
			return null;
		}

		return (string)reset($matches)->getId();
	}//end firstSchemaIdWithSlug()

	/**
	 * The id of the one schema with a slug.
	 *
	 * Bypasses RBAC and multi-tenancy: this is an internal schema resolution.
	 *
	 * @param string $slug The slug.
	 *
	 * @return string|null The id, or null unless exactly one schema has the slug.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function schemaIdBySlug(string $slug): ?string {
		$schemas = $this->stores->mappers->catalog->schemas()->findAll(filters: ['slug' => $slug], _rbac: false, _multitenancy: false);
		if (count($schemas) === 1) {
			return (string)array_shift($schemas)->getId();
		}

		return null;
	}//end schemaIdBySlug()

	/**
	 * Removes query parameters from a reference string.
	 *
	 * @param string $reference The reference string that may contain query parameters
	 *
	 * @return string The reference string without query parameters
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function removeQueryParameters(string $reference): string {
		// Remove query parameters if present (e.g., "schema?key=value" -> "schema").
		if (str_contains($reference, '?') === true) {
			return substr($reference, 0, strpos($reference, '?'));
		}

		return $reference;
	}//end removeQueryParameters()

	/**
	 * Render a page of entities with one selection: extensions, filters and field selections.
	 *
	 * @param array           $entities      Array of ObjectEntity instances to render.
	 * @param RenderSelection $selection     What every row shows: extend, filter, fields and unset.
	 * @param bool            $_rbac         Whether to apply RBAC checks (default: true).
	 * @param bool            $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity[]
	 *
	 * @psalm-return list<ObjectEntity>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) RBAC and multitenancy flags control security behavior
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	#[\Override]
	public function renderRows(array $entities, RenderSelection $selection, bool $_rbac = true, bool $_multitenancy = true): array {
		$page = new PageRender();
		$page->extend = self::extendList(extend: $selection->extend);
		$page->fields = $selection->fields;
		$page->filter = $selection->filter;
		$page->unset = $selection->unset;
		$page->rbac = $_rbac;
		$page->multitenancy = $_multitenancy;

		$this->applyReadRule(rbac: $page->rbac, multitenancy: $page->multitenancy);
		$this->preloadPage(extend: $page->extend, entities: $entities);
		$this->memo()->watchCountUuids = self::pageUuids(entities: $entities);

		return $this->renderPage(page: $page, entities: $entities);
	}//end renderRows()

	/**
	 * Load what every row of a page needs before the first row renders, to prevent N+1 queries.
	 *
	 * @param array $extend   The page's extend list
	 * @param array $entities The page of entities
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function preloadPage(array $extend, array $entities): void {
		$this->logBatchPreloadStart(extend: $extend, entities: $entities);

		// Batch preload ALL related objects BEFORE rendering, to prevent N+1 queries.
		if (empty($extend) === false && empty($entities) === false) {
			$this->preloadExtendedRelations(entities: $entities, extend: $extend);
		}

		$this->prefetchPageFileIds(entities: $entities, extend: $extend);

		// PERF-1: batch-prefetch full file objects + tags for every file-typed property
		// value across the whole page, so renderFileProperties()/getFileObject() do not
		// issue 1+ queries per file per row. Caches are request-scoped and cleared in
		// the finally of renderPage().
		$this->batchPreloadFileObjects(entities: $entities);

		$this->prefetchPageStates(entities: $entities);
	}//end preloadPage()

	/**
	 * Log, at debug level, the start of a page's batch preload.
	 *
	 * @param array $extend The extend parameter of the page.
	 * @param array $entities The entities of the page.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function logBatchPreloadStart(array $extend, array $entities): void {
		// Debug level: this fires on EVERY extended list render (hot path).
		$this->runtime->logger->debug(
			message: '[RenderObject] [BATCH_PRELOAD] Starting batch preload check',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'extendParam' => $extend,
				'entityCount' => count($entities),
			]
		);
	}//end logBatchPreloadStart()

	/**
	 * Prefetch the translation completeness, registry states and sidecar statuses of a page.
	 *
	 * @param array $entities The entities of the page.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function prefetchPageStates(array $entities): void {
		$this->prefetchPageTranslationCompleteness(entities: $entities);
		$this->prefetchPageRegistryStates(entities: $entities);
		$this->prefetchPageSidecarStatuses(entities: $entities);
	}//end prefetchPageStates()

	/**
	 * Ask the registry subscription state of a page's rows in one query, for the schemas that declare a registry.
	 *
	 * One query for the page instead of one per row (a 20-row list of a
	 * registry schema: 20 queries -> 1). A page without a registry schema asks
	 * nothing. A failure leaves the rows to ask per row.
	 *
	 * @param array $entities The page of entities.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	private function prefetchPageRegistryStates(array $entities): void {
		if ($this->runtime->container === null) {
			return;
		}

		try {
			$this->primeRegistryStates(registrySubscriptions: $this->runtime->container->get(RegistrySubscriptionService::class), entities: $entities);
		} catch (\Throwable $e) {
			$this->logRenderFailure(failure: 'page registry subscription state lookup failed; rows ask one by one', error: $e);
		}
	}//end prefetchPageRegistryStates()

	/**
	 * Ask the state of the page's registry rows in one query and keep it in the page memo.
	 *
	 * @param RegistrySubscriptionService $registrySubscriptions The registry subscription service.
	 * @param array                       $entities              The page of entities.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	private function primeRegistryStates(RegistrySubscriptionService $registrySubscriptions, array $entities): void {
		$uuids = $this->registryRowUuids(registrySubscriptions: $registrySubscriptions, entities: $entities);
		if ($uuids === []) {
			return;
		}

		$states = $registrySubscriptions->statesFor($uuids);
		$primed = [];
		foreach ($uuids as $uuid) {
			$primed[$uuid] = ($states[$uuid] ?? null);
		}

		$this->memo()->registryStates = $primed;
	}//end primeRegistryStates()

	/**
	 * The uuids of a page's rows whose schema declares a registry.
	 *
	 * @param RegistrySubscriptionService $registrySubscriptions The registry subscription service.
	 * @param array                       $entities              The page of entities.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	private function registryRowUuids(RegistrySubscriptionService $registrySubscriptions, array $entities): array {
		$declares = [];
		$uuids    = [];
		foreach ($entities as $entity) {
			$schemaId = self::rowSchemaId(entity: $entity);
			if ($schemaId === null) {
				continue;
			}

			$declares[$schemaId] ??= $this->declaresRegistry(registrySubscriptions: $registrySubscriptions, schemaId: $schemaId);
			if ($declares[$schemaId] === true) {
				$uuids[] = (string) $entity->getUuid();
			}
		}

		return array_values(array_unique($uuids));
	}//end registryRowUuids()

	/**
	 * The schema id of a page row that is an object with a uuid and a schema.
	 *
	 * @param mixed $entity The page row.
	 *
	 * @return string|null The schema id, or null when the row has no uuid or no schema.
	 */
	private static function rowSchemaId(mixed $entity): ?string {
		if ($entity instanceof ObjectEntity === false || $entity->getUuid() === null || $entity->getSchema() === null) {
			return null;
		}

		return (string) $entity->getSchema();
	}//end rowSchemaId()

	/**
	 * Whether a schema declares a registry.
	 *
	 * @param RegistrySubscriptionService $registrySubscriptions The registry subscription service.
	 * @param string                      $schemaId              The schema id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	private function declaresRegistry(RegistrySubscriptionService $registrySubscriptions, string $schemaId): bool {
		$schema = $this->getSchema(id: $schemaId);
		return ($schema !== null && $registrySubscriptions->annotationFor(schema: $schema) !== null);
	}//end declaresRegistry()

	/**
	 * Ask the translation sidecar statuses of a page's rows in one query, when the caller asked for the language meta.
	 *
	 * One query for the page instead of one per row and translatable property
	 * served outside its source language. A failure, or a status reader without
	 * the batch contract, leaves the rows to ask per property.
	 *
	 * @param array $entities The page of entities.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private function prefetchPageSidecarStatuses(array $entities): void {
		$statusReader = $this->enrichers->translations->translationMapper;
		$uuids        = self::pageUuids(entities: $entities);
		if ($statusReader instanceof TranslationRowStatusBatchInterface === false || $uuids === [] || $this->shouldAttachLanguageMeta() === false) {
			return;
		}

		try {
			$language = $this->enrichers->translations->languageService->getPreferredLanguage();
			$statuses = $statusReader->rowStatusesFor($uuids, $language);
		} catch (\Throwable $e) {
			$this->logRenderFailure(failure: 'page translation status lookup failed; rows ask one by one', error: $e);
			return;
		}

		$this->memo()->sidecarStatuses = ['language' => $language, 'rows' => self::statusesPerRow(uuids: $uuids, statuses: $statuses)];
	}//end prefetchPageSidecarStatuses()

	/**
	 * Every page row's sidecar statuses, empty for a row without stored translations.
	 *
	 * @param list<string>                         $uuids    The page's object uuids.
	 * @param array<string, array<string, string>> $statuses The statuses found, by uuid and property.
	 *
	 * @return array<string, array<string, string>>
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	private static function statusesPerRow(array $uuids, array $statuses): array {
		$rows = [];
		foreach ($uuids as $uuid) {
			$rows[$uuid] = ($statuses[$uuid] ?? []);
		}

		return $rows;
	}//end statusesPerRow()

	/**
	 * Ask the translation completeness of a page's rows once per schema, when the completeness service can.
	 *
	 * One grouped query per schema on the page instead of one per row (a 100-row
	 * list of a schema with translatable properties: 100 queries -> 1). A schema
	 * without translatable properties asks nothing, as per row. A failure leaves the
	 * rows to ask per row.
	 *
	 * @param array $entities The page of entities.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function prefetchPageTranslationCompleteness(array $entities): void {
		$service = $this->enrichers->translations->translationStatus;
		if ($service instanceof TranslationCompletenessBatchInterface === false) {
			return;
		}

		try {
			$primed = $this->completenessBySchema(service: $service, bySchema: self::pageUuidsBySchema(entities: $entities));
		} catch (\Throwable $e) {
			$this->logRenderFailure(failure: 'page translation completeness lookup failed; rows ask one by one', error: $e);
			return;
		}

		$this->memo()->completeness = $primed;
	}//end prefetchPageTranslationCompleteness()

	/**
	 * The uuids of a page's rows, grouped by schema id; rows without a uuid or schema are left out.
	 *
	 * @param array $entities The page of entities.
	 *
	 * @return array<string, list<string>>
	 */
	private static function pageUuidsBySchema(array $entities): array {
		$bySchema = [];
		foreach ($entities as $entity) {
			if ($entity instanceof ObjectEntity === true && $entity->getUuid() !== null && $entity->getSchema() !== null) {
				$bySchema[(string) $entity->getSchema()][] = (string) $entity->getUuid();
			}
		}

		return $bySchema;
	}//end pageUuidsBySchema()

	/**
	 * The translation completeness of every grouped uuid, one grouped query per known schema.
	 *
	 * @param TranslationCompletenessBatchInterface $service  The completeness service.
	 * @param array<string, list<string>>           $bySchema The uuids by schema id.
	 *
	 * @return array<string, array{schema: int|null, completeness: mixed}> The completeness by uuid.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function completenessBySchema(TranslationCompletenessBatchInterface $service, array $bySchema): array {
		$primed = [];
		foreach ($bySchema as $schemaId => $uuids) {
			$schema = $this->getSchema(id: $schemaId);
			if ($schema === null) {
				continue;
			}

			foreach ($service->completenessForObjects($uuids, $schema) as $uuid => $completeness) {
				$primed[$uuid] = ['schema' => $schema->getId(), 'completeness' => $completeness];
			}
		}

		return $primed;
	}//end completenessBySchema()

	/**
	 * Load the own-folder file ids of every page object that has a file property value, in one query.
	 *
	 * @param array $entities The page of entities.
	 *
	 * @return void
	 */
	private function prefetchPageOwnFileIds(array $entities): void {
		$uuids = [];
		foreach ($entities as $entity) {
			if ($this->hasFilePropertyValue(entity: $entity) === true) {
				$uuids[] = $entity->getUuid();
			}
		}

		if ($uuids !== []) {
			$this->memo()->ownFileIds = $this->stores->files->fileMapper->getFileIdsForObjects($uuids);
		}
	}//end prefetchPageOwnFileIds()

	/**
	 * Whether a page row is a saved object with a file property value.
	 *
	 * @param mixed $entity The page row.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true ObjectEntity $entity
	 */
	private function hasFilePropertyValue(mixed $entity): bool {
		return $entity instanceof ObjectEntity === true && $entity->getUuid() !== null
			&& $this->referencedFileIds(entity: $entity) !== [];
	}//end hasFilePropertyValue()

	/**
	 * An extend option as a list: a comma-separated string split, null as no extends.
	 *
	 * @param array|string|null $extend The extend option
	 *
	 * @return array
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function extendList(array|string|null $extend): array {
		if (is_string($extend) === true) {
			return explode(',', $extend);
		}

		return ($extend ?? []);
	}//end extendList()

	/**
	 * A comma-separated option as a list of trimmed, non-empty names; any other value as it is.
	 *
	 * @param array|string|null $value The option.
	 *
	 * @return array|null The list.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function trimmedList(array|string|null $value): ?array {
		if (is_string($value) === true) {
			return array_filter(array_map('trim', explode(',', $value)));
		}

		return $value;
	}//end trimmedList()

	/**
	 * Preload, in one query, every object the page's rows reference through an extended property, and the inverse relations.
	 *
	 * @param array $entities The page of entities.
	 * @param array $extend   The relations to extend.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function preloadExtendedRelations(array $entities, array $extend): void {
		$this->cachePreloadedObjects(entities: $entities, extend: $extend);

		// Batch preload objects that REFERENCE our entities, so extending inverse
		// properties like 'contactpersonen' does not query per row.
		$this->inversePreload()->preloadInverseRelationships(entities: $entities, extend: $extend);
	}//end preloadExtendedRelations()

	/**
	 * Log, at debug level, how many UUIDs a page preload collected and a sample of them.
	 *
	 * @param array $uuids The collected UUIDs.
	 *
	 * @return void
	 */
	private function logCollectedUuids(array $uuids): void {
		$this->runtime->logger->debug(
			message: '[RenderObject] [BATCH_PRELOAD] UUIDs collected',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuidCount' => count($uuids),
				'sampleUuids' => array_slice($uuids, 0, 3),
			]
		);
	}//end logCollectedUuids()

	/**
	 * The distinct UUIDs the extended properties of a page of entities point at.
	 *
	 * @param array $entities The page of entities; anything not an ObjectEntity is skipped.
	 * @param array $extend   The relations to extend.
	 *
	 * @return array
	 */
	private function extendUuidsOfPage(array $entities, array $extend): array {
		$uuids = [];
		foreach ($entities as $entity) {
			if ($entity instanceof ObjectEntity === true) {
				$uuids = array_merge(
					$uuids,
					$this->collectUuidsForExtend(objectData: $entity->getObject(), extend: $extend)
				);
			}
		}

		return array_unique($uuids);
	}//end extendUuidsOfPage()

	/**
	 * Load the objects a page's extend list names in one query and keep them in the local cache by UUID and id.
	 *
	 * @param array $entities The page of entities: the objects they name, and the register they share.
	 * @param array $extend   The extend list; the schemas its properties reference scope the load first.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cachePreloadedObjects(array $entities, array $extend): void {
		$uuids = $this->extendUuidsOfPage(entities: $entities, extend: $extend);
		$this->logCollectedUuids(uuids: $uuids);
		if (empty($uuids) === true) {
			return;
		}

		$preloadedObjects = $this->stores->mappers->objectCacheService->preloadObjects(
			identifiers: $uuids,
			registerId: $this->sharedRegisterIdOf(entities: $entities),
			schemaIds: $this->extendTargetSchemaIds(entities: $entities, extend: $extend)
		);
		$this->cacheExtendTargets(objects: $preloadedObjects);

		$this->logPreloaded(
			purpose: 'renderRows',
			counts: ['entityCount' => count($entities), 'requestedUuids' => count($uuids), 'loadedObjects' => count($preloadedObjects)]
		);
	}//end cachePreloadedObjects()

	/**
	 * Log a batch preload at debug level with its counts.
	 *
	 * @param string             $purpose What the preload was for (`renderRows`, `extend`).
	 * @param array<string, int> $counts  The counts to log, by name.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function logPreloaded(string $purpose, array $counts): void {
		$this->runtime->logger->debug(
			message: '[RenderObject] Batch preloaded objects for '.$purpose,
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $counts)
		);
	}//end logPreloaded()

	/**
	 * The schemas the extended properties of these entities reference through `$ref`.
	 *
	 * Lets a preload read one table per target schema instead of every table in
	 * the register. Null when any extended property has no resolvable `$ref`
	 * (or the extend is `all`), because its values could then live anywhere.
	 *
	 * @param array $entities The entities being extended.
	 * @param array $extend   The extend list.
	 *
	 * @return list<int>|null The target schema ids, or null when they are not all known.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function extendTargetSchemaIds(array $entities, array $extend): ?array {
		$properties = self::extendedPropertyNames(extend: $extend);
		if ($properties === null) {
			return null;
		}

		$targets = [];
		foreach ($entities as $entity) {
			$ids = $this->entityTargetSchemaIds(entity: $entity, properties: $properties);
			if ($ids === null) {
				return null;
			}

			$targets += array_fill_keys($ids, true);
		}

		return array_keys($targets);
	}//end extendTargetSchemaIds()

	/**
	 * The top-level property names an extend list reaches, or null when it extends everything.
	 *
	 * `@self` style metadata extends reach no property and are left out.
	 *
	 * @param array $extend The extend list.
	 *
	 * @return array<int, string>|null The names, or null for none or `all`.
	 */
	private static function extendedPropertyNames(array $extend): ?array {
		$properties = array_filter(
			array_unique(array_map(fn ($key) => explode('.', (string)$key)[0], $extend)),
			fn ($name) => str_starts_with($name, '@') === false
		);
		if ($properties === [] || in_array('all', $properties, true) === true) {
			return null;
		}

		return $properties;
	}//end extendedPropertyNames()

	/**
	 * The schemas one entity's extended properties reference, or null when any is unknown.
	 *
	 * @param mixed              $entity     The entity being extended.
	 * @param array<int, string> $properties The extended property names.
	 *
	 * @return list<int|null>|null The target schema ids, or null when one cannot be resolved.
	 */
	private function entityTargetSchemaIds(mixed $entity, array $properties): ?array {
		$schema = $this->entitySchemaOf(entity: $entity);
		if ($schema === null) {
			return null;
		}

		$ids = [];
		foreach ($properties as $name) {
			$target = $this->refTargetSchema(schema: $schema, name: $name);
			if ($target === null) {
				return null;
			}

			$ids[] = $target->getId();
		}

		return $ids;
	}//end entityTargetSchemaIds()

	/**
	 * The schema of a page entity, or null when it is no object or has no known schema.
	 *
	 * @param mixed $entity The entity.
	 *
	 * @return Schema|null
	 */
	private function entitySchemaOf(mixed $entity): ?Schema {
		if ($entity instanceof ObjectEntity === false || $entity->getSchema() === null) {
			return null;
		}

		return $this->getSchema(id: $entity->getSchema());
	}//end entitySchemaOf()

	/**
	 * The schema a property references through its own or its items' `$ref`, or null.
	 *
	 * @param Schema $schema The schema declaring the property.
	 * @param string $name   The property name.
	 *
	 * @return Schema|null
	 */
	private function refTargetSchema(Schema $schema, string $name): ?Schema {
		$definition = ($schema->getProperties()[$name] ?? null);
		if (is_array($definition) === false) {
			return null;
		}

		$ref = ($definition['$ref'] ?? ($definition['items']['$ref'] ?? null));
		if (self::isSchemaRef(ref: $ref) === false) {
			return null;
		}

		return $this->getSchema(id: $ref);
	}//end refTargetSchema()

	/**
	 * Batch-prefetch the lightweight @self.files ids of the whole page.
	 *
	 * Without it renderEntity issues one FileMapper query per row when extend
	 * does NOT cover @self.files. When extend opts in to full file metadata,
	 * the per-entity renderFiles() runs instead and this cache is unused.
	 *
	 * @param array $entities The page of entities.
	 * @param array $extend   The relations to extend.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function prefetchPageFileIds(array $entities, array $extend): void {
		if (self::shouldExtendFiles(extend: $extend) === true || empty($entities) === true) {
			return;
		}

		$uuids = self::pageUuids(entities: $entities);
		if (empty($uuids) === false) {
			$this->memo()->batchFileIds = $this->readableFileIds(idsByUuid: $this->stores->files->fileMapper->getFileIdsForObjects($uuids));
		}
	}//end prefetchPageFileIds()

	/**
	 * The UUIDs of the object entities of a page.
	 *
	 * @param array<int|string, mixed> $entities The page.
	 *
	 * @return list<string>
	 */
	private static function pageUuids(array $entities): array {
		$uuids = [];
		foreach ($entities as $entity) {
			if ($entity instanceof ObjectEntity === true && $entity->getUuid() !== null) {
				$uuids[] = $entity->getUuid();
			}
		}

		return $uuids;
	}//end pageUuids()

	/**
	 * Render every row of a page with warm caches, then drop the page's request-scoped caches.
	 *
	 * The source is removed from `@self` in list responses; only a single
	 * object response carries it.
	 *
	 * @param PageRender $page     The page's render options.
	 * @param array      $entities The page of entities.
	 *
	 * @return ObjectEntity[] The rendered rows.
	 *
	 * @psalm-return list<ObjectEntity>
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RenderRequest is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function renderPage(PageRender $page, array $entities): array {
		// PERF-8: mark a page render so extendObject() skips per-row re-preloading.
		$this->memo()->extendedRenders = [];

		$this->memo()->unreadUuids = self::pageUuids(entities: $entities);

		try {
			return $this->renderPageEntities(page: $page, entities: $entities);
		} finally {
			// PERF-1/PERF-8: drop the page's memos (file caches, the page-render flag and its
			// extended renderings) after the page render.
			$this->pageMemo = null;
		}//end try
	}//end renderPage()

	/**
	 * The selection a page render applies to every row: its extend list and trimmed filter, fields and unset lists.
	 *
	 * @param PageRender $page The page render options
	 *
	 * @return RenderSelection
	 */
	private static function pageSelection(PageRender $page): RenderSelection {
		return new RenderSelection(
			extend: $page->extend,
			filter: self::trimmedList(value: $page->filter),
			fields: self::trimmedList(value: $page->fields),
			unset: self::trimmedList(value: $page->unset)
		);
	}//end pageSelection()

	/**
	 * Render each entity of a page with the page's request, dropping each row's source.
	 *
	 * @param PageRender $page     The page render options: its selection and its RBAC and multitenancy flags
	 * @param array      $entities The page of entities
	 *
	 * @return ObjectEntity[]
	 *
	 * @psalm-return list<ObjectEntity>
	 */
	private function renderPageEntities(PageRender $page, array $entities): array {
		$request          = RenderRequest::page(selection: self::pageSelection(page: $page));
		$renderedEntities = [];
		foreach ($entities as $entity) {
			$renderedEntity = $this->render(
				entity: $entity,
				request: $request,
				_rbac: $page->rbac,
				_multitenancy: $page->multitenancy
			);
			$renderedEntity->setSource(null);
			$renderedEntities[] = $renderedEntity;
		}

		return $renderedEntities;
	}//end renderPageEntities()

	/**
	 * Batch-preload formatted file objects + tags for an entire page of entities (PERF-1).
	 *
	 * Collects every file id referenced by a file-typed property across all entities,
	 * loads them in a single FileMapper::getFilesByIds() call and resolves their tags in
	 * one batched ISystemTagManager call, then populates the request-scoped
	 * $fileObjectCache / $fileTagsCache so per-row getFileObject()/getFileTags() are
	 * cache hits.
	 *
	 * @param array $entities The page of ObjectEntity instances about to be rendered
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function batchPreloadFileObjects(array $entities): void {
		$fileIds = $this->pageFileIds(entities: $entities);
		if (empty($fileIds) === true) {
			return;
		}

		try {
			$this->preloadFiles(fileIds: $fileIds);
			$this->prefetchPageOwnFileIds(entities: $entities);
		} catch (Exception $e) {
			// A prefetch failure must never break rendering: per-row paths will simply
			// fall back to individual lookups (the pre-PERF-1 behaviour).
			$this->runtime->logger->warning(
				message: '[RenderObject] Batch file prefetch failed; falling back to per-row lookups',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}//end try
	}//end batchPreloadFileObjects()

	/**
	 * The file IDs referenced by file properties across a page.
	 *
	 * @param array<int|string, mixed> $entities The page.
	 *
	 * @return list<int>
	 */
	private function pageFileIds(array $entities): array {
		$fileIds = [];
		foreach ($entities as $entity) {
			if ($entity instanceof ObjectEntity === true) {
				$fileIds += $this->referencedFileIds(entity: $entity);
			}
		}

		return array_values($fileIds);
	}//end pageFileIds()

	/**
	 * Load files and their tags in one query each, into the request-scoped caches.
	 *
	 * @param array<int, int> $fileIds The file IDs.
	 *
	 * @return void
	 */
	private function preloadFiles(array $fileIds): void {
		$filesById = $this->stores->files->fileMapper->getFilesByIds(fileIds: $fileIds);
		$this->cacheFileTags(fileIds: $fileIds);

		// Null for a missing file.
		foreach ($fileIds as $fileId) {
			$this->cacheFileObject(fileIdStr: (string)$fileId, record: ($filesById[(string)$fileId] ?? null));
		}
	}//end preloadFiles()

	/**
	 * The file ids an entity references through its file-typed properties, keyed by id.
	 *
	 * @param ObjectEntity $entity The entity about to be rendered.
	 *
	 * @return array<int, int> The file ids, keyed by themselves.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function referencedFileIds(ObjectEntity $entity): array {
		$schema = $this->getSchema(id: $entity->getSchema());
		$objectData = $entity->getObject();
		if ($schema === null) {
			return [];
		}

		$fileIds = [];
		foreach ($schema->getProperties() as $propertyName => $propertyConfig) {
			if ($this->isFileConfigValue(config: $propertyConfig) === true) {
				$fileIds += self::fileIdsOfValue(propertyConfig: $propertyConfig, value: ($objectData[$propertyName] ?? null));
			}
		}

		return $fileIds;
	}//end referencedFileIds()

	/**
	 * Whether a schema property value is the configuration of a file property.
	 *
	 * @param mixed $config The value.
	 *
	 * @return bool
	 */
	private function isFileConfigValue(mixed $config): bool {
		return is_array($config) === true && $this->isFilePropertyConfig(propertyConfig: $config) === true;
	}//end isFileConfigValue()

	/**
	 * The numeric file ids in one file property's value, keyed by id.
	 *
	 * Base64-format properties read content, not the formatted file
	 * object/tags, so they are not part of the prefetch.
	 *
	 * @param array $propertyConfig The file property's configuration.
	 * @param mixed $value          The property's value.
	 *
	 * @return array<int, int> The file ids, keyed by themselves.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function fileIdsOfValue(array $propertyConfig, mixed $value): array {
		$fileConfig = $propertyConfig;
		if (($propertyConfig['type'] ?? '') === 'array') {
			$fileConfig = ($propertyConfig['items'] ?? []);
		}

		if ($value === null || ($fileConfig['format'] ?? '') === 'base64') {
			return [];
		}

		if (is_array($value) === false) {
			$value = [$value];
		}

		$numeric = array_filter($value, static fn ($candidate): bool => is_numeric($candidate) === true);
		$fileIds = array_map('intval', $numeric);
		return array_combine($fileIds, $fileIds);
	}//end fileIdsOfValue()

	/**
	 * Load the tags of the given files in one batch and put their visible names in the request-scoped tag cache.
	 *
	 * @param int[] $fileIds The requested file ids.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cacheFileTags(array $fileIds): void {
		foreach ($this->tagLabels(fileIds: array_map(static fn ($id) => (string)$id, $fileIds)) as $fileId => $labels) {
			$this->memo()->fileTags[$fileId] = $labels;
		}
	}//end cacheFileTags()

	/**
	 * The names of the tags used by the given files, by tag id, without the internal `object:` tags.
	 *
	 * All unique tag ids are resolved to names in one call.
	 *
	 * @param array $tagIdsPerFile The tag ids per file id.
	 *
	 * @return array<string, string> The tag names, by tag id.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function visibleTagNames(array $tagIdsPerFile): array {
		$uniqueTagIds = array_keys(array_flip(array_merge(...array_values($tagIdsPerFile))));
		if (empty($uniqueTagIds) === true) {
			return [];
		}

		$tagNameMap = [];
		foreach ($this->stores->files->systemTagManager->getTagsByIds(tagIds: $uniqueTagIds) as $tag) {
			$name = $tag->getName();
			if (str_starts_with($name, 'object:') === false) {
				$tagNameMap[$tag->getId()] = $name;
			}
		}

		return $tagNameMap;
	}//end visibleTagNames()

	/**
	 * Put one file's formatted object in the request-scoped file-object cache, or null for a missing file.
	 *
	 * @param string     $fileIdStr The file id.
	 * @param array|null $record    The file record, or null when the file is missing.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private function cacheFileObject(string $fileIdStr, ?array $record): void {
		if ($record === null) {
			$this->memo()->fileObjects[$fileIdStr] = null;
			return;
		}

		$this->memo()->fileObjects[$fileIdStr] = $this->formatFileRecord(fileRecord: $record);
	}//end cacheFileObject()
}//end class
