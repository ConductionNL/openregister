<?php

/**
 * RegisterServiceReaderInterface: reading one register and its per-schema object counts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Register;

/**
 * Find one register and count the objects per schema of a register.
 */
interface RegisterServiceReaderInterface {

	/**
	 * Find a register by ID with optional extensions
	 *
	 * Retrieves register entity by ID with optional extended data.
	 * Extensions can include related entities like schemas, objects, etc.
	 *
	 * @param int|string $id The ID of the register to find.
	 * @param array<string> $_extend Optional array of extension names to include.
	 * @param bool $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return Register The found register entity
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If register not found
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple registers found (should not happen)
	 * @throws \OCP\DB\Exception If database error occurs
	 *
	 * @spec exclude Pure pass-through to RegisterMapper::find; no business logic.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function find(int|string $id, array $_extend = [], bool $_multitenancy = true): Register;

	/**
	 * Object counts per schema for a register, read in one query over the magic tables.
	 *
	 * The registers list with stats (RegisterStatistics::schemaCounts()) calls this
	 * through the interface, so the interface has to declare it.
	 *
	 * @param int   $registerId The register id to count for.
	 * @param array $schemas    The register's schemas.
	 *
	 * @return array<int, array{total: int}> Counts by schema id.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function getSchemaObjectCounts(int $registerId, array $schemas): array;
}//end interface
