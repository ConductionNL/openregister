<?php
/**
 * RegisterSchemaListInterface: the list of schemas a Register holds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The schemas a register holds: read, replace, add one and ask for one. One role of RegisterInterface,
 * which extends it, implemented by \OCA\OpenRegister\Db\Register.
 */
interface RegisterSchemaListInterface {

	/**
	 * Get the schemas data
	 *
	 * @return array The schemas data or empty array if null
	 */
	public function getSchemas(): array;

	/**
	 * Set the schemas data
	 *
	 * @param array|string $schemas Array of schema IDs or JSON string
	 *
	 * @return static Returns self for method chaining
	 */
	public function setSchemas($schemas): static;

	/**
	 * Record that a schema belongs to this register.
	 *
	 * The `schemas` list is a BOUNDARY since register-scoped slug resolution
	 * landed: a slug it does not carry is refused with
	 * {@see \OCA\OpenRegister\Exception\SchemaNotInRegisterException}. A boundary
	 * that nothing maintains is worse than none — a write addressed by numeric id
	 * lands while the matching slug read 404s.
	 *
	 * Additive and idempotent. Existing entries are preserved VERBATIM: a
	 * normalising rewrite would silently drop a non-numeric legacy entry, and that
	 * is data loss rather than cleanup. Repair of an existing list belongs to
	 * `occ openregister:registers:relink-schemas`.
	 *
	 * Mutates the entity only; the caller persists it, so the register's own RBAC
	 * and cross-tenant checks stay on the mapper where they already are.
	 *
	 * @param int $schemaId The schema id to record.
	 *
	 * @return bool True when the list gained the id, false when it already had it.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function addSchemaId(int $schemaId): bool;

	/**
	 * Whether the register's `schemas` list holds the schema id.
	 *
	 * Only the list's values are ids; its positions are not matched.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return bool True when the list holds the id.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md
	 */
	public function listsSchema(int $schemaId): bool;
}//end interface
