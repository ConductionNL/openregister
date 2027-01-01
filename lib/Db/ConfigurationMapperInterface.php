<?php

/**
 * ConfigurationMapperInterface: the surface of ConfigurationMapper that callers type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\Configuration\ConfigurationFinderInterface;
use OCA\OpenRegister\Db\Configuration\ConfigurationListingInterface;
use OCA\OpenRegister\Db\Configuration\ConfigurationSyncInterface;
use OCA\OpenRegister\Db\Configuration\ConfigurationWriterInterface;

/**
 * The methods of ConfigurationMapper that its callers use.
 *
 * Callers type against this interface and resolve it from the container; the
 * registrar binds it to ConfigurationMapper. See ConfigurationMapper for what
 * each read scopes to the active organisation.
 *
 * The interface is the union of four roles under Db/Configuration; a caller may depend on the
 * thinnest role that covers its use.
 */
interface ConfigurationMapperInterface extends
	ConfigurationFinderInterface,
	ConfigurationListingInterface,
	ConfigurationWriterInterface,
	ConfigurationSyncInterface
{
}//end interface
