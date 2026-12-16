<?php

/**
 * TenantEnvironmentInterface: the OTAP environments a tenant runs in, and their order.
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

/**
 * The OTAP environments a tenant runs in, and their order.
 *
 * A role of TenantLifecycleServiceInterface; type a caller against the role it uses instead of the whole interface.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisation-entities-must-have-a-lifecycle-status-field-with-defined-state-transitions
 */
interface TenantEnvironmentInterface {

	/**
	 * Valid OTAP environments
	 */
	public const ENV_DEVELOPMENT = 'development';
	public const ENV_TEST = 'test';
	public const ENV_ACCEPTANCE = 'acceptance';
	public const ENV_PRODUCTION = 'production';

	/**
	 * OTAP order for promotion validation
	 */
	public const OTAP_ORDER = [
		self::ENV_DEVELOPMENT => 0,
		self::ENV_TEST => 1,
		self::ENV_ACCEPTANCE => 2,
		self::ENV_PRODUCTION => 3,
	];
}//end interface
