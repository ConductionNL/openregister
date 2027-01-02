<?php

/**
 * Delete permissions on ObjectService
 *
 * Delete permission checks and refusals, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use Exception;
use RuntimeException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectDeleteRequest;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;

/**
 * Delete permissions on ObjectService.
 */
trait ObjectServiceDeleteRules
{

    /**
     * Whether a delete with these flags is bound by the caller's organisation.
     *
     * An organisation context binds it whatever the flags say, as for a save.
     *
     * @param bool $rbac         The caller's RBAC flag.
     * @param bool $multitenancy The caller's multitenancy flag.
     *
     * @return bool
     */
    private function deleteAnswersToOrganisation(bool $rbac, bool $multitenancy): bool
    {
        return $rbac === true || (new OrganisationContext())->multitenancy(requested: $multitenancy) === true;
    }//end deleteAnswersToOrganisation()

    /**
     * Put a delete without a full scope on the row it found, and ask the share question of that row.
     *
     * Such a call looks across every table, so the register and schema on the service may
     * be none, partial or left over from an earlier call: only the row says what is deleted.
     *
     * @param ObjectDeleteRequest $request The delete call.
     * @param ObjectEntity        $row     The row the lookup found.
     *
     * @return void
     *
     * @throws SharedMasterDataWriteException When the caller's organisation only consumes the row's register or schema.
     * @throws RuntimeException When the row's schema cannot be resolved, so no right can be asked of it.
     *
     * @spec openspec/specs/saas-multi-tenant/spec.md
     */
    private function scopeUnscopedDeleteToRow(ObjectDeleteRequest $request, ObjectEntity $row): void
    {
        $schemaId = $row->getSchema();
        if ($request->scoped === true || is_numeric($schemaId) === false) {
            return;
        }

        $this->switchToRowSchema(schemaId: $schemaId);
        if ($this->deleteAnswersToOrganisation(rbac: $request->rbac, multitenancy: $request->multitenancy) === true) {
            $this->rejectSharedMasterDataDelete(registerId: $this->rowRegisterId(row: $row), schemaId: (int) $schemaId);
        }
    }//end scopeUnscopedDeleteToRow()

    /**
     * Make the row's schema the current one when it is another.
     *
     * @param string|int $schemaId The row's numeric schema id.
     *
     * @throws RuntimeException When the row's schema cannot be resolved.
     *
     * @return void
     */
    private function switchToRowSchema(string|int $schemaId): void
    {
        if ((int) $this->currentSchema->getId() === (int) $schemaId) {
            return;
        }

        $schemaCache = [];
        $this->currentSchema = $this->loadRowSchema(schemaId: $schemaId, schemaCache: $schemaCache);
        if ($this->currentSchema === null) {
            throw new RuntimeException('The schema of the object to delete could not be resolved.');
        }
    }//end switchToRowSchema()

