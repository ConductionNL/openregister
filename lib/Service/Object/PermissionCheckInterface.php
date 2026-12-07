<?php

/**
 * PermissionCheckInterface: Answers whether the caller may perform one action on a schema or object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * The yes/no permission verdict of PermissionHandler, for callers that only ask.
 *
 * Callers that need only this role depend on it, not on the whole handler.
 */
interface PermissionCheckInterface {

	/**
	 * Check if current user has permission to perform action on schema
	 *
	 * Implements the RBAC permission checking logic:
	 * - Admin group always has all permissions
	 * - Object owner always has all permissions for their specific objects
	 * - If no authorization configured, all users have all permissions
	 * - If authorization is configured but the action is not granted, access is
	 *   denied (fail-closed)
	 * - Otherwise, check if user's groups match the required groups for the action
	 *
	 * Property-level RBAC (fine-grained per-property authorization arrays, plus
	 * `writeOnly` secret stripping) is implemented in
	 * {@see \OCA\OpenRegister\Service\PropertyRbacHandler} and applied on the
	 * read path by {@see \OCA\OpenRegister\Service\Object\RenderObject::renderEntity()}.
	 * This handler owns object/schema-level RBAC only.
	 *
	 * @param PermissionAsk $ask   The question: the schema and the CRUD action (create, read, update, delete);
	 *                            the user (null for the current user) and the object owner for the ownership
	 *                            check; the object for conditional authorization matching, or, for a check that
	 *                            names no object (a create, a delete by id), the register written to, which only
	 *                            a declared action's elevation reads.
	 * @param bool          $_rbac Whether to apply RBAC checks (default: true).
	 *
	 * @return bool True if user has permission, false otherwise
	 *
	 * @throws Exception If user session is invalid or user groups cannot be determined
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function hasPermission(PermissionAsk $ask, bool $_rbac = true): bool;

	/**
	 * Whether an update rule marked `crossOrganisation: true` lets the signed-in caller change a row.
	 *
	 * Asked before a row of another organisation is updated: the update rules
	 * do not look at organisations, so only a rule marked for crossing may
	 * reach such a row. A schema without a marked update rule answers false.
	 *
	 * @param Schema       $schema The row's schema.
	 * @param ObjectEntity $row    The stored row.
	 *
	 * @return bool True when a marked update rule admits the caller.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function updateCrossesOrganisations(Schema $schema, ObjectEntity $row): bool;
}//end interface
