<?php

/**
 * OrganisationHierarchyInterface: the parent and child chains of an organisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;


/**
 * Reads and guards the parent/child hierarchy of organisations.
 *
 * A role of {@see OrganisationMapperInterface}, which extends it.
 */
interface OrganisationHierarchyInterface {

	/**
	 * Find all parent organisations recursively for a given organisation UUID
	 *
	 * Uses recursive Common Table Expression (CTE) for efficient hierarchical queries.
	 * Returns array of parent organisation UUIDs ordered from direct parent to root.
	 * Maximum depth is limited to 10 levels to prevent infinite loops.
	 *
	 * Example:
	 * - Organisation A (root)
	 * - Organisation B (parent: A)
	 * - Organisation C (parent: B)
	 *
	 * findParentChain(C) returns: [B, A]
	 *
	 * @param string $organisationUuid The starting organisation UUID
	 *
	 * @return array Array of parent organisation UUIDs ordered by level (direct parent first)
	 *
	 * @psalm-return list{0?: mixed,...}
	 */
	public function findParentChain(string $organisationUuid): array;

	/**
	 * Find all child organisations recursively for a given organisation UUID
	 *
	 * Uses recursive Common Table Expression (CTE) for efficient hierarchical queries.
	 * Returns array of all child organisation UUIDs (direct and indirect children).
	 * Maximum depth is limited to 10 levels to prevent infinite loops.
	 *
	 * Example:
	 * - Organisation A (root)
	 * - Organisation B (parent: A)
	 * - Organisation C (parent: A)
	 * - Organisation D (parent: B)
	 *
	 * findChildrenChain(A) returns: [B, C, D]
	 *
	 * @param string $organisationUuid The parent organisation UUID
	 *
	 * @return array Array of child organisation UUIDs
	 *
	 * @psalm-return list{0?: mixed,...}
	 */
	public function findChildrenChain(string $organisationUuid): array;

	/**
	 * Validate parent assignment to prevent circular references and enforce max depth
	 *
	 * Checks that setting a parent organisation will not create:
	 * - Circular references (A -> B -> A)
	 * - Excessive depth (> 10 levels)
	 * - Self-reference (organisation pointing to itself)
	 *
	 * @param string $organisationUuid The organisation UUID to update
	 * @param string|null $newParentUuid The new parent UUID to assign (null to remove parent)
	 *
	 * @return void
	 *
	 * @throws \Exception If validation fails (circular reference, max depth exceeded, etc.)
	 */
	public function validateParentAssignment(string $organisationUuid, ?string $newParentUuid): void;

	/**
	 * Get organisation hierarchy (organisation + all parents)
	 *
	 * Returns an array of organisation UUIDs including the given organisation
	 * and all its parent organisations up the hierarchy.
	 *
	 * @param string $organisationUuid The organisation UUID
	 *
	 * @return string[] Array of organisation UUIDs (current + parents)
	 */
	public function getOrganisationHierarchy(string $organisationUuid): array;
}//end interface
