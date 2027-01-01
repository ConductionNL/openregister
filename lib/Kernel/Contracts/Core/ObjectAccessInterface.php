<?php

/**
 * Core port: whether a caller may act on a schema or object.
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

/**
 * What a caller outside Core asks of the access checks (core.md section 3.2).
 *
 * Implemented by Service/Object/PermissionHandler; the methods are its own, so the
 * order and outcome of every check are the ones the handler has today.
 *
 * It is the union of its roles: a caller that needs one of them types against that role.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectAccessInterface extends
	ObjectAuthorizationRulesInterface,
	ObjectPermissionCacheInterface,
	ObjectPermissionCheckInterface,
	ObjectReadDecisionsInterface {
}//end interface
