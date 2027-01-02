<?php

/**
 * Handler and cache accessors on ObjectService
 *
 * Getters for the handlers, mapper and cache invalidators, moved out of ObjectService unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Structural move of existing methods, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\ObjectServiceMapperAdapter;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\Object\BulkCacheInvalidator;
use OCA\OpenRegister\Service\Object\FacetCacheVersionInterface;
use OCA\OpenRegister\Service\Object\ObjectCacheInvalidator;

/**
 * Handler and cache accessors on ObjectService.
 */
trait ObjectServiceAccessors
{

    /**
     * The cache invalidator of this service.
     *
     * @return ObjectCacheInvalidator
     */
    private function cacheInvalidator(): ObjectCacheInvalidator
    {
        $this->cacheInvalidator ??= new ObjectCacheInvalidator(
            container: $this->container,
            logger: $this->logger
        );

        return $this->cacheInvalidator;
    }//end cacheInvalidator()

    /**
     * The bulk cache invalidator of this service.
     *
     * @return BulkCacheInvalidator
     */
    private function bulkCacheInvalidator(): BulkCacheInvalidator
    {
        $this->bulkCacheInvalidator ??= new BulkCacheInvalidator(
            cacheHandler: $this->storage->cacheHandler,
            logger: $this->logger,
            facetVersions: $this->facetCacheVersions()
        );

        return $this->bulkCacheInvalidator;
    }//end bulkCacheInvalidator()

    /**
     * The facet freshness counter, or null when the container cannot give one.
     *
     * @return FacetCacheVersionInterface|null
     *
     * @spec openspec/specs/faceting-configuration/spec.md#requirement-an-object-write-must-invalidate-the-facet-response-derived-from-it
     */
    private function facetCacheVersions(): ?FacetCacheVersionInterface
    {
        try {
            return $this->container->get(FacetCacheVersionInterface::class);
        } catch (\Throwable $e) {
            return null;
        }
    }//end facetCacheVersions()

    /**
     * Get sub-objects created during the last save operation.
     *
     * Returns an array of sub-objects indexed by their UUID, suitable for
     * inclusion in the parent object's @self.objects property.
     *
     * @return array<string, array> Sub-objects indexed by UUID
     */
    public function getCreatedSubObjects(): array
    {
        return $this->saveHandler->getCreatedSubObjects();
    }//end getCreatedSubObjects()

    /**
     * Get the CacheHandler instance for name resolution.
     *
     * Used by controllers to resolve UUID-to-name mappings for _names extension.
     *
     * @return CacheHandlerInterface The cache handler instance.
     */
    #[\Override]
    public function getCacheHandler(): CacheHandlerInterface
    {
        return $this->storage->cacheHandler;
    }//end getCacheHandler()

    /**
     * Get the delete handler.
     *
     * @return DeleteObject The delete handler.
     */
    #[\Override]
    public function getDeleteHandler(): DeleteObject
    {
        return $this->removal->deleteHandler;
    }//end getDeleteHandler()

    /**
     * Get the permission handler.
     *
     * Used by controllers that report on a decision rather than make one: the
     * actions a reader may take on the record they just read, and the rules
     * behind them. The verdict itself stays inside this service.
     *
     * @return PermissionHandlerInterface The permission handler.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function getPermissionHandler(): PermissionHandlerInterface
    {
        return $this->permissionHandler;
    }//end getPermissionHandler()

    /**
     * Clear the created sub-objects cache.
     *
     * Should be called before processing a new parent object.
     *
     * @return void
     *
     * @spec exclude One-line delegation to SaveObject::clearCreatedSubObjects(); cache-reset plumbing.
     */
    #[\Override]
    public function clearCreatedSubObjects(): void
    {
        $this->saveHandler->clearCreatedSubObjects();
    }//end clearCreatedSubObjects()

    /**
     * Reset the current register, schema, and object context.
     *
     * Called by external apps (e.g. OpenConnector) before performing a fresh
     * lookup to prevent stale context from a previous request bleeding through.
     *
     * @return void
     *
     * @spec exclude Context-reset setter nulling the current register/schema/object fields; no business rule.
     *
     * @orphaned-write-capability exclude Live, called only from a sibling repo.
     *   openconnector's EndpointService calls it from six sites (lines 1480,
     *   2741, 2750, 3227, 3229 and 3684) before each fresh lookup. CI checks
     *   out this repo alone, so the caller index cannot see them and the method
     *   reads as dead. This is the exact case hydra#106 recorded against this
     *   very method: acting on that verdict would have broken endpoint
     *   rendering.
     */
    #[\Override]
    public function clearCurrents(): void
    {
        $this->currentRegister  = null;
        $this->currentSchema    = null;
        $this->currentSchemaRef = null;
        $this->currentObject    = null;
    }//end clearCurrents()

    /**
     * Return the internal object-validation handler.
     *
     * Exposed so adapters and external services can run validation without
     * depending on ObjectService internals directly.
     *
     * @return ValidateObjectInterface
     */
    #[\Override]
    public function getValidateHandler(): ValidateObjectInterface
    {
        return $this->validateHandler;
    }//end getValidateHandler()

    /**
     * Return a mapper-like adapter scoped to the given register and schema.
     *
     * Allows external apps to interact with OpenRegister objects through a
     * familiar mapper contract without depending on ObjectService internals.
     *
     * A register or schema may be named by id, uuid or slug: a non-numeric
     * string is resolved through its mapper and the adapter is scoped to the
     * id it names. A register string that resolves to nothing (e.g. the type
     * hint 'objectEntity' passed by OpenConnector) still gives the unscoped
     * adapter, so find() searches globally, but it is logged: a mistyped slug
     * no longer widens every later query in silence.
     *
     * @param int|string|null $register Register id, uuid or slug, or a type-hint string.
     * @param int|string|null $schema   Schema id, uuid or slug.
     *
     * @return ObjectServiceMapperAdapter
     *
     * @spec exclude Factory accessor returning a register/schema-scoped mapper adapter for external callers; no business rule.
     * @see  https://github.com/ConductionNL/openregister/issues/2434
     */
    public function getMapper(int|string|null $register=null, int|string|null $schema=null): ObjectServiceMapperAdapter
    {
        $registerId = $this->mapperScopeId(kind: 'register', ref: $register);
        if ($register !== null && $registerId === null) {
            // Not a register this instance knows: a type hint such as 'objectEntity'.
            // Keep today's unconstrained adapter, so find() searches everywhere.
            return new ObjectServiceMapperAdapter(objectService: $this, register: null, schema: null);
        }

        return new ObjectServiceMapperAdapter(
            objectService: $this,
            register: $registerId,
            // An unresolved schema ref stays as given: the read path resolves it
            // again and answers 'not found' instead of widening to the register.
            schema: ($this->mapperScopeId(kind: 'schema', ref: $schema) ?? $schema)
        );
    }//end getMapper()
}//end trait
