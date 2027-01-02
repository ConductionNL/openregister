<?php

/**
 * Object patches on ObjectService
 *
 * Update and patch paths, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Contract\ObjectPatch as PublishedObjectPatch;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\PatchDataMerge;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;

/**
 * Object patches on ObjectService.
 */
trait ObjectServicePatches
{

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
     * @param bool   $_rbac         Apply RBAC checks; passed to the save as saveObject() takes it
     * @param bool   $_multitenancy Apply multitenancy filtering; passed to the save as saveObject() takes it
     *
     * @return ObjectEntity Replaced object entity
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException If no object answers to the identifier
     * @throws \Exception If update fails
     *
     * @see self::patchObject() for the merging counterpart.
     *
     * @spec exclude Facade delegating to saveObject() with id; update behavior owned by object-interactions / object-lifecycle.
     */
    #[\Override]
    public function updateObject(
        string $objectId,
        array $data,
        bool $_rbac=true,
        bool $_multitenancy=true
    ): ObjectEntity {
        // The save is addressed at the stored row's own register and schema, so it
        // neither inherits the service's last context nor turns into a create elsewhere.
        $stored = $this->objectMapper->find(identifier: $objectId, _rbac: $_rbac, _multitenancy: $_multitenancy);

        $data['id'] = ($stored->getUuid() ?? $objectId);
        return $this->saveObject(
            object: $data,
            options: self::storedRowSaveOptions(stored: $stored),
            _rbac: $_rbac,
            _multitenancy: $_multitenancy
        );
    }//end updateObject()

    /**
     * Save options addressed at a stored row's own register and schema.
     *
     * @param ObjectEntity $stored The stored row.
     *
     * @return ObjectSaveOptions The options.
     *
     * @spec exclude Private step of updateObject(); update behavior owned by object-interactions / object-lifecycle.
     */
    private static function storedRowSaveOptions(ObjectEntity $stored): ObjectSaveOptions
    {
        return new ObjectSaveOptions(
            target: new ObjectFindTarget(register: $stored->getRegister(), schema: $stored->getSchema())
        );
    }//end storedRowSaveOptions()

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
     * @param PublishedObjectPatch $patch         The object id, uuid or slug, the partial data to merge, the
     *                                            optional register and schema scope, and the explicit acting
     *                                            user forwarded to `saveObject()`. Non-HTTP callers (cron, flow
     *                                            runs, import pipelines) MUST set one to avoid the default-deny
     *                                            fall-through.
     * @param bool                 $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool                 $_multitenancy Whether to apply multitenancy filtering (default: true).
     *
     * @return ObjectEntity Patched object entity
     *
     * @throws \Exception If patch fails
     *
     * @spec openspec/specs/flow-object-write-node/spec.md
     */
    #[\Override]
    public function patchObject(PublishedObjectPatch $patch, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity
    {
        $access = new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy);
        return $this->preservingScope(operation: fn (): ObjectEntity => $this->patchWithinScope(patch: $patch, access: $access));
    }//end patchObject()

    /**
     * Apply one patch in the scope patchObject() keeps: resolve the target, merge the change and save it.
     *
     * A PATCH SCOPES ITSELF; IT DOES NOT SCOPE THE NEXT CALLER. The saveObject() it delegates
     * to restores too, so without preservingScope() the only context left behind would be the
     * one this patch set itself. See restoreScopeContext().
     *
     * @param PublishedObjectPatch $patch  The object, the change, where to find it and who acts.
     * @param AccessFlags          $access The caller's RBAC and multitenancy flags.
     *
     * @return ObjectEntity The saved object.
     *
     * @throws \Exception If the object is not found or the save fails.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function patchWithinScope(PublishedObjectPatch $patch, AccessFlags $access): ObjectEntity
    {
        // Resolve the caller's scope onto the service context first, so the
        // lookup below and the save that follows both see the same one.
        $this->setContextFromParameters(register: $patch->target->register, schema: $patch->target->schema);

        $existing = $this->findPatchTarget(patch: $patch, access: $access);

        // Address the save at the object we actually resolved, not at whatever
        // form of the identifier the caller happened to hold.
        $merged       = $this->patchedBody(existing: $existing, data: $patch->data);
        $merged['id'] = ($existing->getUuid() ?? $patch->objectId);

        return $this->saveObject(
            object: $merged,
            options: new ObjectSaveOptions(target: $patch->target, actor: new SaveActor(currentUser: $patch->currentUser)),
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );
    }//end patchWithinScope()

    /**
     * Finds the stored object a patch applies to.
     *
     * A scoped lookup when both halves of the scope are known: that targets exactly one
     * magic table. Otherwise the legacy cross-table resolve, which every existing caller
     * relies on. The identifier is passed through unchanged: casting a uuid to int
     * resolves to an unrelated row.
     *
     * The lookup runs under the caller's own RBAC and multitenancy flags, the same ones
     * the save gets: a system caller (`_rbac: false`) must find a row its acting user
     * may not read, or the patch 404s before the save is ever asked.
     *
     * @param PublishedObjectPatch $patch  The identifier the caller holds and the register and schema the call names.
     * @param AccessFlags          $access The caller's RBAC and multitenancy flags.
     *
     * @return ObjectEntity The stored object.
     *
     * @spec exclude Private step of patchObject(); the rights are checked by the saveObject() it ends in.
     */
    private function findPatchTarget(PublishedObjectPatch $patch, AccessFlags $access): ObjectEntity
    {
        [$scopedRegister, $scopedSchema] = $this->patchLookupScope(patch: $patch);

        return $this->objectMapper->find(
            identifier: $patch->objectId,
            register: $scopedRegister,
            schema: $scopedSchema,
            _rbac: $access->rbac,
            _multitenancy: $access->multitenancy
        );
    }//end findPatchTarget()

