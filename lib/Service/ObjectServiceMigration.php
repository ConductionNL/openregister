<?php

/**
 * Object migration on ObjectService
 *
 * Migration steps, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCP\AppFramework\Db\DoesNotExistException as OcpDoesNotExistException;

/**
 * Object migration on ObjectService.
 */
trait ObjectServiceMigration
{

    /**
     * Migrate objects between registers and/or schemas.
     *
     * The caller needs create permission on the target schema. Only the source
     * objects the caller may read (RBAC and multitenancy of the source table) and
     * update are moved; any other requested id is reported as not found.
     *
     * @param ObjectMigration $migration Which objects move, from where to where, and how.
     *
     * @return array Migration report with success status, statistics, details, warnings, and errors.
     *
     * @throws OcpDoesNotExistException If register or schema not found.
     * @throws NotAuthorizedException If the caller may not create objects in the target schema.
     * @throws SharedMasterDataWriteException If the caller's organisation only consumes the source or target.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    #[\Override]
    public function migrate(ObjectMigration $migration): array
    {
        $source    = $this->authoriseMigration(migration: $migration);
        $permitted = $this->migratableObjectIds(table: $source, objectIds: $migration->objectIds);
        $report    = $this->removal->migrationHandler->migrateObjects(
            migration: self::narrowedMigration(migration: $migration, objectIds: $permitted)
        );

        return $this->reportUnmigratedAsNotFound(
            report: $report,
            objectIds: array_values(array_diff(array_map('strval', $migration->objectIds), $permitted))
        );
    }//end migrate()

    /**
     * The same migration, moving only the given objects.
     *
     * @param ObjectMigration   $migration The requested migration.
     * @param array<int,string> $objectIds The objects that may move.
     *
     * @return ObjectMigration The narrowed migration.
     */
    private static function narrowedMigration(ObjectMigration $migration, array $objectIds): ObjectMigration
    {
        return new ObjectMigration(
            source: $migration->source,
            target: $migration->target,
            objectIds: $objectIds,
            mapping: $migration->mapping
        );
    }//end narrowedMigration()

    /**
     * Resolve a migration's source table and refuse it unless the caller may move objects there.
     *
     * The caller needs create permission on the target schema, and neither end may be
     * shared master data the caller's organisation only consumes: a move removes rows
     * from the source and writes rows into the target.
     *
     * @param ObjectMigration $migration The migration.
     *
     * @return RegisterSchema The source register and schema.
     *
     * @throws OcpDoesNotExistException If register or schema not found.
     * @throws NotAuthorizedException If the caller may not create objects in the target schema.
     * @throws SharedMasterDataWriteException If the caller's organisation only consumes the source or target.
     */
    private function authoriseMigration(ObjectMigration $migration): RegisterSchema
    {
        [$source, $targetSchema] = $this->migrationEnds(migration: $migration);

        $this->permissionHandler->checkPermission(schema: $targetSchema, action: 'create');

        $this->rejectSharedMasterDataDelete(registerId: $source->register->getId(), schemaId: $source->schema->getId());
        $this->rejectSharedMasterDataDelete(
            registerId: $this->migrationTargetRegisterId(migration: $migration),
            schemaId: $targetSchema->getId()
        );

        return $source;
    }//end authoriseMigration()

    /**
     * A migration's source table and target schema.
     *
     * @param ObjectMigration $migration The migration.
     *
     * @return array{0: RegisterSchema, 1: Schema} The source and the target schema.
     *
     * @throws OcpDoesNotExistException If either does not resolve.
     */
    private function migrationEnds(ObjectMigration $migration): array
    {
        $source       = $this->migrationSource(ref: $migration->source);
        $targetSchema = $this->utilityHandler->normalizeEntity(
            entity: $migration->target->schema,
            type: 'schema',
            register: $migration->target->register
        );
        if ($source === null || ($targetSchema instanceof Schema) === false) {
            throw new OcpDoesNotExistException('One or more registers/schemas not found');
        }

        return [$source, $targetSchema];
    }//end migrationEnds()

    /**
     * The id of a migration's target register; null when it does not resolve.
     *
     * @param ObjectMigration $migration The migration.
     *
     * @return int|null
     */
    private function migrationTargetRegisterId(ObjectMigration $migration): ?int
    {
        $targetRegister = $this->utilityHandler->normalizeEntity(entity: $migration->target->register, type: 'register');
        if ($targetRegister instanceof Register) {
            return $targetRegister->getId();
        }

        return null;
    }//end migrationTargetRegisterId()

    /**
     * The source table of a migration, or null when its register or schema does not resolve.
     *
     * @param RegisterSchemaRef $ref The source register and schema.
     *
     * @return RegisterSchema|null The resolved table.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    private function migrationSource(RegisterSchemaRef $ref): ?RegisterSchema
    {
        $register = $this->utilityHandler->normalizeEntity(entity: $ref->register, type: 'register');
        $schema   = $this->utilityHandler->normalizeEntity(entity: $ref->schema, type: 'schema', register: $register);
        if (($register instanceof Register) === false || ($schema instanceof Schema) === false) {
            return null;
        }

        return new RegisterSchema(register: $register, schema: $schema);
    }//end migrationSource()
}//end trait
