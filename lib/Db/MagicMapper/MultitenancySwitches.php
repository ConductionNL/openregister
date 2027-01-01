<?php

/**
 * The admin-override and SaaS-mode switches of the multitenancy configuration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\IAppConfig;

/**
 * Reads the two multitenancy switches the organisation filter honours.
 *
 * Both are read from the `multitenancy` app config value on every call, with the
 * defaults ConfigurationSettingsHandler uses: admin override on, SaaS mode off.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class MultitenancySwitches {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Application configuration
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether admin users may bypass the organisation filter.
	 *
	 * @return bool True unless the config sets `adminOverride` to false
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function adminOverrideEnabled(): bool {
		$multitenancyConfig = $this->appConfig->getValueString('openregister', 'multitenancy', '');

		// Default to true when no config exists (matches ConfigurationSettingsHandler defaults).
		if (empty($multitenancyConfig) === true) {
			return true;
		}

		$multitenancyData = json_decode($multitenancyConfig, true);
		if ($multitenancyData === null) {
			return true;
		}

		// Default to true if not explicitly set (matches ConfigurationSettingsHandler).
		return $multitenancyData['adminOverride'] ?? true;
	}//end adminOverrideEnabled()

	/**
	 * Whether SaaS mode is on, in which the organisation boundary is never bypassed.
	 *
	 * @return bool True only when the config sets `saasMode` to true
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function saasModeEnabled(): bool {
		$multitenancyConfig = $this->appConfig->getValueString('openregister', 'multitenancy', '');
		if (empty($multitenancyConfig) === true) {
			return false;
		}

		$multitenancyData = json_decode($multitenancyConfig, true);
		return ($multitenancyData['saasMode'] ?? false) === true;
	}//end saasModeEnabled()
}//end class
