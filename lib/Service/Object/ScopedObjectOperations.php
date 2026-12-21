<?php

/**
 * ScopedObjectOperations: object reads and writes that apply the checks of one AccessScope.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Objects\ScopedObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Object reads and writes that apply the checks of one {@see \OCA\OpenRegister\Kernel\Contracts\Value\AccessScope}.
 *
 * What ObjectService::withScope() returns. The reads come from
 * {@see ScopedObjectReads}; the writes go to the flagged object contract
 * with the flags the scope stands for.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class ScopedObjectOperations extends ScopedObjectReads implements ScopedObjectOperationsInterface
{

    /**
     * Create an object in this scope.
     *
     * @param array $data The object data, with register and schema set on the service or in @self.
     *
     * @return ObjectEntity The created object.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function createObject(array $data): ObjectEntity
    {
        return $this->objects->createObject(data: $data, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end createObject()

    /**
     * Replace an object in this scope.
     *
     * @param string $objectId The object id or uuid.
     * @param array  $data     The full object data.
     *
     * @return ObjectEntity The updated object.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function updateObject(string $objectId, array $data): ObjectEntity
    {
        return $this->objects->updateObject(objectId: $objectId, data: $data, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end updateObject()

    /**
     * Patch an object in this scope.
     *
     * @param ObjectPatch $patch The object and the fields to change.
     *
     * @return ObjectEntity The patched object.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function patchObject(ObjectPatch $patch): ObjectEntity
    {
        return $this->objects->patchObject(patch: $patch, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end patchObject()

    /**
     * Delete an object in this scope.
     *
     * @param ObjectDeletion $deletion The object to delete and how.
     *
     * @return bool True when the object was deleted.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function deleteObject(ObjectDeletion $deletion): bool
    {
        return $this->objects->deleteObject(deletion: $deletion, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end deleteObject()

    /**
     * Delete several objects in this scope.
     *
     * @param array $uuids The object uuids.
     *
     * @return array The uuids that were deleted.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function deleteObjects(array $uuids=[]): array
    {
        return $this->objects->deleteObjects(uuids: $uuids, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end deleteObjects()

    /**
     * Create or update one object in this scope.
     *
     * @param array|ObjectEntity $object  The object data or entity.
     * @param ObjectSaveOptions  $options Register, schema, uuid, folder and save policy.
     *
     * @return ObjectEntity The saved object.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function saveObject(array|ObjectEntity $object, ObjectSaveOptions $options=new ObjectSaveOptions()): ObjectEntity
    {
        return $this->objects->saveObject(object: $object, options: $options, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end saveObject()

    /**
     * Save a batch of objects in this scope.
     *
     * @param array           $objects The objects to save.
     * @param BulkSaveOptions $options Register, schema, validation, events and batching.
     *
     * @return array The bulk save result.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function saveObjects(array $objects, BulkSaveOptions $options=new BulkSaveOptions()): array
    {
        return $this->objects->saveObjects(objects: $objects, options: $options, _rbac: $this->rbac(), _multitenancy: $this->tenancy());
    }//end saveObjects()

}//end class
