<?php

/**
 * ScopedObjectOperationsInterface: object reads and writes bound to one AccessScope.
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

/**
 * Object reads and writes bound to one {@see \OCA\OpenRegister\Kernel\Contracts\Value\AccessScope}.
 *
 * What {@see ObjectScopingInterface::withScope()} returns. A caller that needs one
 * role types against that role, not against this union.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface ScopedObjectOperationsInterface extends ScopedObjectReadsInterface, ScopedObjectWritesInterface
{
}//end interface
