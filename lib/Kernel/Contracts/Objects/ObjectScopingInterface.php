<?php

/**
 * ObjectScopingInterface: binds the object operations to one AccessScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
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

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

use OCA\OpenRegister\Contract\AccessScope;
use OCA\OpenRegister\Contract\ObjectScopingInterface as PublishedObjectScopingInterface;

/**
 * Binds the object operations to one access scope.
 *
 * `$objects->withScope(AccessScope::System)->find($id)` replaces
 * `$objects->find($id, _rbac: false, _multitenancy: false)`. The flagged
 * signatures stay until every app has moved, then go in one release.
 *
 * The Kernel side of {@see PublishedObjectScopingInterface}, narrowing its
 * return to the Kernel scoped operations. A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface ObjectScopingInterface extends PublishedObjectScopingInterface
{

    /**
     * The object operations with the access checks of one scope.
     *
     * @param AccessScope $scope Which access checks apply: Caller (RBAC and
     *                           multitenancy), SkipRbac, SkipTenancy or System (none).
     *
     * @return ScopedObjectOperationsInterface Reads and writes bound to that scope.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function withScope(AccessScope $scope): ScopedObjectOperationsInterface;

}//end interface
