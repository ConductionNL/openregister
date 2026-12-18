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
 * The declared and effective scope of an object, whether it is private, and its owner group.
 */
interface ObjectScopeReaderInterface {

	/**
	 * Read the scope declared by one authorization block.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 *
	 * @return string|null The declared scope, or null when the block declares none.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function declaredScope(?array $authorization): ?string;

	/**
	 * Resolve the effective scope for one object.
	 *
	 * @param array|null $objectAuthorization The object's `_authorization` column.
	 * @param array|null $schemaAuthorization The schema's (or register's) authorization block.
	 *
	 * @return string One of the SCOPE_* constants.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function effectiveScope(?array $objectAuthorization, ?array $schemaAuthorization): string;

	/**
	 * Whether one object is private.
	 *
	 * @param array|null $objectAuthorization The object's `_authorization` column.
	 * @param array|null $schemaAuthorization The schema's authorization block.
	 *
	 * @return bool True when the object answers only to owner, admins and invitations.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function isPrivate(?array $objectAuthorization, ?array $schemaAuthorization): bool;

	/**
	 * Whether a schema makes its objects private by default.
	 *
	 * @param array|null $schemaAuthorization The schema's authorization block.
	 *
	 * @return bool True when objects of this schema are private unless they say otherwise.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function schemaDefaultIsPrivate(?array $schemaAuthorization): bool;

	/**
	 * The group that owns one object, or null when no group does.
	 *
	 * @param array|null $authorization The object's `_authorization` block.
	 *
	 * @return string|null The owning group id, or null.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function ownerGroup(?array $authorization): ?string;
}//end interface
