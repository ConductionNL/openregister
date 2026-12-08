<?php

/**
 * Core port: resolve a register, and a schema within the register that carries it.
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
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;

/**
 * What a caller outside Core asks of schema lookup (core.md section 3.2).
 *
 * Implemented by Service/RegisterScopedSchemaResolver. Service/RegisterScopedSchemaResolverInterface
 * extends this port, so its existing readers resolve unchanged.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SchemaLookupInterface {

	/**
	 * Resolve a register reference (id, uuid or slug) without falling back.
	 *
	 * @param int|string $registerRef The register id, uuid, or slug.
	 *
	 * @return Register The resolved register.
	 *
	 * @throws RegisterNotFoundException When the named register does not resolve.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function resolveRegister(int|string $registerRef): Register;

	/**
	 * Resolve a schema identifier among the schemas an already-resolved register carries.
	 *
	 * @param Register   $register  The register that bounds the resolution.
	 * @param int|string $schemaRef The schema id, uuid, or slug.
	 *
	 * @return Schema The schema, resolved among the register's carried schemas.
	 *
	 * @throws SchemaNotInRegisterException When the register does not carry the identifier.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function resolveSchemaWithin(Register $register, int|string $schemaRef): Schema;

	/**
	 * Resolve a register and then a schema within it.
	 *
	 * @param int|string $registerRef The register id, uuid, or slug.
	 * @param int|string $schemaRef   The schema id, uuid, or slug.
	 *
	 * @return array{register: Register, schema: Schema} The resolved pair.
	 *
	 * @throws RegisterNotFoundException    When the named register does not resolve.
	 * @throws SchemaNotInRegisterException When the register does not carry the schema.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function resolvePair(int|string $registerRef, int|string $schemaRef): array;

	/**
	 * Resolve a schema by its id, uuid or slug on the whole instance, with no access or tenant filter.
	 *
	 * @param int|string $schemaRef The schema id, uuid, or slug.
	 *
	 * @return Schema The schema.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no schema has the reference.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function resolveSchema(int|string $schemaRef): Schema;
}//end interface
