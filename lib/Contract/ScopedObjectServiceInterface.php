<?php

/**
 * ScopedObjectServiceInterface: the object calls of ObjectServiceInterface, bound to one AccessScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Contract
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

/**
 * The flagged calls of {@see ObjectServiceInterface}, bound to one {@see AccessScope}.
 *
 * Got from {@see ObjectScopingInterface::withScope()}. Each method takes the same
 * arguments as its ObjectServiceInterface namesake without the
 * `bool $_rbac, bool $_multitenancy` pair: the scope decides.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface ScopedObjectServiceInterface {

	/**
	 * Find one object by id or uuid in this scope.
	 *
	 * @param int|string             $id      The id or uuid.
	 * @param ObjectFindOptions|null $options Register, schema, extend, files, render and audit.
	 *
	 * @return ObjectEntityInterface|null The object, or null when it is not found.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function find(int|string $id, ?ObjectFindOptions $options=null): ?ObjectEntityInterface;

	/**
	 * Find all objects matching a config in this scope.
	 *
	 * @param array<string,mixed> $config Limit, offset, filters, sort and search.
	 *
	 * @return array<int,mixed> The objects.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function findAll(array $config=[]): array;

	/**
	 * Search objects in this scope.
	 *
	 * @param array<string,mixed> $query   The search query.
	 * @param SearchOptions        $options Deleted, published and count options.
	 *
	 * @return array<int,mixed>|int The objects, or their count.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function searchObjects(array $query=[], SearchOptions $options=new SearchOptions()): array|int;

	/**
	 * Search objects with pagination in this scope.
	 *
	 * @param array<string,mixed> $query   The search query.
	 * @param SearchOptions        $options Deleted, published and count options.
	 *
	 * @return array<string,mixed> The page: results, total, page and pages.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function searchObjectsPaginated(array $query=[], SearchOptions $options=new SearchOptions()): array;

	/**
	 * Search the objects of a register and schema named by slug, in this scope.
	 *
	 * @param RegisterSchemaSlugs  $target  The register and schema slugs.
	 * @param array<string,mixed> $filters Extra filters.
	 *
	 * @return array<int,mixed>|int The objects, or their count.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function searchObjectsBySlug(RegisterSchemaSlugs $target, array $filters=[]): array|int;

	/**
	 * The audit trail of one object in this scope.
	 *
	 * @param string               $uuid    The object uuid.
	 * @param array<string,mixed> $filters Audit filters.
	 *
	 * @return array<int,mixed> The audit entries.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function getLogs(string $uuid, array $filters=[]): array;

	/**
	 * The objects this object refers to, in this scope.
	 *
	 * @param string               $objectId The object id or uuid.
	 * @param array<string,mixed> $query    The search query for the related objects.
	 *
	 * @return array<string,mixed> The related objects.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function getObjectUses(string $objectId, array $query=[]): array;

	/**
	 * The objects that refer to this object, in this scope.
	 *
	 * @param string               $objectId The object id or uuid.
	 * @param array<string,mixed> $query    The search query for the related objects.
	 *
	 * @return array<string,mixed> The related objects.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function getObjectUsedBy(string $objectId, array $query=[]): array;

	/**
	 * Save one object in this scope.
	 *
	 * @param array<string,mixed> $object  The object data.
	 * @param ObjectSaveOptions    $options Register, schema, uuid and save policy.
	 *
	 * @return ObjectEntityInterface The saved object.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function saveObject(array $object, ObjectSaveOptions $options=new ObjectSaveOptions()): ObjectEntityInterface;

	/**
	 * Save many objects in this scope.
	 *
	 * @param array<int,mixed> $objects The objects.
	 * @param BulkSaveOptions  $options Register, schema and bulk behaviour.
	 *
	 * @return array<string,mixed> The bulk result.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function saveObjects(array $objects, BulkSaveOptions $options=new BulkSaveOptions()): array;

	/**
	 * Update one object in this scope.
	 *
	 * @param string               $objectId The object id or uuid.
	 * @param array<string,mixed> $data     The new data.
	 *
	 * @return ObjectEntityInterface The updated object.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function updateObject(string $objectId, array $data): ObjectEntityInterface;

	/**
	 * Patch one object in this scope.
	 *
	 * @param ObjectPatch $patch The object and the fields to change.
	 *
	 * @return ObjectEntityInterface The patched object.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function patchObject(ObjectPatch $patch): ObjectEntityInterface;

	/**
	 * Delete one object in this scope.
	 *
	 * @param ObjectDeletion $deletion The object to delete.
	 *
	 * @return bool Whether it was deleted.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function deleteObject(ObjectDeletion $deletion): bool;

	/**
	 * Delete many objects in this scope.
	 *
	 * @param array<int,string> $uuids The object uuids.
	 *
	 * @return array<int,string> The uuids that were deleted.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function deleteObjects(array $uuids=[]): array;
	/**
	 * Find one object without read logging, in this scope.
	 *
	 * Only where {@see ObjectServiceInterface::findSilent()} itself is allowed.
	 *
	 * @param string                 $id      Object id, UUID or slug.
	 * @param ObjectFindOptions|null $options Register, schema, extend and files.
	 *
	 * @return ObjectEntityInterface The object.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function findSilent(string $id, ?ObjectFindOptions $options=null): ObjectEntityInterface;

	/**
	 * Count the objects a search matches, in this scope.
	 *
	 * @param array<string,mixed> $query     The search query.
	 * @param ObjectSelection      $selection The id set and used objects the count is restricted to.
	 *
	 * @return int The number of matching objects.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function countSearchObjects(array $query=[], ObjectSelection $selection=new ObjectSelection()): int;
}//end interface
