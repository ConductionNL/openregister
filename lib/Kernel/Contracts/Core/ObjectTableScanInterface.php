<?php

/**
 * ObjectTableScanInterface: walk every object table, count and page through it.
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

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;

/**
 * The register/schema pairs that have an object table, and a count and a page of the objects
 * a search matches.
 *
 * Implemented by Db/MagicMapper through Db/MagicMapperInterface, which extends this port. A
 * caller outside Core that walks all objects (a mass validation run) depends on this port
 * instead of the mapper interface.
 */
interface ObjectTableScanInterface extends RegisterSchemaPairsInterface {

	/**
	 * Count the objects a search matches.
	 *
	 * @param array       $query          Search query
	 * @param string|null $_activeOrgUuid Organisation UUID
	 * @param bool        $_rbac          Apply RBAC
	 * @param bool        $_multitenancy  Apply multitenancy
	 * @param array|null  $ids            Specific IDs
	 * @param string|null $uses           Uses filter
	 *
	 * @return int Object count
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 */
	public function countSearchObjects(
		array $query = [], ?string $_activeOrgUuid = null, bool $_rbac = true, bool $_multitenancy = true, ?array $ids = null,
		?string $uses = null
	): int;

	/**
	 * The objects a search matches, or their count when the query asks for one.
	 *
	 * @param array       $query          Search query
	 * @param string|null $_activeOrgUuid Organisation UUID
	 * @param bool        $_rbac          Apply RBAC
	 * @param bool        $_multitenancy  Apply multitenancy
	 * @param array|null  $ids            Specific IDs
	 * @param string|null $uses           Uses filter
	 *
	 * @return array|int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 */
	public function searchObjects(
		array $query = [], ?string $_activeOrgUuid = null, bool $_rbac = true, bool $_multitenancy = true, ?array $ids = null,
		?string $uses = null
	): array|int;
}//end interface
