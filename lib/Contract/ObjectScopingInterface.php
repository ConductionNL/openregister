<?php

/**
 * ObjectScopingInterface: the published way to bind object calls to one AccessScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Contract
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

/**
 * Binds the object operations to one access scope.
 *
 * `$objects->withScope(AccessScope::System)->find($id)` replaces
 * `$objects->find($id, _rbac: false, _multitenancy: false)`. A consuming app
 * checks `$objects instanceof ObjectScopingInterface` and keeps the flagged
 * call as its fallback while an older OpenRegister is installed; the flagged
 * signatures go once every app has moved.
 *
 * Choosing a scope other than Caller is the same declaration as passing
 * `_rbac: false` or `_multitenancy: false`: the caller has taken the
 * authorisation decision itself.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface ObjectScopingInterface {

	/**
	 * The object operations with the access checks of one scope.
	 *
	 * @param AccessScope $scope Which access checks apply: Caller (RBAC and
	 *                           multitenancy), SkipRbac, SkipTenancy or System (none).
	 *
	 * @return ScopedObjectServiceInterface Reads and writes bound to that scope.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function withScope(AccessScope $scope): ScopedObjectServiceInterface;
}//end interface
