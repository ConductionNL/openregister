<?php

/**
 * OpenRegister OCM transport
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use OCP\Federation\ICloudFederationFactory;
use OCP\Federation\ICloudFederationProviderManager;

/**
 * Builds an OCM share or notification and sends it to the other instance.
 *
 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
 */
final class OcmTransport {
	/**
	 * Bundle the transport.
	 *
	 * @param ICloudFederationProviderManager $providerManager Sends shares and notifications.
	 * @param ICloudFederationFactory         $factory         Builds the OCM share and notification.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	public function __construct(
		public readonly ICloudFederationProviderManager $providerManager,
		public readonly ICloudFederationFactory $factory,
	) {
	}//end __construct()
}//end class
