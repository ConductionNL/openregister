<?php

/**
 * ObjectPatchDeleteInterface: Patches or deletes one object.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessScope;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;

/**
 * Patches or deletes one object.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface ObjectPatchDeleteInterface
{

    /**
     * Patch an existing object (PATCH-semantic partial update).
     *
     * This is the fleet's supported PATCH-semantic write path. `saveObject()` is
     * PUT-semantic — a property absent from the payload is written as null — so
     * every partial-write caller either merges first or silently nulls live
     * data. That merge belongs here, once, rather than in each caller.
     *
     * MERGE RULES (RFC 7386 shaped):
     *  - a key present with a non-null value overwrites the stored value;
     *  - a key absent from the payload leaves the stored value untouched;
     *  - a key present with an explicit `null` clears the stored value, so
     *    "unset this" is expressible and distinguishable from "not mentioned";
     *  - two associative arrays merge recursively on the same three rules;
     *  - lists (JSON arrays) are replaced wholesale, never element-merged —
     *    there is no stable identity to merge elements on and a positional
     *    merge corrupts any reordered list.
     *
     * The identifier is NOT cast to int. It is resolved as a uuid, a slug or a
     * numeric id, scoped to exactly one magic table when both the register and
     * the schema of the patch target are supplied (the #1638 defect class).
     *
     * The merged result goes through `saveObject()`, so schema validation, the
     * audit trail and event dispatch all apply — a patch is a save of a
     * different shape, not a privileged shortcut around one.
     *
     * @param ObjectPatch $patch         The object id, uuid or slug, the partial data to merge, the
     *                                   optional register and schema scope, and the explicit acting
     *                                   user forwarded to `saveObject()`. Non-HTTP callers (cron, flow
     *                                   runs, import pipelines) MUST set one to avoid the default-deny
     *                                   fall-through.
     * @param bool        $_rbac         Whether to apply RBAC checks (default: true). Deprecated: pass $scope.
     * @param bool        $_multitenancy Whether to apply multitenancy filtering (default: true). Deprecated: pass $scope.
     * @param AccessScope|null $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return ObjectEntity Patched object entity
     *
     * @throws \Exception If patch fails
     *
     * @spec openspec/specs/flow-object-write-node/spec.md
     */
    public function patchObject(ObjectPatch $patch, bool $_rbac=true, bool $_multitenancy=true, ?AccessScope $scope=null): ObjectEntity;

    /**
     * Delete an object, optionally scoped to a (register, schema) magic table.
     *
     * When BOTH `$register` and `$schema` are supplied, the deletion is scoped to
     * exactly one magic table (`oc_openregister_table_{registerId}_{schemaId}`):
     * the lookup uses `MagicMapper::find($identifier, $register, $schema, includeDeleted: true)`
     * which targets a single table and throws `DoesNotExistException` if the
     * UUID is not present in that scope. A UUID that lives in a DIFFERENT
     * `(register, schema)` magic table MUST NOT be touched. See #1638.
     *
     * When EITHER `$register` or `$schema` is null, the legacy unscoped
     * cross-table lookup (`findAcrossAllSources`) is used — preserves backward
     * compatibility for the dozens of callers passing only `$uuid`. The
     * unscoped form is soft-deprecated: prefer the scoped signature for new
     * call sites so the storage layer can refuse cross-scope deletes by
     * construction.
     *
     * @param ObjectDeletion $deletion        The UUID of the object to delete; the optional register and
     *                                        schema scope (object, ID, UUID, or slug; when both are set
     *                                        the lookup targets exactly that magic table); the explicit
     *                                        acting user for the RBAC `delete` check (null resolves the
     *                                        subject from `IUserSession`, today's behaviour for every
     *                                        HTTP caller; a sessionless caller such as a flow run, cron
     *                                        or import pipeline MUST set one, because anonymous is
     *                                        default-deny); and `permanent`, which destroys the row
     *                                        rather than tombstoning it. Soft delete stays the default;
     *                                        reserve `permanent` for rows that are a CLAIM rather than a
     *                                        record, see `DeleteObject::deleteObject()` and
     *                                        openregister#2459.
     * @param bool           $_rbac           Whether to apply RBAC checks (default: true). Deprecated: pass $scope.
     * @param bool           $_multitenancy   Whether to apply multitenancy filtering (default: true). Deprecated: pass $scope.
     * @param bool           $_retentionSweep Internal flag set by ArchivalRetentionTask
     *                                        to bypass the archival-immutability gate.
     *                                        Reachable only via PHP DI; no HTTP surface
     *                                        exposes it. Defaults to false.
     * @param AccessScope|null $scope           Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return bool Whether the deletion was successful
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException If the register and schema are both supplied
     *                                                    and the UUID is not present in that scope (even
     *                                                    if it exists in another magic table).
     * @throws \Exception If user does not have delete permission.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     * @spec openspec/specs/flow-object-write-node/spec.md
     */
    public function deleteObject(
        ObjectDeletion $deletion,
        bool $_rbac=true,
        bool $_multitenancy=true,
        bool $_retentionSweep=false,
        ?AccessScope $scope=null
    ): bool;

}//end interface
