<?php

/**
 * Object saves on ObjectService
 *
 * Save entry points and their option readers, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Contract\BulkSaveOptions as PublishedBulkSaveOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Contract\SaveActor as PublishedSaveActor;
use OCA\OpenRegister\Contract\SavePolicy as PublishedSavePolicy;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ObjectSaveRun;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Service\Object\RenderRequest;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;

/**
 * Object saves on ObjectService.
 */
trait ObjectServiceSaves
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
     * @param array|ObjectEntity         $object        The object data to save or ObjectEntity instance
     * @param PublishedObjectSaveOptions $options       The register and schema (object or ID/UUID), the UUID of the
     *                                                  object to update, the properties to extend the result with,
     *                                                  the files uploaded from multipart/form-data, the save policy
     *                                                  (events and audit, validation, insert-only, duplicate
     *                                                  override) and the actor (explicit acting user, explicit or
     *                                                  SYSTEM owner of a new row). See SavePolicy and SaveActor.
     * @param bool                       $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool                       $_multitenancy Whether to apply multitenancy filtering (default: true)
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
    #[\Override]
    public function saveObject(
        array | ObjectEntity $object,
        PublishedObjectSaveOptions $options=new ObjectSaveOptions(),
        bool $_rbac=true,
        bool $_multitenancy=true
    ): ObjectEntity {
        return $this->saveAtTransitionBoundary(
            object: $object,
            options: $this->saveRunOptions(options: $options, rbac: $_rbac, multitenancy: $_multitenancy)
        );
    }//end saveObject()

    /**
     * The options array a save run reads, built from the published save options.
     *
     * @param PublishedObjectSaveOptions $options      The published save options.
     * @param bool                       $rbac         Whether RBAC checks apply.
     * @param bool                       $multitenancy Whether multitenancy filtering applies.
     *
     * @return array<string, mixed> The save run's options.
     *
     * @spec exclude Private step of saveObject(); maps the value objects onto the run's option keys.
     */
    private function saveRunOptions(PublishedObjectSaveOptions $options, bool $rbac, bool $multitenancy): array
    {
        return [
            'extend'        => $options->extend,
            'register'      => $options->target->register,
            'schema'        => $options->target->schema,
            'uuid'          => $options->uuid,
            '_rbac'         => $rbac,
            '_multitenancy' => $multitenancy,
            'uploadedFiles' => $options->uploadedFiles,
        ] + self::savePolicyOptions(policy: $options->policy) + self::saveActorOptions(actor: $options->actor);
    }//end saveRunOptions()

    /**
     * The save run's option keys that come from the save policy.
     *
     * @param PublishedSavePolicy $policy The save policy.
     *
     * @return array<string, mixed> The silent, validation, fail-if-exists and dedup-override options.
     *
     * @spec exclude Private step of saveObject(); maps the value object onto option keys.
     */
    private static function savePolicyOptions(PublishedSavePolicy $policy): array
    {
        return [
            'silent'         => $policy->silent,
            '_validation'    => $policy->validation,
            'failIfExists'   => $policy->failIfExists,
            '_dedupOverride' => $policy->dedupOverride,
        ];
    }//end savePolicyOptions()

    /**
     * The save run's option keys that come from the save actor.
     *
     * @param PublishedSaveActor $actor The save actor.
     *
     * @return array<string, mixed> The current user, unowned, owner and organisation options.
     *
     * @spec exclude Private step of saveObject(); maps the value object onto option keys.
     */
    private static function saveActorOptions(PublishedSaveActor $actor): array
    {
        return [
            'currentUser'   => $actor->currentUser,
            '_unowned'      => $actor->unowned,
            '_owner'        => $actor->owner,
            '_organisation' => $actor->organisation,
        ];
    }//end saveActorOptions()

    /**
     * The render request for a saved object: the run's extend, no filter, from the top.
     *
     * @param ObjectSaveRun $run The save run.
     *
     * @return RenderRequest The render request.
     *
     * @spec exclude Private step of renderSave(); builds the request value object.
     */
    private static function saveRenderRequest(ObjectSaveRun $run): RenderRequest
    {
        return new RenderRequest(
            selection: new RenderSelection(extend: ($run->options['extend'] ?? []), filter: [], fields: [], unset: []),
            preloads: new RenderPreloads(registers: null, schemas: null, objects: []),
            path: new RenderPath(depth: 0, visitedIds: [])
        );
    }//end saveRenderRequest()

    /**
     * The save options the save handler gets: this service's register and schema and the run's options.
     *
     * @param array $options The save run's options.
     *
     * @return ObjectSaveOptions The save options.
     *
     * @spec exclude Private step of persistObject(); builds the options value object.
     */
    private function persistOptions(array $options): ObjectSaveOptions
    {
        return new ObjectSaveOptions(
            target: new ObjectFindTarget(register: $this->currentRegister, schema: $this->currentSchema),
            uuid: $options['uuid'],
            uploadedFiles: $options['uploadedFiles'],
            policy: self::savePolicyOf(options: $options),
            actor: self::saveActorOf(options: $options)
        );
    }//end persistOptions()

    /**
     * The save policy carried in a resolved save-options array.
     *
     * @param array<string, mixed> $options The resolved save options.
     *
     * @return SavePolicy The policy.
     */
    private static function savePolicyOf(array $options): SavePolicy
    {
        return new SavePolicy(
            silent: $options['silent'],
            validation: $options['_validation'],
            failIfExists: $options['failIfExists'],
            dedupOverride: $options['_dedupOverride']
        );
    }//end savePolicyOf()

    /**
     * The acting user, owner and organisation carried in a resolved save-options array.
     *
     * @param array<string, mixed> $options The resolved save options.
     *
     * @return SaveActor The actor.
     */
    private static function saveActorOf(array $options): SaveActor
    {
        return new SaveActor(
            currentUser: $options['currentUser'],
            owner: $options['_owner'],
            unowned: $options['_unowned'],
            organisation: ($options['_organisation'] ?? null)
        );
    }//end saveActorOf()

    /**
     * Bulk Save Operations Orchestrator (HIGH-PERFORMANCE BULK PROCESSING)
     *
     * ARCHITECTURAL ROLE:
     * This is the primary bulk operations orchestrator that coordinates high-performance bulk saving
     * of multiple objects. It implements advanced performance optimizations including schema analysis
     * caching, memory optimization, single-pass processing, and batch database operations.
     *
     * PERFORMANCE OPTIMIZATIONS IMPLEMENTED:
     * 1. ✅ Eliminate redundant object fetch after save - reconstructed from existing data
     * 2. ✅ Consolidate schema cache - single persistent cache across operations
     * 3. ✅ Batch writeBack operations - bulk UPDATEs instead of individual calls
     * 4. ✅ Single-pass inverse relations - combined scanning and applying
     * 5. ✅ Optimize object transformation - in-place operations, minimal copying
     * 6. ✅ Comprehensive schema analysis - single pass for all requirements
     * 7. ✅ Memory optimization - pass-by-reference, selective updates
     *
     * RESPONSIBILITY SEPARATION:
     * - ObjectService.saveObjects() = Bulk orchestration, performance optimization, chunking
     * - SaveObject methods = Individual object complexities (cascading, writeBack)
     * - MagicMapper.saveObjects() = Actual database bulk operations
     *
     * WORKFLOW:
     * 1. Comprehensive schema analysis and caching
     * 2. Memory-optimized object preparation with relation processing
     * 3. Optional validation with minimal copying
     * 4. In-place format transformation
     * 5. Batch database operations
     * 6. Optimized inverse relation processing
     * 7. Bulk writeBack operations
     *
     * FOR INDIVIDUAL OBJECTS: Use saveObject() method for full feature set
     *
     * PERFORMANCE GAINS:
     * - Database calls: ~60-70% reduction
     * - Memory usage: ~40% reduction
     * - Time complexity: O(N*M*P) → O(N*M)
     * - Processing speed: 2-3x faster for large datasets
     *
     * Update semantics: a row whose uuid names a stored object updates it with
     * the properties the row carries (an explicit null clears one) and keeps
     * every property the row omits, whatever else is in the batch (the result
     * says `updateMode: "merge"`). saveObject() replaces instead and
     * patchObject() merges. Properties the schema does not declare are not
     * stored; the result lists them per uuid under `droppedProperties`.
     *
     * @param array                    $objects       Array of objects in serialized format
     * @param PublishedBulkSaveOptions $options       The register and schema for rows that name none (optional
     *                                                filters for validation), whether to validate objects
     *                                                against schema definitions, whether to dispatch object
     *                                                lifecycle events, and whether to write audit trail rows
     *                                                (bulk mirror of `silent`)
     * @param bool                     $_rbac         Whether to apply RBAC filtering
     * @param bool                     $_multitenancy Whether to apply multi-organization filtering
     *
     * @throws \InvalidArgumentException If required fields are missing from any object
     * @throws \OCP\DB\Exception If a database error occurs during bulk operations
     *
     * @psalm-param   array<int, array<string, mixed>> $objects
     * @phpstan-param array<int, array<string, mixed>> $objects
     *
     * @return array Comprehensive bulk operation results with statistics and categorized objects
     *
     * @phpstan-return array<string, mixed>
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    #[\Override]
    public function saveObjects(
        array $objects,
        PublishedBulkSaveOptions $options=new BulkSaveOptions(),
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array {
        // A BULK SAVE SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER.
        // Same contract as saveObject(); see restoreScopeContext().
        $access = new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy);

        return $this->preservingScope(
            operation: fn (): array => $this->saveBulkWithinScope(objects: $objects, options: $options, access: $access)
        );
    }//end saveObjects()

    /**
     * Runs one bulk save inside the context saveObjects() keeps.
     *
     * @param array                    $objects The objects to save.
     * @param PublishedBulkSaveOptions $options The register, schema, validation, events and audit choices of the call.
     * @param AccessFlags              $access  The caller's RBAC and multitenancy flags.
     *
     * @phpstan-param array<int, array<string, mixed>> $objects
     * @psalm-param   array<int, array<string, mixed>> $objects
     *
     * @return array The bulk result of the SaveObjects handler.
     *
     * @spec exclude Private step of saveObjects(); write behaviour owned by the SaveObjects handler.
     */
    private function saveBulkWithinScope(array $objects, PublishedBulkSaveOptions $options, AccessFlags $access): array
    {
        $this->openBulkSave(register: $options->defaults->register, schema: $options->defaults->schema);

        $bulkResult = $this->saveObjectsHandler->saveObjects(
            objects: $objects,
            options: $this->bulkSaveOptions(options: $options),
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );

        $this->invalidateAfterBulkSave(bulkResult: $bulkResult);
        return $bulkResult;
    }//end saveBulkWithinScope()
}//end trait
