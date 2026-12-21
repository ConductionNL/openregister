<?php

/**
 * ObjectWriterInterface: Saves, creates and updates one object.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessScope;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Saves, creates and updates one object.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface ObjectWriterInterface
{

    /**
     * Save a single object (HIGH-LEVEL ORCHESTRATION METHOD)
     *
     * ARCHITECTURAL ROLE:
     * This is a high-level orchestration method that handles context management, permission checks,
     * and delegates the actual saving logic to the SaveObject handler. It manages the application
     * state and cross-cutting concerns before and after the save operation.
     *
     * RESPONSIBILITY SEPARATION:
     * - ObjectService.saveObject() = Context setup, RBAC, state management, rendering
     * - SaveObject.saveObject() = Actual saving logic, relations, validation, database operations
     *
     * WORKFLOW:
     * 1. Set register/schema context
     * 2. Handle ObjectEntity input conversion
     * 3. Perform RBAC permission checks
     * 4. Delegate to SaveObject handler for actual saving
     * 5. Render and return the result
     *
     * FOR BULK OPERATIONS: Use saveObjects() method for optimized bulk processing
     *
     * @param array|ObjectEntity $object        The object data to save or ObjectEntity instance
     * @param ObjectSaveOptions  $options       The register and schema (object or ID/UUID), the UUID of the
     *                                          object to update, the properties to extend the result with,
     *                                          the files uploaded from multipart/form-data, the save policy
     *                                          (events and audit, validation, insert-only, duplicate
     *                                          override) and the actor (explicit acting user, explicit or
     *                                          SYSTEM owner of a new row). See SavePolicy and SaveActor.
     * @param bool               $_rbac         Whether to apply RBAC checks (default: true) Deprecated: pass $scope.
     * @param bool               $_multitenancy Whether to apply multitenancy filtering (default: true) Deprecated: pass $scope.
     * @param AccessScope|null   $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return ObjectEntity The saved and rendered object
     *
     * @throws Exception If there is an error during save
     *
     * @TODO Add property-level RBAC validation here
     * Before saving object data, check if user has permission to create/update specific properties
     * based on property-level authorization arrays in the schema.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function saveObject(
        array | ObjectEntity $object,
        ObjectSaveOptions $options=new ObjectSaveOptions(),
        bool $_rbac=true,
        bool $_multitenancy=true,
        ?AccessScope $scope=null
    ): ObjectEntity;

    /**
     * Create new object
     *
     * @param array $data          Object data
     * @param bool  $_rbac         Apply RBAC checks Deprecated: pass $scope.
     * @param bool  $_multitenancy Apply multitenancy filtering Deprecated: pass $scope.
     * @param AccessScope|null $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return ObjectEntity Created object entity
     *
     * @throws \Exception If creation fails
     *
     * @spec exclude Facade delegating to saveObject(); create behavior owned by object-interactions / object-lifecycle.
     */
    public function createObject(array $data, bool $_rbac=true, bool $_multitenancy=true, ?AccessScope $scope=null): ObjectEntity;

    /**
     * REPLACE an existing object's data wholesale. This does NOT merge.
     *
     * PUT semantics, inherited from `saveObject()`: `$data` becomes the object's
     * data in full, so a stored property absent from `$data` is written away
     * rather than left alone. The stored object is read only for where it lives,
     * never merged, so a one-key payload stores a one-key object and reports success.
     *
     * Callers holding a PARTIAL payload want `patchObject()`, which reads,
     * merges and then saves. Both are published on `ObjectServiceInterface`;
     * the contract's docblock for this method used to say "apply a partial
     * update", which is the opposite of the behaviour and is what sent at least
     * one consuming app down the erasing path.
     *
     * Replace semantics are deliberate and must not change: existing callers
     * pass a complete object and rely on an omitted property being cleared.
     *
     * @param string $objectId      Object ID or UUID
     * @param array  $data          The object's COMPLETE new data. Anything omitted is dropped.
     * @param bool   $_rbac         Apply RBAC checks; passed to the save as saveObject() takes it Deprecated: pass $scope.
     * @param bool   $_multitenancy Apply multitenancy filtering; passed to the save as saveObject() takes it Deprecated: pass $scope.
     * @param AccessScope|null $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return ObjectEntity Replaced object entity
     *
     * @throws \Exception If update fails
     *
     * @see ObjectService::patchObject() for the merging counterpart.
     *
     * @spec exclude Facade delegating to saveObject() with id; update behavior owned by object-interactions / object-lifecycle.
     */
    public function updateObject(string $objectId, array $data, bool $_rbac=true, bool $_multitenancy=true, ?AccessScope $scope=null): ObjectEntity;

}//end interface
