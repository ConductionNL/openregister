<?php

/**
 * SchemaMapperInterface: the public surface of SchemaMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Exception\ValidationException;
use OCP\AppFramework\Db\Entity;

/**
 * Every public method of SchemaMapper. Callers depend on this interface, not on the class.
 */
interface SchemaMapperInterface extends
	SchemaListAnswerCacheInterface, SchemaIdSetsInterface, SchemaRelationsInterface,
	SchemaSlugMapsInterface, SchemaAnnotationGuardInterface, SchemaPreloadInterface
{

	/**
	 * Finds a schema by id, with optional extension for statistics
	 *
	 * This method automatically resolves schema extensions. If the schema has
	 * an 'extend' property set, it will load the parent schema and merge its
	 * properties with the current schema, providing the complete resolved schema.
	 *
	 * @param int|string $id The id of the schema
	 * @param array $_extend Optional array of extensions (e.g., ['@self.stats'])
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *                            Set to false to bypass organization filter
	 *                            (e.g., when expanding schemas for registers)
	 *
	 * @return Schema The schema, possibly with stats and resolved extensions
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 * @SuppressWarnings(PHPMD.StaticAccess)          Schema::fromRow is a standard entity factory pattern
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function find(string|int $id, ?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true): Schema;

	/**
	 * Resolve a schema by slug, scoped to a single owning application.
	 *
	 * The plain {@see find()} matches a schema by `LOWER(slug)` GLOBALLY across
	 * every application on the instance and returns the FIRST row it fetches.
	 * On a shared instance where ~20 apps live in one OpenRegister, that lets a
	 * generic slug (e.g. `conversation`, `order`, `task`) from app B silently
	 * bind to — or, on import, OVERWRITE — app A's schema that happens to share
	 * the lower(slug). This scoped lookup is the import-side fix: an app only
	 * ever matches (and therefore updates) a schema IT owns, so importing a
	 * colliding slug creates the app's OWN schema instead of clobbering a
	 * foreign one.
	 *
	 * @param string $slug The schema slug (matched case-insensitively).
	 * @param string $application The owning application id (exact match).
	 *
	 * @return Schema|null The application-owned schema, or null when the app
	 *                     does not (yet) own a schema with this slug.
	 */
	public function findByApplicationAndSlug(string $slug, string $application): ?Schema;

	/**
	 * EVERY schema an application owns under a slug, not just the first.
	 *
	 * `findByApplicationAndSlug()` caps at one row, which is correct where the
	 * pair is treated as unique. It is not unique in practice: the import unions
	 * schema ids and never removes one, so a descriptor edit that renames or
	 * retires a schema leaves the old row behind and a later import can add a
	 * second under the same pair.
	 *
	 * That is exactly the situation `openregister:schemas:prune-retired` exists
	 * to clean up, and reading one row per run meant it removed one of two and
	 * reported success. Measured on a live instance: opencatalogi owned two
	 * `document` rows (ids 39 and 40), the command pruned 40, said
	 * `Pruned=1, skipped=0`, and left 39 answering every lookup.
	 *
	 * @param string $slug        The schema slug, matched case-insensitively.
	 * @param string $application The owning application id.
	 *
	 * @return array<int, Schema> Every matching schema, oldest id first.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	public function findAllByApplicationAndSlug(string $slug, string $application): array;

	/**
	 * Resolve a schema by slug, scoped to a set of schema ids.
	 *
	 * This is the runtime-resolution half of the cross-app slug-collision fix.
	 * When an object operation carries a register context, a schema slug must
	 * resolve to the schema THAT REGISTER references — not to whichever
	 * same-slug row {@see find()} happens to fetch first. Callers pass the
	 * register's own `schemas` id list; the slug is matched only among those.
	 *
	 * @param string $slug The schema slug (matched case-insensitively).
	 * @param int[] $schemaIds The candidate schema ids (a register's schemas list).
	 *
	 * @return Schema|null The matching schema within the id set, or null when
	 *                     none of the register's schemas carry this slug.
	 */
	public function findBySlugInIds(string $slug, array $schemaIds): ?Schema;

	/**
	 * Resolve a schema by a slug it answered to before a rename, scoped to a set of schema ids.
	 *
	 * Asked only after no schema in the set carries the slug now, so a current
	 * slug always wins over a former one.
	 *
	 * @param string $slug      The slug the schema used to have.
	 * @param int[]  $schemaIds The candidate schema ids (a register's schemas list).
	 *
	 * @return Schema|null The renamed schema within the id set, or null.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-former-slug-keeps-answering-and-says-where-to-go
	 */
	public function findByFormerSlugInIds(string $slug, array $schemaIds): ?Schema;

	/**
	 * Resolve a schema identifier (numeric id, uuid, or slug) within a set of schema ids.
	 *
	 * The register-scoped counterpart of {@see find()}: it matches the SAME
	 * identifier forms with the SAME case-insensitive slug semantics and the SAME
	 * tie-break ordering, but only among the given ids — a register's `schemas`
	 * list. {@see findBySlugInIds()} scopes slugs only; this method exists so the
	 * boundary a caller names holds for EVERY identifier form: a numeric id or a
	 * uuid the register does not carry must not resolve merely because a schema
	 * with that id exists elsewhere on the instance.
	 *
	 * @param string|int $id        The identifier — numeric id, uuid, or slug (slug matched case-insensitively).
	 * @param array      $schemaIds The candidate schema ids (a register's schemas list).
	 *
	 * @return Schema|null The matching schema within the id set, or null when none matches.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function findInIds(string|int $id, array $schemaIds): ?Schema;

	/**
	 * Count how many schemas on the instance carry a slug.
	 *
	 * Used only to build the message of {@see SchemaNotInRegisterException}. A
	 * register-scoped miss reads as "your slug is wrong" unless the caller is told
	 * how many same-slug schemas exist — and when that number is nine, as measured
	 * for `anonymizationLink` on 2026-08-16, "your slug is wrong" is the one
	 * conclusion that is certainly false.
	 *
	 * Deliberately unscoped by organisation and application: the point is to report
	 * the size of the ambiguity the caller just escaped, not to resolve anything.
	 *
	 * @param string $slug The schema slug (matched case-insensitively).
	 *
	 * @return int The number of schemas carrying this slug.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function countBySlug(string $slug): int;

	/**
	 * Every schema an identifier could resolve to (uuid, slug or former slug in any case, numeric id), across all organisations.
	 *
	 * @param string $identifier A uuid, slug (any case), former slug or numeric id.
	 * @param int    $limit      Maximum number of rows per arm.
	 *
	 * @return list<Schema> The matching schemas.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function findAllByIdentifier(string $identifier, int $limit = 100): array;

	/**
	 * Finds multiple schemas by id
	 *
	 * @param array $ids The ids of the schemas
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If a schema does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple schemas are found
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @todo: refactor this into find all
	 *
	 * @return Schema[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Schema>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 */
	public function findMultiple(array $ids, bool $_rbac = true, bool $_multitenancy = true): array;

	/**
	 * Find multiple schemas by IDs using a single optimized query
	 *
	 * This method performs a single database query to fetch multiple schemas,
	 * register: * significantly improving performance compared to individual queries.
	 *
	 * @param array $ids Array of schema IDs to find
	 *
	 * @return Schema&Schema[]
	 *
	 * @psalm-return array<Entity&Schema>
	 */
	public function findMultipleOptimized(array $ids): array;

	/**
	 * Finds schemas by slug
	 *
	 * Searches for schemas matching the given slug with optional
	 * multi-tenancy and RBAC filtering.
	 *
	 * Takes the page as main's ListQuery, or as the limit and offset of the published contract, by
	 * name or by position (an int in the second slot).
	 *
	 * @param string             $slug              The slug to search for
	 * @param ListQuery|int|null $query             The page: its limit and offset; an int here is the release's positional `$limit`.
	 * @param bool|int           $_rbac             Whether to apply RBAC permission checks (default: true); an int here is the
	 *                                              release's positional `$offset`.
	 * @param bool               $_multitenancy     Whether to apply multi-tenancy filtering (default: true); the release's
	 *                                              positional `$_rbac` when the call is positional.
	 * @param bool               $positionalTenancy The release's positional `$_multitenancy`.
	 * @param int                $limit             The page size.
	 * @param int                $offset            The offset.
	 *
	 * @return Schema[] Array of matching schemas
	 *
	 * @psalm-return list<Schema>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 */
	public function findBySlug(
		string $slug,
		ListQuery|int|null $query = null,
		bool|int $_rbac = true,
		bool $_multitenancy = true,
		bool $positionalTenancy = true,
		int $limit = 10,
		int $offset = 0,
	): array;

	/**
	 * Finds all schemas, files: with optional extension for statistics
	 *
	 * @param int|null $limit The limit of the results
	 * @param int|null $offset The offset of the results
	 * @param array|null $filters The filters to apply
	 * @param array|null $searchConditions The search conditions to apply
	 * @param array|null $searchParams The search parameters to apply
	 * @param array $_extend Optional array of extensions (e.g., ['@self.stats'])
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *
	 * @return Schema[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return                                  list<\OCA\OpenRegister\Db\Schema>
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 */
	public function findAll(
		?int $limit = null, ?int $offset = null, ?array $filters = [], ?array $searchConditions = [], ?array $searchParams = [],
		?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true
	): array;

	/**
	 * Every schema whose configuration carries a top-level key, without hydrating the rest.
	 *
	 * The same rows findAll() returns, kept to those whose decoded configuration
	 * has the key. The database narrows on the key's quoted name first, so a
	 * caller looking for one rare section (the calendar provider asks this on
	 * every calendar read) no longer builds every schema of the instance.
	 *
	 * @param string $key           The configuration key, e.g. 'calendarProvider'.
	 * @param bool   $_multitenancy Whether to apply multi-tenancy filtering (default: true).
	 *
	 * @return list<Schema> The schemas whose configuration has the key, by id.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same tenancy flag as findAll()
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function findAllWithConfigurationKey(string $key, bool $_multitenancy = true): array;

	/**
	 * Every schema whose archive settings carry a top-level key, without hydrating the rest.
	 *
	 * @param string $key           The archive key, e.g. 'sourceRelation'.
	 * @param bool   $_multitenancy Whether to apply multi-tenancy filtering (default: true).
	 *
	 * @return list<Schema> The schemas whose archive settings have the key, by id.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same tenancy flag as findAll()
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function findAllWithArchiveKey(string $key, bool $_multitenancy = true): array;

	/**
	 * Inserts a schema entity into the database
	 *
	 * @param Schema $entity The entity to insert
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \Exception If user doesn't have create permission
	 *
	 * @return Schema The inserted entity
	 *
	 * @psalm-suppress LessSpecificImplementedReturnType - Schema is more specific than Entity
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Creates a schema from an array
	 *
	 * This method handles schema extension by extracting only the delta
	 * (differences from parent schema) before saving when the schema extends another.
	 *
	 * @param array $object The object to create
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \Exception If property validation fails
	 *
	 * @return Schema The created schema
	 */
	public function createFromArray(array $object): Schema;

	/**
	 * Updates a schema entity in the database
	 *
	 * This method handles schema extension by extracting only the delta
	 * (differences from parent schema) before saving when the schema extends another.
	 *
	 * @param Schema $entity The entity to update
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the entity does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple entities are found
	 * @throws \Exception If user doesn't have update permission or access to this organisation
	 *
	 * @return Schema The updated entity
	 *
	 * @psalm-suppress LessSpecificImplementedReturnType - Schema is more specific than Entity
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-schema-save-that-changes-nothing-publishes-nothing
	 */
	public function update(Entity $entity): Entity;

	/**
	 * How many SchemaUpdatedEvents this request dispatched for one schema.
	 *
	 * A caller that saves a schema and needs to know whether the save reached
	 * the listeners (the configuration import, which must otherwise run the
	 * installers itself) reads this before and after its writes.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return int The number of update events dispatched for it so far.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-schema-save-that-changes-nothing-publishes-nothing
	 */
	public function updateEventCount(int $schemaId): int;

	/**
	 * Updates a schema from an array
	 *
	 * @param int $id The id of the schema to update
	 * @param array $object The object to update
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the schema does not exist
	 * @throws \Exception If property validation fails
	 *
	 * @return Schema The updated schema
	 */
	public function updateFromArray(int $id, array $object): Schema;

	/**
	 * Delete a schema
	 *
	 * **DELETE SAFETY (runtime-schema-api)**: refuses to delete a schema that still
	 * holds objects, unless the caller explicitly asks to orphan them ($force).
	 *
	 * This guard is enforced HERE, at the mapper, rather than only in
	 * SchemasController::destroy(), because the mapper is the choke point every
	 * deletion caller shares — including the AI/LLM-invokable SchemasToolProvider
	 * and SchemaTool surfaces, which have no controller in front of them.
	 *
	 * @param Schema $entity The schema entity to delete
	 * @param bool $force Bypass the object-count guard and deliberately orphan the
	 *                    objects. Only the `?force=true` disposition of
	 *                    `DELETE /api/schemas/{id}` may pass true. The cascade
	 *                    disposition needs no bypass: it deletes the rows first, so
	 *                    the guard naturally counts 0.
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 * @throws ValidationException If objects are still attached and $force is false
	 * @throws \Exception If user doesn't have delete permission or access to this organisation
	 *
	 * @return Schema The deleted schema
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The force flag is the API-level disposition, mirrored from the endpoint.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function delete(Entity $entity, bool $force = false): Schema;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param Schema $entity The entity.
	 *
	 * @return Schema The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;

}//end interface
