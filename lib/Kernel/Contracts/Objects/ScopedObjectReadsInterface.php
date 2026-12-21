<?php

/**
 * ScopedObjectReadsInterface: object reads bound to one AccessScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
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

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Object reads bound to one {@see \OCA\OpenRegister\Kernel\Contracts\Value\AccessScope}.
 *
 * Got from {@see ObjectScopingInterface::withScope()}. The same reads as the object
 * contracts, without the `bool $_rbac, bool $_multitenancy` pair: the scope decides.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface ScopedObjectReadsInterface
{

    /**
     * Find one object by id or uuid in this scope.
     *
     * @param int|string         $id      The id or uuid.
     * @param ObjectFindOptions|null $options Register, schema, extend, files, render and audit.
     *
     * @return ObjectEntity|null The object, or null when it is not found.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function find(int|string $id, ?ObjectFindOptions $options=null): ?ObjectEntity;

    /**
     * Find one object without read logging in this scope.
     *
     * @param string             $id      The id or uuid.
     * @param ObjectFindOptions|null $options Register, schema, extend and files.
     *
     * @return ObjectEntity The object.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function findSilent(string $id, ?ObjectFindOptions $options=null): ObjectEntity;

    /**
     * List objects matching a config array in this scope.
     *
     * @param array $config Filters, limit, offset, order, extend and the like.
     *
     * @return array The matching objects.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function findAll(array $config=[]): array;

    /**
     * List objects matching a search query in this scope.
     *
     * @param array $query The search query (direct field filters and _-prefixed options).
     *
     * @return array|int The objects, or a count when the query asks for one.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function listObjects(array $query=[]): array|int;

    /**
     * Read the audit trail of one object in this scope.
     *
     * @param string $uuid    The object uuid.
     * @param array  $filters Audit trail filters.
     *
     * @return array The audit trail entries.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function getLogs(string $uuid, array $filters=[]): array;

    /**
     * Search objects with the search query language in this scope.
     *
     * @param array         $query   The search query.
     * @param SearchOptions $options Id/uses selection and view bounds.
     *
     * @return array|int The objects, or a count when the query asks for one.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function searchObjects(array $query=[], SearchOptions $options=new SearchOptions()): array|int;

    /**
     * Search one register/schema pair named by slugs in this scope.
     *
     * @param RegisterSchemaSlugs $target  The register and schema slugs.
     * @param array               $filters Field filters and _-prefixed options.
     *
     * @return array|int The objects, or a count when the filters ask for one.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function searchObjectsBySlug(RegisterSchemaSlugs $target, array $filters=[]): array|int;

    /**
     * List the objects one object refers to in this scope.
     *
     * @param string $objectId The object id or uuid.
     * @param array  $query    Search query for the related objects.
     *
     * @return array The paginated related objects.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function getObjectUses(string $objectId, array $query=[]): array;

    /**
     * List the objects that refer to one object in this scope.
     *
     * @param string $objectId The object id or uuid.
     * @param array  $query    Search query for the related objects.
     *
     * @return array The paginated related objects.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function getObjectUsedBy(string $objectId, array $query=[]): array;

    /**
     * Render one object entity in this scope.
     *
     * @param ObjectEntity     $entity    The entity to render.
     * @param RenderSelection|null $selection Extend, filter and fields selection.
     *
     * @return array The rendered object.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function renderEntity(ObjectEntity $entity, ?RenderSelection $selection=null): array;

    /**
     * Count the objects a search query matches in this scope.
     *
     * @param array           $query     The search query.
     * @param ObjectSelection $selection Id and uses selection.
     *
     * @return int The number of matching objects.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function countSearchObjects(array $query=[], ObjectSelection $selection=new ObjectSelection()): int;

    /**
     * Search objects with pagination and facets in this scope.
     *
     * @param array         $query   The search query.
     * @param SearchOptions $options Id/uses selection and view bounds.
     *
     * @return array The page of results with its pagination and facets.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function searchObjectsPaginated(array $query=[], SearchOptions $options=new SearchOptions()): array;

}//end interface
