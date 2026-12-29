<?php

/**
 * OpenRegister Organisation Config Defaults
 *
 * The organisation settings OrganisationMapper reads from the app config.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db;

use OCP\IAppConfig;

/**
 * Reads the default organisation and the entity-RBAC switch from the app config.
 * Built by OrganisationMapper, which keeps the public methods that answer them.
 *
 * No strict_types: moved out of OrganisationMapper, which declares none, so every
 * value keeps the coercion it had there.
 *
 * @spec exclude organisation mapper plumbing moved out of the mapper, not a capability of its own
 */
final class OrganisationConfigDefaults {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config the settings live in.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether entity-level RBAC enforcement is switched on.
	 *
	 * @return bool True when `rbac_entity_enforcement` is `enabled`.
	 */
	public function entityRbacEnforced(): bool {
		return $this->appConfig->getValueString('openregister', 'rbac_entity_enforcement', '') === 'enabled';
	}//end entityRbacEnforced()

	/**
	 * The default organisation's UUID, from the `defaultOrganisation` key or else
	 * the legacy `organisation` JSON's `default_organisation`.
	 *
	 * @return string|null The UUID, or null when neither is set.
	 */
	public function defaultOrganisation(): ?string {
		// Try direct config key (newer format).
		$defaultOrg = $this->appConfig->getValueString('openregister', 'defaultOrganisation', '');
		if (empty($defaultOrg) === false) {
			return $defaultOrg;
		}

		return $this->legacyDefaultOrganisation();
	}//end defaultOrganisation()

	/**
	 * The default organisation from the nested `organisation` config (legacy format), or null.
	 *
	 * @return string|null
	 */
	private function legacyDefaultOrganisation(): ?string {
		$organisationConfig = $this->appConfig->getValueString('openregister', 'organisation', '');
		if (empty($organisationConfig) === false) {
			$storedData = json_decode($organisationConfig, true);
			if (isset($storedData['default_organisation']) === true) {
				return $storedData['default_organisation'];
			}
		}

		return null;
	}//end legacyDefaultOrganisation()
}//end class
