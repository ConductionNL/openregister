<?php

/**
 * FederatedConfigServiceInterface: what callers outside the component use of FederatedConfigService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

/**
 * Every public method of FederatedConfigService, as the union of its role interfaces. Callers depend on
 * this interface or on the role they use, not on the class.
 */
interface FederatedConfigServiceInterface extends
	ConfigBundleExchangeInterface,
	ConfigPublishingInterface,
	ConfigDiscoveryInterface,
	ConfigPackageFetchInterface,
	ConfigTrustInterface {
}//end interface
