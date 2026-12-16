<?php

/**
 * SchemaTableDeletionInterface: one role of SchemaTeardownInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\TableDeletionOptions;

/**
 * Empty object tables: drop a schema's emptied tables, or delete every object of one table or of one register.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\SchemaTeardownInterface}, which extends it.
 */
interface SchemaTableDeletionInterface {

	/**
	 * Drop the schema's magic tables, but only when they hold no rows at all.
	 *
	 * Never throws: a failed reclaim of an empty table must not fail the delete that
	 * already succeeded.
	 *
	 * @param Schema $schema The schema whose tables should be reclaimed.
	 *
	 * @return bool True when no magic table for this schema remains.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function dropEmptyTablesForSchema(Schema $schema): bool;

	/**
	 * Delete every object of one register and schema, in one transaction; an archival schema is refused.
	 *
	 * @param RegisterSchemaRef    $table   The register id and the schema id.
	 * @param TableDeletionOptions $options Hard or soft, and the audit trigger (the bulk delete trigger when unset).
	 *
	 * @throws \OCA\OpenRegister\Exception\ArchivalImmutableException If the schema declares `x-openregister-archival`.
	 * @throws \Throwable If the register or schema cannot be resolved, or deletion fails.
	 *
	 * @return array{deleted_count: int, deleted_uuids: array<int, string>, schema_id: int} The deletion result.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function deleteObjectsBySchema(RegisterSchemaRef $table, TableDeletionOptions $options = new TableDeletionOptions()): array;

	/**
	 * Delete every object of every schema a register lists, in one transaction; any archival schema refuses the whole request.
	 *
	 * @param Register             $register The register whose objects are deleted.
	 * @param TableDeletionOptions $options  Hard or soft, and the audit trigger (the bulk register delete trigger when unset).
	 *
	 * @throws \OCA\OpenRegister\Exception\ArchivalImmutableException If any schema of the register is archival (nothing is deleted).
	 * @throws \Throwable If a delete fails (everything is rolled back).
	 *
	 * @return array{deleted_count: int, deleted_uuids: array<int, string>, register_id: int} The deletion result.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-schema-wide-object-deletion-is-refused-on-an-archival-schema
	 */
	public function deleteObjectsByRegister(Register $register, TableDeletionOptions $options = new TableDeletionOptions()): array;
}//end interface
