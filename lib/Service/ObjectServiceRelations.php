<?php

/**
 * Object relations on ObjectService
 *
 * Uses and used-by lookups and migration id readers, moved out of ObjectService unchanged.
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

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\RelationLookup;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCP\AppFramework\Db\DoesNotExistException as OcpDoesNotExistException;

/**
 * Object relations on ObjectService.
 */
trait ObjectServiceRelations
{

    /**
     * The read-only violations that no read-only stamp permits for this object.
     *
     * @param array       $violations The violations, one row per property.
     * @param string|null $uuid       The object identifier, null on a create.
     *
     * @return array The violations left, reindexed.
     */
    private function withoutStampedFields(array $violations, ?string $uuid): array
    {
        return array_values(
            array_filter(
                $violations,
                static fn (array $row): bool => (new ReadOnlyStamp())->permits(uuid: $uuid, property: (string)($row['property'] ?? '')) === false
            )
        );
    }//end withoutStampedFields()

    /**
     * Resolve a register and a schema for a raw operation without touching the service context.
     *
     * The register is the boundary: the schema is resolved among the schemas the
     * register carries, never instance-wide, exactly as setRegister()/setSchema()
     * do. Unlike those setters nothing is stored on `$this`, so a raw write from
     * a background job cannot leak a register or a pending schema ref into the
     * next caller's chain.
     *
     * @param Register|string|int $register The register entity, id, uuid or slug.
     * @param Schema|string|int   $schema   The schema entity, id, uuid or slug.
     *
     * @return array{0: Register, 1: Schema} The resolved pair.
     *
     * @throws OcpDoesNotExistException     When the register does not exist.
     * @throws SchemaNotInRegisterException When the register does not carry the schema.
     *
     * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
     */
    private function resolveRawTarget(Register|string|int $register, Schema|string|int $schema): array
    {
        if (($register instanceof Register) === false) {
            $register = $this->registerMapper->find(id: $register, _rbac: false, _multitenancy: false);
        }

        if (($schema instanceof Schema) === false) {
            $schema = $this->scopedSchemaResolver->resolveSchemaWithin(register: $register, schemaRef: $schema);
        }

        return [$register, $schema];
    }//end resolveRawTarget()

    /**
     * The requested source objects the caller may read and update.
     *
     * @param RegisterSchema $table     The source register and schema.
     * @param array          $objectIds The requested object uuids.
     *
     * @return array<int, string> The uuids that may be migrated.
     */
    private function migratableObjectIds(RegisterSchema $table, array $objectIds): array
    {
        $permitted = [];
        foreach ($this->objectMapper->findMultiple($this->readableObjectIds(table: $table, objectIds: $objectIds)) as $object) {
            if ($this->mayUpdateObject(schema: $table->schema, object: $object) === true) {
                $permitted[] = (string) $object->getUuid();
            }
        }

        return $permitted;
    }//end migratableObjectIds()

    /**
     * The requested source objects the caller may read.
     *
     * @param RegisterSchema $table     The source register and schema.
     * @param array          $objectIds The requested object uuids.
     *
     * @return array The readable uuids, as the object mapper returns them.
     */
    private function readableObjectIds(RegisterSchema $table, array $objectIds): array
    {
        return $this->objectMapper->filterReadableUuids(
            registerId: (int) $table->register->getId(),
            schemaId: (int) $table->schema->getId(),
            uuids: array_values(array_map('strval', $objectIds))
        );
    }//end readableObjectIds()

    /**
     * Add requested objects that were not migrated to a migration report as not found.
     *
     * @param array              $report    The migration report.
     * @param array<int, string> $objectIds The ids to report.
     *
     * @return array The report.
     */
    private function reportUnmigratedAsNotFound(array $report, array $objectIds): array
    {
        foreach ($objectIds as $objectId) {
            $report = $this->reportObjectNotFound(report: $report, objectId: $objectId);
        }

        $warning = 'Some objects failed to migrate. Check details for specific errors.';
        if ($objectIds !== [] && in_array($warning, ($report['warnings'] ?? []), true) === false) {
            $report['warnings'][] = $warning;
        }

        return $report;
    }//end reportUnmigratedAsNotFound()

    /**
     * Get objects that this object uses (outgoing relations)
     *
     * @param string $objectId      Object ID or UUID
     * @param array  $query         Search query parameters
     * @param bool   $_rbac         Apply RBAC filters
     * @param bool   $_multitenancy Apply multitenancy filters
     *
     * @return array Results with object entities and pagination info.
     *
     * @throws \Exception If retrieval fails.
     *
     * @spec exclude One-line delegation to RelationHandler::getUses(); outgoing-relation behavior owned by nextcloud-entity-relations.
     */
    #[\Override]
    public function getObjectUses(
        string $objectId,
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array {
        $lookup = (new RelationLookup(objectId: $objectId, query: $query))
            ->filteredBy(rbac: $_rbac, multitenancy: $_multitenancy)
            ->pinnedTo(registerId: $this->currentRegister?->getId(), schemaId: $this->currentSchema?->getId());
        return $this->read->relationHandler->getUses(lookup: $lookup);
    }//end getObjectUses()

    /**
     * Get objects that use this object (incoming relations)
     *
     * @param string $objectId      Object ID or UUID
     * @param array  $query         Search query parameters
     * @param bool   $_rbac         Apply RBAC filters
     * @param bool   $_multitenancy Apply multitenancy filters
     *
     * @return array Paginated results with referencing objects
     *
     * @throws \Exception If retrieval fails
     *
     * @spec exclude One-line delegation to RelationHandler::getUsedBy(); incoming-relation behavior owned by nextcloud-entity-relations.
     */
    #[\Override]
    public function getObjectUsedBy(
        string $objectId,
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array {
        $lookup = (new RelationLookup(objectId: $objectId, query: $query))
            ->filteredBy(rbac: $_rbac, multitenancy: $_multitenancy)
            ->pinnedTo(registerId: $this->currentRegister?->getId(), schemaId: $this->currentSchema?->getId());
        return $this->read->relationHandler->getUsedBy(lookup: $lookup);
    }//end getObjectUsedBy()
}//end trait
