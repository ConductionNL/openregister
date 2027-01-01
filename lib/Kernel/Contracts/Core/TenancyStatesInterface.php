<?php

/**
 * TenancyStatesInterface: the tenant lifecycle states and OTAP environments of the Core tenancy port.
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
 * The tenant lifecycle states and OTAP environments of the Core tenancy port.
 *
 * One role of TenancyInterface: a caller that needs only this role types against it.
 */
interface TenancyStatesInterface {
	/**
	 * Tenant lifecycle states, as literals equal to TenantLifecycleServiceInterface's.
	 */
	public const STATUS_PROVISIONING = 'provisioning';
	public const STATUS_ACTIVE = 'active';
	public const STATUS_SUSPENDED = 'suspended';
	public const STATUS_DEPROVISIONING = 'deprovisioning';
	public const STATUS_ARCHIVED = 'archived';
	public const STATUS_RETAINED = 'retained';

	/**
	 * OTAP environments, as literals equal to TenantLifecycleServiceInterface's.
	 */
	public const ENV_DEVELOPMENT = 'development';
	public const ENV_TEST = 'test';
	public const ENV_ACCEPTANCE = 'acceptance';
	public const ENV_PRODUCTION = 'production';
}//end interface
