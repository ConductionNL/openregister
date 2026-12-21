<?php

/**
 * ScopedObjectWritesInterface: object writes bound to one AccessScope.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Object writes bound to one {@see \OCA\OpenRegister\Kernel\Contracts\Value\AccessScope}.
 *
 * Got from {@see ObjectScopingInterface::withScope()}. The same writes as the object
 * contracts, without the `bool $_rbac, bool $_multitenancy` pair: the scope decides.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface ScopedObjectWritesInterface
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
    public function createObject(array $data): ObjectEntity;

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
    public function updateObject(string $objectId, array $data): ObjectEntity;

    /**
     * Patch an object in this scope.
     *
     * @param ObjectPatch $patch The object and the fields to change.
     *
     * @return ObjectEntity The patched object.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function patchObject(ObjectPatch $patch): ObjectEntity;

    /**
     * Delete an object in this scope.
     *
     * @param ObjectDeletion $deletion The object to delete and how.
     *
     * @return bool True when the object was deleted.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function deleteObject(ObjectDeletion $deletion): bool;

    /**
     * Delete several objects in this scope.
     *
     * @param array $uuids The object uuids.
     *
     * @return array The uuids that were deleted.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function deleteObjects(array $uuids=[]): array;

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
    public function saveObject(array|ObjectEntity $object, ObjectSaveOptions $options=new ObjectSaveOptions()): ObjectEntity;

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
    public function saveObjects(array $objects, BulkSaveOptions $options=new BulkSaveOptions()): array;

}//end interface
