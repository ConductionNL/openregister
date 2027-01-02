<?php

/**
 * TenantLifecycleServiceInterface: the states, environments and transitions of TenantLifecycleService used outside Service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\TenantStatusInterface;

/**
 * The lifecycle of a tenant organisation: its states and OTAP environments, and the transitions the
 * organisation endpoints and the tenant jobs drive.
 *
 * It is the union of its roles: a caller that needs one of them types against that role.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisation-entities-must-have-a-lifecycle-status-field-with-defined-state-transitions
 */
interface TenantLifecycleServiceInterface extends
	TenantEnvironmentInterface,
	TenantStatusInterface,
	TenantTransitionsInterface {
}//end interface
