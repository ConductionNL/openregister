<?php

/**
 * Object deletion on ObjectService
 *
 * Delete paths and their refusals, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaTeardownInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Contract\ObjectDeletion as PublishedObjectDeletion;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftCaller;
use OCA\OpenRegister\Service\Object\DraftCallerRule;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeletionOptions;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\ObjectDeleteRequest;
use OCA\OpenRegister\Exception\ReadOnlyTypeException;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCP\IUser;
use OCA\OpenRegister\Service\Object\DraftSubject;

/**
 * Object deletion on ObjectService.
 */
trait ObjectServiceDeletes
{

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
     * cross-table lookup (`findAcross`) is used — preserves backward
     * compatibility for the dozens of callers passing only `$uuid`. The
     * unscoped form is soft-deprecated: prefer the scoped signature for new
     * call sites so the storage layer can refuse cross-scope deletes by
     * construction.
     *
     * @param PublishedObjectDeletion $deletion        The UUID of the object to delete; the optional register and
     *                                                 schema scope (object, ID, UUID, or slug; when both are set
     *                                                 the lookup targets exactly that magic table); the explicit
     *                                                 acting user for the RBAC `delete` check (null resolves the
     *                                                 subject from `IUserSession`, today's behaviour for every
     *                                                 HTTP caller; a sessionless caller such as a flow run, cron
     *                                                 or import pipeline MUST set one, because anonymous is
     *                                                 default-deny); and `permanent`, which destroys the row
     *                                                 rather than tombstoning it. Soft delete stays the default;
     *                                                 reserve `permanent` for rows that are a CLAIM rather than a
     *                                                 record, see `DeleteObject::deleteObject()` and
     *                                                 openregister#2459.
     * @param bool                    $_rbac           Whether to apply RBAC checks (default: true).
     * @param bool                    $_multitenancy   Whether to apply multitenancy filtering (default: true).
     * @param bool                    $_retentionSweep Internal flag set by ArchivalRetentionTask
     *                                                 to bypass the archival-immutability gate.
     *                                                 Reachable only via PHP DI; no HTTP surface
     *                                                 exposes it. Defaults to false.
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
    #[\Override]
    public function deleteObject(
        PublishedObjectDeletion $deletion,
        bool $_rbac=true,
        bool $_multitenancy=true,
        bool $_retentionSweep=false
    ): bool {
        $request = new ObjectDeleteRequest(
            deletion: $deletion,
            access: new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy),
            retentionSweep: $_retentionSweep
        );
        return $this->preservingScope(
            operation: fn (): bool => $this->deleteInItsScope(request: $request, deletion: $deletion)
        );
    }//end deleteObject()

    /**
     * Run one requested delete inside the caller's register and schema scope.
     *
     * @param ObjectDeleteRequest     $request  The delete request.
     * @param PublishedObjectDeletion $deletion The deletion it was built from: its target and whether it is permanent.
     *
     * @return bool Whether the deletion was successful.
     */
    private function deleteInItsScope(ObjectDeleteRequest $request, PublishedObjectDeletion $deletion): bool
    {
        $this->enterDeleteScope(register: $deletion->target->register, schema: $deletion->target->schema);
        return $this->deleteRequested(request: $request, permanent: $deletion->permanent);
    }//end deleteInItsScope()

    /**
     * The delete handler's request for a scoped delete in the current register and schema.
     *
     * @param ObjectDeleteRequest $request   The delete as the caller asked it.
     * @param bool                $permanent Whether the object is removed for good.
     * @param ObjectEntity|null $row The row this delete found, handed to the handler so it does not find it again.
     *
     * @return DeletionRequest
     */
    private function deletionRequest(ObjectDeleteRequest $request, bool $permanent, ?ObjectEntity $row=null): DeletionRequest
    {
        return new DeletionRequest(
            register: $this->currentRegister,
            schema: $this->currentSchema,
            uuid: $request->uuid,
            options: new DeletionOptions(
                scoped: $request->scoped,
                preResolved: $row,
                permanent: $permanent,
                actingUserId: $request->actingUserId(),
                reach: $request->reach
            )
        );
    }//end deletionRequest()

    /**
     * Whether the draft rule keeps an object of the current schema from a user;
     * never without a schema.
     *
     * @param ObjectEntity $object The object.
     * @param IUser|null   $user   The user, or null for none.
     *
     * @return bool True when the object is kept from the user.
     */
    private function draftKeptFrom(ObjectEntity $object, ?IUser $user): bool
    {
        if ($this->currentSchema === null) {
            return false;
        }

        return (new DraftCallerRule())->keptFromCaller(
            subject: new DraftSubject(object: $object, schema: $this->currentSchema),
            caller: $this->draftCaller(user: $user)
        ) === true;
    }//end draftKeptFrom()

    /**
     * Hand a delete on an object-source schema to the delete handler's provider dispatch.
     *
     * Delete rights on the schema are checked first, so the external source is
     * never consulted for a caller who may not delete (no enumeration oracle).
     * There is no stored owner to check against: the row lives outside
     * OpenRegister. The handler then delegates to the writable provider, or
     * refuses the delete as a read-only projection.
     *
     * @param Schema              $schema  The schema served by the object source.
     * @param ObjectDeleteRequest $request The delete: id, acting user, policy flags and scope.
     *
     * @return bool Whether the deletion was successful.
     *
     * @throws \Exception If the caller may not delete on this schema, or the source refuses.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md
     */
    private function deleteFromObjectSource(Schema $schema, ObjectDeleteRequest $request): bool
    {
        $this->checkSourceDeletePermission(schema: $schema, request: $request);

        return $this->removal->deleteHandler->deleteObject(
            request: new DeletionRequest(
                register: $this->currentRegister,
                schema: $schema,
                uuid: $request->uuid,
                options: new DeletionOptions(scoped: $request->scoped)
            ),
            _rbac: $request->rbac,
            _multitenancy: $request->multitenancy
        );
    }//end deleteFromObjectSource()

    /**
     * The register and schema in context, as the key a delete's row was found under.
     *
     * @return string The ids, or `-` for one that is not set.
     *
     * @spec exclude Performance: one lookup of the deleted object per delete (openregister#21028), no behaviour change.
     */
    private function deleteRowScope(): string
    {
        return ($this->currentRegister?->getId() ?? '-').'/'.($this->currentSchema?->getId() ?? '-');
    }//end deleteRowScope()

    /**
     * The caller as the draft rule sees them (DraftCallerRule::keptFromCaller(), the one rule of every draft guard).
     *
     * One answer for the single delete and the bulk delete: another user's
     * draft is not theirs to remove. An administrator reads every draft, so
     * is not kept from one.
     *
     * @param IUser|null $user The caller.
     *
     * @return DraftCaller Their user id, and whether they are an administrator.
     *
     * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
     * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
     *
     * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
     */
    private function draftCaller(?IUser $user): DraftCaller
    {
        return new DraftCaller(
            userId: $user?->getUID(),
            isAdmin: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user)
        );
    }//end draftCaller()

    /**
     * Refuse a delete on an archival-annotated schema.
     *
     * THE ONE PLACE THIS SERVICE DECIDES A DELETE IS NOT ALLOWED.
     *
     * `deleteObject()` and `deleteObjects()` destroy rows through different
     * routes — the single-object path resolves its own scope and calls the
     * delete handler once; the bulk loop resolves each row's scope itself and
     * calls the handler per row. Only the first one used to ask this question,
     * so `POST /api/bulk/{register}/{schema}/delete` was a third door onto the
     * destruction that `DELETE /api/objects/...` answers with a 403 and
     * `DELETE /api/deleted/{uuid}` has refused since openregister#3428. Both
     * callers now go through here, so the rule has one definition per door and
     * the doors read the same one.
     *
     * WHAT TO DO ABOUT AN UNRESOLVED SCHEMA IS THE CALLER'S DECISION, and the two
     * callers genuinely differ, so this method takes a resolved Schema and each
     * call site states its own policy. `deleteObject()` keeps skipping the gate
     * when it has no schema in scope — a bare `deleteObject($uuid)` never had
     * one and refusing those now would break every scopeless caller. The bulk
     * loop refuses instead, because it resolves each ROW's own schema: failing
     * to resolve one is not evidence the row is deletable, and falling back to
     * the route's schema would gate a cross-table row on the wrong annotation.
     *
     * @param Schema $schema         Schema the row belongs to.
     * @param bool   $retentionSweep True only for ArchivalRetentionTask, the sanctioned expiry path.
     *
     * @return void
     *
     * @throws ArchivalImmutableException When the delete is not permitted.
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors deleteObject()'s $_retentionSweep parameter.
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function rejectIfArchivalImmutable(Schema $schema, bool $retentionSweep): void
    {
        if ($retentionSweep === true) {
            return;
        }

        if ($this->schemaHasArchivalAnnotation(schema: $schema) === false) {
            return;
        }

        throw new ArchivalImmutableException(
            schemaIdentifier: ($schema->getSlug() ?? (string) $schema->getId()),
            operation: 'delete'
        );
    }//end rejectIfArchivalImmutable()

    /**
     * Refuse a write to a type whose objects are the rows of a saved view.
     *
     * @param string $operation The refused operation, for the message.
     *
     * @return void
     *
     * @throws ReadOnlyTypeException When the current schema is view-backed.
     *
     * @spec openspec/specs/saved-search-views/spec.md#requirement-req-qtype-001-a-saved-view-can-back-a-read-only-record-type
     */
    private function rejectIfViewBacked(string $operation): void
    {
        if ($this->currentSchema === null || ($this->currentSchema->getObjectSource()['provider'] ?? null) !== 'view') {
            return;
        }

        throw new ReadOnlyTypeException(
            schemaIdentifier: ($this->currentSchema->getSlug() ?? (string) $this->currentSchema->getId()),
            operation: $operation
        );
    }//end rejectIfViewBacked()

    /**
     * Hands one row to the delete handler.
     *
     * @param array $scope The row and its register and schema.
     * @param array $run   The run the delete steps share.
     *
     * @return bool Whether the handler deleted the row.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function callDeleteHandler(array $scope, array $run): bool
    {
        return $this->removal->deleteHandler->deleteObject(
            request: new DeletionRequest(
                register: $scope['register'],
                schema: $scope['schema'],
                uuid: $scope['uuid'],
                options: new DeletionOptions(preResolved: $scope['preResolved'], permanent: $scope['draft'])
            ),
            _rbac: $run['_rbac'],
            _multitenancy: $run['_multitenancy']
        ) === true;
    }//end callDeleteHandler()

    /**
     * Refuses a draft the caller may not see.
     *
     * @param array $scope The row, its schema and whether it is a draft.
     * @param array $run   The run the delete steps share.
     *
     * @return array|null The refusal, or null.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function draftDeleteRefusal(array $scope, array $run): ?array
    {
        if ($scope['draft'] === true && $run['_rbac'] === true
            && (new DraftCallerRule())->keptFromCaller(
                subject: new DraftSubject(object: $scope['row'], schema: $scope['gateSchema']),
                caller: $this->draftCaller(user: $this->caller->userSession->getUser())
            ) === true
        ) {
            return [
                'error'   => 'OBJECT_NOT_PERMITTED',
                'message' => 'Object is not visible to this user, or does not exist.',
            ];
        }

        return null;
    }//end draftDeleteRefusal()

    /**
     * Delete all objects of one register and schema through the schema teardown.
     *
     * @param RegisterSchemaRef $table      The register and schema ids whose objects are deleted.
     * @param bool              $hardDelete Remove the rows instead of marking them deleted.
     *
     * @return (int|string[])[]
     *
     * @throws \Exception If the deletion operation fails
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, schema_id: int}
     */
    private function deleteTableObjects(RegisterSchemaRef $table, bool $hardDelete): array
    {
        $schemaDeletionService = $this->container->get(SchemaTeardownInterface::class);

        return $schemaDeletionService->deleteObjectsBySchema(
            table: new RegisterSchemaRef(register: (int) $table->register, schema: (int) $table->schema),
            options: new TableDeletionOptions(hardDelete: $hardDelete, triggeredBy: SchemaTeardownInterface::TRIGGER_BULK_DELETE)
        );
    }//end deleteTableObjects()

    /**
     * Delete all objects belonging to a specific register
     *
     * Empties every magic table of every schema the register lists, in one
     * transaction, snapshotting each object to the audit trail first. Refuses the
     * whole request with ArchivalImmutableException, before touching any row, when
     * any of those schemas is archival. The work lives in SchemaDeletionService
     * (Compliance), reached through SchemaTeardownInterface and resolved lazily.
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
    #[\Override]
    public function deleteObjectsByRegister(int $registerId, bool $hardDelete=false): array
    {
        $register = $this->registerMapper->find(id: $registerId);
        $schemaDeletionService = $this->container->get(SchemaTeardownInterface::class);

        return $schemaDeletionService->deleteObjectsByRegister(
            register: $register,
            options: new TableDeletionOptions(hardDelete: $hardDelete)
        );
    }//end deleteObjectsByRegister()
}//end trait
