<?php

/**
 * PlatformIntegrationProviders: the platform integrations Integrations implements, by class name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The class names of the platform integrations Integrations implements, for
 * callers outside Integrations that only name them (the platform integration
 * catalogue). A literal, not `= RegisterCalendarProvider::class` with a `use`
 * line, so a caller names no Integrations class; a unit test pins each one
 * equal to its class.
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-the-instance-publishes-a-capability-block-with-one-block-per-claiming-app-req-pca-001
 */
final class PlatformIntegrationProviders {

	/**
	 * The CalDAV backend that shows registers as calendars.
	 *
	 * @var string The backend's class name, as a literal (see the class docblock).
	 */
	public const CALDAV_BACKEND = \OCA\OpenRegister\Calendar\RegisterCalendarProvider::class;

	/**
	 * The cloud federation provider that receives federated shares.
	 *
	 * @var string The provider's class name, as a literal (see the class docblock).
	 */
	public const CLOUD_FEDERATION_PROVIDER = \OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider::class;

	/**
	 * Not instantiated: a holder of constants.
	 */
	private function __construct() {
	}//end __construct()
}//end class
