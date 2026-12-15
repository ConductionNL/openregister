<?php

/**
 * Checks of authorization blocks and role sets against the grantable verbs.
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

use OCA\OpenRegister\Exception\AuthorizationBlockException;

/**
 * The check side of PermissionCatalogue: which verbs a declaration names that nobody declared.
 *
 * Every method is described on PermissionCatalogue.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface GrantVerbCheckInterface {

	/**
	 * The verbs an authorization block names that the catalogue does not.
	 *
	 * @param array|null $authorization The block as written.
	 *
	 * @return array<int, string> The unknown verbs, in the order they appear.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function unknownVerbsIn(?array $authorization): array;

	/**
	 * The verbs a set of role definitions names that the catalogue does not.
	 *
	 * @param mixed $roleDefinitions The register's role definitions.
	 *
	 * @return array<string, array<int, string>> Role name to its unknown verbs.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function unknownActionsInRoles(mixed $roleDefinitions): array;

	/**
	 * Refuse a block or a role set naming a verb nobody declared.
	 *
	 * @param GrantDeclaration $declaration The block and role definitions as written, and what they belong to.
	 *
	 * @return void
	 * @throws AuthorizationBlockException When a verb is not in the catalogue.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function assertGrantable(GrantDeclaration $declaration): void;
}//end interface
