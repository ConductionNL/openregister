<?php

/**
 * PlatformProviders: the Nextcloud platform providers Integrations registers, by class name.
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
 * The class names of the platform providers Integrations registers, for callers
 * outside Integrations that only name them (the platform integration catalogue).
 *
 * The same shape as Kernel\Contracts\Search\UnifiedSearchProviders: the catalogue
 * names the contract, so it names no Integrations class; a unit test pins each
 * constant equal to its provider's class.
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-the-instance-publishes-a-capability-block-with-one-block-per-claiming-app-req-pca-001
 */
final class PlatformProviders {

	/**
	 * The CalDAV backend that shows registers as calendars.
	 *
	 * @var string
	 */
	public const CALDAV_BACKEND = \OCA\OpenRegister\Calendar\RegisterCalendarProvider::class;

	/**
	 * The cloud federation provider that receives shared objects.
	 *
	 * @var string
	 */
	public const CLOUD_FEDERATION = \OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider::class;

	/**
	 * Constants only.
	 */
	private function __construct() {
	}//end __construct()
}//end class
