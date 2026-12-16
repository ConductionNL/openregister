<?php

/**
 * ObjectValidationInterface: Validates the objects of a schema or a table, and migrates objects between schemas.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * Validates the objects of a schema or a table, and migrates objects between schemas.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface ObjectValidationInterface
{

    /**
     * Validate objects by schema using ValidationHandler (for testing - does not save).
     *
     * @param int $schemaId Schema ID
     *
     * @return array Validation result with valid and invalid objects
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    public function validateObjectsBySchema(int $schemaId): array;

    /**
     * Validate and save one page of a register and schema's objects, updating metadata like _name.
     *
     * This is useful for bulk updating object metadata after schema changes or imports.
     * An unbounded query processes every object.
     *
     * @param RegisterSchemaRef $table The register and schema ids
     * @param ListQuery         $query The page: its limit (or unbounded) and offset
     *
     * @return array{processed: int, updated: int, failed: int, total: int, errors: array} Validation statistics
     *
     * @spec exclude Delegation to ValidationHandler::validateAndSaveObjectsBySchema() with a saveObject callback; handler owns the loop.
     */
    public function validateAndSaveTable(RegisterSchemaRef $table, ListQuery $query): array;

    /**
     * Migrate objects between registers and/or schemas
     *
     * This method migrates multiple objects from one register/schema combination
     * to another register/schema combination with property mapping.
     *
     * @param ObjectMigration $migration Which objects move, from where to where, and the target-to-source property mapping.
     *
     * The caller needs create permission on the target schema. Only the source
     * objects the caller may read (RBAC and multitenancy of the source table) and
     * update are moved; any other requested id is reported as not found.
     *
     * @return array Migration report with success status, statistics, details, warnings, and errors.
     *
     * @throws \OCP\AppFramework\Db\DoesNotExistException If register or schema not found.
     * @throws \InvalidArgumentException If invalid parameters provided.
     * @throws NotAuthorizedException If the caller may not create objects in the target schema.
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function migrate(ObjectMigration $migration): array;

}//end interface
