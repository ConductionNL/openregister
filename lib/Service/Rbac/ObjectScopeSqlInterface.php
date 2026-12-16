<?php

/**
 * The contract callers of ObjectScopeResolver type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The SQL fragments that keep private rows out, or admit the caller's own groups and grants.
 */
interface ObjectScopeSqlInterface {

	/**
	 * One platform-appropriate predicate for "this row is NOT private".
	 *
	 * @param AuthorizationColumn $column         The `_authorization` column (qualified by the caller) and whether the
	 *                                            connected platform is PostgreSQL.
	 * @param bool                $defaultPrivate Whether the schema makes its objects private by default.
	 *
	 * @return string A SQL predicate that is true for rows that are not private.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md
	 */
	public function notPrivateSql(AuthorizationColumn $column, bool $defaultPrivate): string;

	/**
	 * The predicate for "this caller is in the group that owns this row".
	 *
	 * @param AuthorizationColumn $column           The `_authorization` column (qualified by the caller) and whether
	 *                                              the connected platform is PostgreSQL.
	 * @param string[]            $quotedUserGroups The caller's group ids, ALREADY quoted as SQL literals.
	 *
	 * @return string|null The predicate, or null when the caller is in no group.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function ownedByMyGroupSql(AuthorizationColumn $column, array $quotedUserGroups): ?string;

	/**
	 * The predicate for "this row is reachable at all by this caller".
	 *
	 * @param string      $notPrivateSql The not-private term for the row, from notPrivateSql().
	 * @param GrantedRows $granted       The `_uuid` column and the granted uuids, quoted.
	 *
	 * @return string A SQL predicate true for rows this caller may reach.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function notPrivateOrGrantedSql(string $notPrivateSql, GrantedRows $granted): string;
}//end interface