    /**
     * Ask the permission handler whether the acting user may delete this row.
     *
     * @param ObjectDeleteRequest $request The delete request; its acting user and RBAC flag apply.
     * @param ObjectEntity        $row     The stored row.
     *
     * @return void
     */
    private function checkDeletePermission(ObjectDeleteRequest $request, ObjectEntity $row): void
    {
        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'delete',
            options: new PermissionCheckOptions(
                userId: $request->actingUserId(),
                objectOwner: $row->getOwner(),
                object: $row
            ),
            _rbac: $request->rbac
        );
    }//end checkDeletePermission()

    /**
     * Check the schema's delete right, without an owner, after an unscoped lookup missed.
     *
     * @param ObjectDeleteRequest $request The delete call.
     *
     * @return void
     *
     * @throws \Exception When the acting user may not delete.
     */
    private function assertMayDeleteFromSchema(ObjectDeleteRequest $request): void
    {
        if ($this->currentSchema === null) {
            return;
        }

        $this->permissionHandler->checkPermission(
            schema: $this->currentSchema,
            action: 'delete',
            options: new PermissionCheckOptions(userId: $request->actingUserId(), register: $this->currentRegisterId()),
            _rbac: $request->rbac
        );
    }//end assertMayDeleteFromSchema()

    /**
     * Refuse a delete on an object-source schema the caller may not delete on.
     *
     * @param Schema              $schema  The object-source schema.
     * @param ObjectDeleteRequest $request The delete request.
     *
     * @return void
     *
     * @throws \Exception If the caller may not delete on this schema.
     *
     * @spec exclude Refactoring: split out of deleteFromObjectSource() for unit size, no behaviour change.
     */
    private function checkSourceDeletePermission(Schema $schema, ObjectDeleteRequest $request): void
    {
        $this->permissionHandler->checkPermission(
            schema: $schema,
            action: 'delete',
            options: new PermissionCheckOptions(userId: $request->actingUserId(), register: $this->currentRegisterId()),
            _rbac: $request->rbac
        );
    }//end checkSourceDeletePermission()

    /**
     * Add one requested object that was not migrated to a migration report as not found.
     *
     * @param array  $report   The migration report.
     * @param string $objectId The id to report.
     *
     * @return array The report.
     */
    private function reportObjectNotFound(array $report, string $objectId): array
    {
        $report['details'][] = [
            'objectId'    => $objectId,
            'objectTitle' => null,
            'success'     => false,
            'error'       => "Object with ID {$objectId} not found",
        ];
        $report['statistics']['objectsFailed'] = (($report['statistics']['objectsFailed'] ?? 0) + 1);
        $report['errors'][] = "Failed to migrate object {$objectId}: Object not found";

        return $report;
    }//end reportObjectNotFound()

    /**
     * Refuses a row of shared master data this caller's organisation does not own.
     *
     * @param array $scope The row, its schema and its register.
     * @param array $run   The run the delete steps share.
     *
     * @return array|null The refusal, or null.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function sharedDataDeleteRefusal(array $scope, array $run): ?array
    {
        if ($this->deleteAnswersToOrganisation(rbac: $run['_rbac'], multitenancy: $run['_multitenancy']) === false) {
            return null;
        }

        try {
            $this->rejectSharedMasterDataDelete(
                registerId: ($this->rowRegisterId(row: $scope['row']) ?? $scope['register']?->getId()),
                schemaId: $scope['gateSchema']->getId()
            );
        } catch (SharedMasterDataWriteException $sharedRefusal) {
            return ['error' => 'OBJECT_NOT_PERMITTED', 'message' => $sharedRefusal->getMessage()];
        }

        return null;
    }//end sharedDataDeleteRefusal()

    /**
     * Refuses a row the archival rules keep, unless it is a draft.
     *
     * @param array $scope The row, its schema and whether it is a draft.
     *
     * @return array|null The refusal, or null.
     *
     * @spec exclude Private step of deleteObjects(); the delete rules live in the units it calls.
     */
    private function archivalDeleteRefusal(array $scope): ?array
    {
        if ($scope['draft'] === true) {
            return null;
        }

        try {
            $this->rejectIfArchivalImmutable(schema: $scope['gateSchema'], retentionSweep: false);
        } catch (ArchivalImmutableException $archivalRefusal) {
            return $archivalRefusal->toResponseBody();
        }

        return null;
    }//end archivalDeleteRefusal()

    /**
     * Log a candidate row whose schema could not be resolved.
     *
     * @param int        $schemaKey The schema id.
     * @param \Throwable $error     Why the lookup failed.
     *
     * @return void
     *
     * @spec openspec/specs/archival-annotation-vocabulary/spec.md
     */
    private function logUnresolvedRowSchema(int $schemaKey, \Throwable $error): void
    {
        $this->logger->warning(
            message: '[ObjectService] Bulk delete could not resolve the schema of a candidate row',
            context: [
                'schemaId' => $schemaKey,
                'error'    => $error->getMessage(),
            ]
        );
    }//end logUnresolvedRowSchema()

    /**
     * Soft-delete all objects of one register and schema.
     *
     * @param RegisterSchemaRef $table The register and schema ids whose objects are deleted.
     *
     * @return (int|string[])[]
     *
     * @throws \Exception If the deletion operation fails
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    #[\Override]
    public function deleteObjectsOfTable(RegisterSchemaRef $table): array
    {
        return $this->deleteTableObjects(table: $table, hardDelete: false);
    }//end deleteObjectsOfTable()

    /**
     * Hard-delete (remove) all objects of one register and schema.
     *
     * @param RegisterSchemaRef $table The register and schema ids whose objects are deleted.
     *
     * @return (int|string[])[]
     *
     * @throws \Exception If the deletion operation fails
     *
     * @phpstan-return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @psalm-return array{deleted_count: int<min, max>, deleted_uuids: array<int, string>, schema_id: int}
     *
     * @spec openspec/specs/runtime-schema-api/spec.md
     */
    #[\Override]
    public function hardDeleteObjectsOfTable(RegisterSchemaRef $table): array
    {
        return $this->deleteTableObjects(table: $table, hardDelete: true);
    }//end hardDeleteObjectsOfTable()
}//end trait
