<?php

/**
 * ConfigurationServiceInterface: the public surface of ConfigurationService, for callers to type against.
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

use OCA\OpenRegister\Service\Config\ConfigurationImportsInterface;
use OCA\OpenRegister\Service\Config\ConfigurationRemoteInterface;
use OCA\OpenRegister\Service\Config\ConfigurationSourcesInterface;
use OCA\OpenRegister\Service\Config\ConfiguredAppVersionsInterface;

/**
 * Every public method of ConfigurationService. Callers depend on this interface, not on the class,
 * or on the thinnest of its roles (the transfer port and four roles under Service/Config).
 */
interface ConfigurationServiceInterface extends
	ConfigurationTransferInterface, ConfigurationImportsInterface, ConfigurationRemoteInterface,
	ConfiguredAppVersionsInterface, ConfigurationSourcesInterface
{
}//end interface
