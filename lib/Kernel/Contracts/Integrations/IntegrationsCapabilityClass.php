<?php

/**
 * IntegrationsCapabilityClass: the class name of the integrations capability, for its registration.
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
 * The class name of the OCS capability Integrations builds, for the capability
 * registrar, which only lists it.
 *
 * Fully qualified, without an import, so the registrar names no Integrations class;
 * a unit test pins it equal to the capability class.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-registered-integrations-must-be-advertised-via-ocs-capabilities
 */
final class IntegrationsCapabilityClass {

	/**
	 * The capability that surfaces the integration registry through OCS.
	 *
	 * @var string The capability's class name (see the class docblock).
	 */
	public const NAME = \OCA\OpenRegister\Capabilities\IntegrationsCapability::class;

	/**
	 * Not instantiated: a holder of constants.
	 */
	private function __construct() {
	}//end __construct()
}//end class
