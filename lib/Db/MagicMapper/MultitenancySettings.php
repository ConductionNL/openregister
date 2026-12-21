<?php

/**
 * OpenRegister Multitenancy Settings
 *
 * Reads the instance's admin override and SaaS mode from the multitenancy config.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The multitenancy settings MagicOrganizationHandler's organisation boundary follows.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class MultitenancySettings {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig Holds the multitenancy config.
	 * @param LoggerInterface $logger    Logs a refused admin bypass.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check if admin users should bypass multi-tenancy filtering
	 *
	 * This reads the adminOverride setting from the multitenancy config,
	 * ensuring consistent behavior with MultiTenancyTrait.
	 *
	 * @return bool True if admin users can bypass organization filtering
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
	 * Check if SaaS mode is enabled in multitenancy configuration.
	 *
	 * When SaaS mode is enabled, organisation boundaries cannot be bypassed
	 * even with admin override.
	 *
	 * @return bool True if SaaS mode is enabled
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
	/**
	 * Whether an admin with the bypass enabled may read every organisation.
	 *
	 * In SaaS mode the organisation boundary is never bypassed.
	 *
	 * @return bool True outside SaaS mode.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function adminBypassAllowed(): bool {
		if ($this->saasModeEnabled() === true) {
			$this->logger->debug(
				message: '[MagicOrganizationHandler] SaaS mode active — admin bypass disabled for org boundary',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return false;
		}

		return true;
	}//end adminBypassAllowed()
}//end class
