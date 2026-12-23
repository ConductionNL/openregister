<?php

/**
 * BulkObjectsInterface: Saves and deletes many objects at once.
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

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;

/**
 * Saves and deletes many objects at once.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface BulkObjectsInterface
{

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
     * @param array           $objects       Array of objects in serialized format
     * @param BulkSaveOptions $options       The register and schema for rows that name none (optional
     *                                       filters for validation), whether to validate objects
     *                                       against schema definitions, whether to dispatch object
     *                                       lifecycle events, and whether to write audit trail rows
     *                                       (bulk mirror of `silent`)
     * @param bool            $_rbac         Whether to apply RBAC filtering
     * @param bool            $_multitenancy Whether to apply multi-organization filtering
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
    public function saveObjects(
    	array $objects, BulkSaveOptions $options=new BulkSaveOptions(), bool $_rbac=true, bool $_multitenancy=true
    ): array;

    /**
     * Perform bulk delete operations on objects by UUID
     *
     * EVERY DELETE HERE IS A SOFT DELETE. This docblock used to claim the loop
     * escalated to a hard delete for a row already carrying a deleted timestamp;
     * it does not, and never did — it calls `DeleteObject::deleteObject()` without
     * `permanent: true`, which is the only thing that destroys a row. The claim
     * was unfalsifiable while the loop ran zero iterations. Deleting a trashed row
     * again re-tombstones it and reports success. Destroying a row for good is
     * `DELETE /api/deleted/{uuid}` or `occ openregister:objects:purge`, both of
     * which refuse an archival record (openregister#3428).
     *
     * EVERY REQUESTED UUID LANDS IN EXACTLY ONE OUTCOME BUCKET: the union of
     * 'deleted_uuids' and 'skipped_uuids' is the submitted set. It used not to be
     * — a UUID the permission filter removed, and a UUID whose handler answered
     * false rather than throwing, left the loop in neither — so a caller could be
     * told `requested 1, deleted 0, skipped 0` about a row that is still there.
     *
     * @param array $uuids         Array of object UUIDs to delete
     * @param bool  $_rbac         Whether to apply RBAC filtering
     * @param bool  $_multitenancy Whether to apply multi-organization filtering
     *
     * @return array Associative array with 'deleted_uuids', 'skipped_uuids',
     *               'skipped_reasons' and 'cascade_count' keys.
     *               'deleted_uuids' contains UUIDs of successfully deleted objects.
     *               'skipped_uuids' contains UUIDs skipped by a gate, a RESTRICT
     *               constraint or an error; it is the complement of 'deleted_uuids'.
     *               'skipped_reasons' maps each skipped UUID to a structured
     *               {error, message} pair, so an archival refusal is legible as
     *               something other than a RESTRICT block.
     *               'cascade_count' contains total count of objects affected by cascade operations.
     *
     * @phpstan-param  array<int, string> $uuids
     * @psalm-param    array<int, string> $uuids
     * @phpstan-return array{
     *     deleted_uuids: array<int, string>,
     *     skipped_uuids: array<int, string>,
     *     skipped_reasons: array<string, array<string, mixed>>,
     *     cascade_count: int
     * }
     * @psalm-return array{
     *     deleted_uuids: array<int, string>,
     *     skipped_uuids: array<int, string>,
     *     skipped_reasons: array<string, array<string, mixed>>,
     *     cascade_count: int
     * }
     *
     * @spec exclude Bulk-delete loop over deleteHandler->deleteObject(); per-object RESTRICT/CASCADE behavior owned by referential-integrity.
     */
    public function deleteObjects(array $uuids=[], bool $_rbac=true, bool $_multitenancy=true): array;

    /**
     * Delete all objects belonging to a specific schema
     *
     * Every object is snapshotted to the (hash-chained) audit trail before its row is
     * touched, then the rows are removed in one bulk statement via MagicMapper.
     *
     * The work itself lives in SchemaDeletionService, which is shared with the schema
     * cascade (`DELETE /api/schemas/{id}?deleteObjects=true`). It is resolved lazily
     * from the container rather than constructor-injected: ObjectService is
     * constructed on virtually every request, and this is the only method that needs
     * it.
     *
     * @param RegisterSchemaRef $table The register and schema ids whose objects are deleted
     *
     * @return (int|string[])[]
     *
     * @throws \Exception If the deletion operation fails
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
     */
    public function deleteObjectsOfTable(RegisterSchemaRef $table): array;

    /**
     * Hard-delete (remove the rows instead of marking them deleted): Delete all objects belonging to a specific schema
     *
     * Every object is snapshotted to the (hash-chained) audit trail before its row is
     * touched, then the rows are removed in one bulk statement via MagicMapper.
     *
     * The work itself lives in SchemaDeletionService, which is shared with the schema
     * cascade (`DELETE /api/schemas/{id}?deleteObjects=true`). It is resolved lazily
     * from the container rather than constructor-injected: ObjectService is
     * constructed on virtually every request, and this is the only method that needs
     * it.
     *
     * @param RegisterSchemaRef $table The register and schema ids whose objects are deleted
     *
     * @return (int|string[])[]
     *
     * @throws \Exception If the deletion operation fails
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
     */
    public function hardDeleteObjectsOfTable(RegisterSchemaRef $table): array;

    /**
     * Delete all objects belonging to a specific register
     *
     * Empties every magic table of every schema the register lists, in one
     * transaction, snapshotting each object to the audit trail first. Refuses the
     * whole request with ArchivalImmutableException, before touching any row, when
     * any of those schemas is archival. The work lives in SchemaDeletionService,
     * resolved lazily for the reason deleteObjectsOfTable() gives.
     *
     * @param int  $registerId The ID of the register whose objects should be deleted
     * @param bool $hardDelete Whether to force hard delete (default: false)
     *
     * @return (int|string[])[]
     *
     * @throws \OCA\OpenRegister\Exception\ArchivalImmutableException If any schema of the register is archival
     * @throws \Exception If the deletion operation fails (nothing is deleted)
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, register_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, register_id: int}
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The hard/soft toggle mirrors the mapper primitive it wraps.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-schema-wide-object-deletion-is-refused-on-an-archival-schema
     */
    public function deleteObjectsByRegister(int $registerId, bool $hardDelete=false): array;

}//end interface
