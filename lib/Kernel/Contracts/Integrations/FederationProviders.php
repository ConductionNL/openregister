<?php

/**
 * FederationProviders: the cloud federation providers Integrations registers, by class name.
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
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-the-instance-publishes-a-capability-block-with-one-block-per-claiming-app-req-pca-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The class names of the cloud federation providers Integrations registers, for
 * callers outside Integrations that only name them (the platform integration
 * catalogue), so such a caller names no Integrations class.
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-the-instance-publishes-a-capability-block-with-one-block-per-claiming-app-req-pca-001
 */
final class FederationProviders {

	/**
	 * The provider that receives and answers OCM shares of register objects.
	 *
	 * @var string The provider's class name.
	 */
	public const CLOUD = \OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider::class;

	/**
	 * Not instantiated: a holder of constants.
	 */
	private function __construct() {
	}//end __construct()
}//end class
