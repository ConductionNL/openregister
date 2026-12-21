<?php

/**
 * ScopedObjectReads: object reads that apply the checks of one AccessScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ScopedObjectReadsInterface;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessScope;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Object reads that apply the checks of one {@see AccessScope}.
 *
 * Each read goes to the flagged object contract with the flags the scope
 * stands for. {@see ScopedObjectOperations} adds the writes.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class ScopedObjectReads implements ScopedObjectReadsInterface
{

    /**
     * Bind the object operations to one scope.
     *
     * @param ObjectOperationsInterface $objects The object operations the calls go to.
     * @param AccessScope               $scope   Which access checks the calls apply.
     *
     * @return void
     */
    public function __construct(
        protected readonly ObjectOperationsInterface $objects,
        protected readonly AccessScope $scope
    ) {
    }//end __construct()

    /**
     * Whether this scope applies RBAC checks.
     *
     * @return bool True for Caller and SkipTenancy.
     */
    protected function rbac(): bool
    {
        return $this->scope->appliesRbac();
    }//end rbac()

    /**
     * Whether this scope applies multitenancy filtering.
     *
     * @return bool True for Caller and SkipRbac.
     */
    protected function tenancy(): bool
    {
        return $this->scope->appliesMultitenancy();
    }//end tenancy()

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
    #[\Override]
    public function find(int|string $id, ?ObjectFindOptions $options=null): ?ObjectEntity
    {
        return $this->objects->find(id: $id, options: $options, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end find()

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
    #[\Override]
    public function findSilent(string $id, ?ObjectFindOptions $options=null): ObjectEntity
    {
        return $this->objects->findSilent(id: $id, options: $options, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end findSilent()

    /**
     * List objects matching a config array in this scope.
     *
     * @param array $config Filters, limit, offset, order, extend and the like.
     *
     * @return array The matching objects.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function findAll(array $config=[]): array
    {
        return $this->objects->findAll(config: $config, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end findAll()

    /**
     * List objects matching a search query in this scope.
     *
     * @param array $query The search query (direct field filters and _-prefixed options).
     *
     * @return array|int The objects, or a count when the query asks for one.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function listObjects(array $query=[]): array|int
    {
        return $this->objects->listObjects(query: $query, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end listObjects()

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
    #[\Override]
    public function getLogs(string $uuid, array $filters=[]): array
    {
        return $this->objects->getLogs(uuid: $uuid, filters: $filters, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end getLogs()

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
    #[\Override]
    public function searchObjects(array $query=[], SearchOptions $options=new SearchOptions()): array|int
    {
        return $this->objects->searchObjects(query: $query, options: $options, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end searchObjects()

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
    #[\Override]
    public function searchObjectsBySlug(RegisterSchemaSlugs $target, array $filters=[]): array|int
    {
        return $this->objects->searchObjectsBySlug(target: $target, filters: $filters, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end searchObjectsBySlug()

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
    #[\Override]
    public function getObjectUses(string $objectId, array $query=[]): array
    {
        return $this->objects->getObjectUses(objectId: $objectId, query: $query, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end getObjectUses()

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
    #[\Override]
    public function getObjectUsedBy(string $objectId, array $query=[]): array
    {
        return $this->objects->getObjectUsedBy(objectId: $objectId, query: $query, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end getObjectUsedBy()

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
    #[\Override]
    public function renderEntity(ObjectEntity $entity, ?RenderSelection $selection=null): array
    {
        return $this->objects->renderEntity(entity: $entity, selection: $selection, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end renderEntity()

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
    #[\Override]
    public function countSearchObjects(array $query=[], ObjectSelection $selection=new ObjectSelection()): int
    {
        return $this->objects->countSearchObjects(query: $query, selection: $selection, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end countSearchObjects()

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
    #[\Override]
    public function searchObjectsPaginated(array $query=[], SearchOptions $options=new SearchOptions()): array
    {
        return $this->objects->searchObjectsPaginated(query: $query, options: $options, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end searchObjectsPaginated()

}//end class