    /**
     * The register and schema a patch lookup is scoped to: the current ones when the
     * call names both, else none.
     *
     * @param PublishedObjectPatch $patch The register and schema the call names.
     *
     * @return array{0: mixed, 1: mixed} The register and schema, or two nulls.
     *
     * @spec exclude Private step of patchObject(); the rights are checked by the saveObject() it ends in.
     */
    private function patchLookupScope(PublishedObjectPatch $patch): array
    {
        if ($patch->target->register !== null && $patch->target->schema !== null) {
            return [$this->currentRegister, $this->currentSchema];
        }

        return [null, null];
    }//end patchLookupScope()

    /**
     * Merges a patch over the stored data and re-encodes what the read decoded.
     *
     * A `type: string` property whose stored value looks like JSON comes back from
     * getObject() as an ARRAY (SchemaTypeConverter::convertString), and feeding that array
     * back in makes validation refuse a patch that never mentioned the property. Only keys
     * the caller did NOT supply are restored: a value the caller sent is theirs, and the
     * write has to judge it as sent.
     *
     * @param ObjectEntity $existing The stored object.
     * @param array        $data     The fields the caller supplied.
     *
     * @phpstan-param array<string, mixed> $data
     * @psalm-param   array<string, mixed> $data
     *
     * @return array The body to save.
     *
     * @phpstan-return array<string, mixed>
     * @psalm-return   array<string, mixed>
     *
     * @spec exclude Private step of patchObject(); merge behaviour owned by PatchDataMerge.
     */
    private function patchedBody(ObjectEntity $existing, array $data): array
    {
        $merged = (new PatchDataMerge())->merge(stored: (array) $existing->getObject(), patch: $data);

        $restorer = $this->stringTypeRestorer(existing: $existing);
        if ($restorer === null) {
            return $merged;
        }

        return $restorer['converter']->restoreStringTypedValues(
            data: $merged,
            properties: array_diff_key(($restorer['schema']->getProperties() ?? []), $data)
        );
    }//end patchedBody()

    /**
     * The schema and converter that restore string-typed values, when both can be had.
     *
     * `SchemaTypeConverter::restoreStringTypedValues()` owns the rule. All this does is
     * find the schema whose property declarations say which keys are string-typed.
     *
     * The schema lookup runs with RBAC and multitenancy off: it reads type declarations
     * to persist an object correctly, not data on the caller's behalf, and `saveObject()`
     * still applies every check to the write itself. Leaving them on would make the repair
     * depend on the caller's schema permissions, so the defect would come back for exactly
     * the callers least able to diagnose it.
     *
     * If the schema or the converter cannot be resolved the data stays unchanged, which
     * leaves the pre-existing loud validation refusal in place. That is the intended
     * failure direction: never swallow, never silently rewrite. A container may also answer
     * with something other than a converter, or with nothing at all; calling a method on
     * null would turn a patch into a fatal.
     *
     * @param ObjectEntity $existing The object as it was read.
     *
     * @return array{schema: Schema, converter: SchemaTypeConverter}|null The pair, or null.
     *
     * @spec openspec/specs/schema-driven-read-coercion/spec.md
     */
    private function stringTypeRestorer(ObjectEntity $existing): ?array
    {
        $schemaId = $existing->getSchema();
        if ($schemaId === null) {
            return null;
        }

        $pair = $this->loadStringRestorerPair(schemaId: $schemaId);
        if ($pair === null || ($pair['converter'] instanceof SchemaTypeConverter) === false) {
            return null;
        }

        return $pair;
    }//end stringTypeRestorer()

    /**
     * Load an object's schema and the container's type converter, logging a failure.
     *
     * @param int|string $schemaId The object's schema id.
     *
     * @return array{schema: Schema, converter: mixed}|null The schema and what the container returned, or null.
     *
     * @spec openspec/specs/schema-driven-read-coercion/spec.md
     */
    private function loadStringRestorerPair(int | string $schemaId): ?array
    {
        try {
            return [
                'schema'    => $this->schemaMapper->find($schemaId, _rbac: false, _multitenancy: false),
                'converter' => $this->container->get(SchemaTypeConverter::class),
            ];
        } catch (\Throwable $restoreError) {
            $this->logStringRestoreFailure(schemaId: $schemaId, error: $restoreError);
            return null;
        }
    }//end loadStringRestorerPair()
}//end trait
