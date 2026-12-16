<?php

/**
 * StorageMigrationStatusInterface: where the objects of a register and schema are stored.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Resolve a register and schema and read where their objects are stored.
 */
interface StorageMigrationStatusInterface {

	/**
	 * Resolve register and schema from IDs or slugs, with the register as the boundary.
	 *
	 * The two used to be resolved INDEPENDENTLY — the schema by a global
	 * `SchemaMapper::find()` that matches `LOWER(slug)` across every register and
	 * every app on the instance. `GET /api/migration/status/{register}/{schema}`
	 * then reported the storage status of whichever same-slug schema the tie-break
	 * ordered first, and `MigrateStorageCommand` would have migrated it. A status
	 * or a migration aimed at the wrong table is worse than an error.
	 *
	 * @param string|int $registerId Register ID, uuid, or slug — the boundary.
	 * @param string|int $schemaId   Schema ID, uuid, or slug, resolved within that register.
	 *
	 * @return array{register: Register, schema: Schema}
	 *
	 * @throws \OCA\OpenRegister\Exception\RegisterNotFoundException If the register does not resolve.
	 * @throws \OCA\OpenRegister\Exception\SchemaNotInRegisterException If the register does not carry the schema.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function resolveRegisterAndSchema(string|int $registerId, string|int $schemaId): array;

	/**
	 * Get storage status for a register/schema combination.
	 *
	 * Returns only magic table information since blob storage has been removed.
	 *
	 * @param Register $register The register.
	 * @param Schema $schema The schema.
	 *
	 * @return array Storage status with magic table counts.
	 *
	 * @spec exclude Reporting shim: assembles register/schema/magic-table-count read into a response array; no business rule.
	 */
	public function getStorageStatus(Register $register, Schema $schema): array;
}//end interface
