<?php

/**
 * AgentMapperInterface: the public surface of AgentMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\Db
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

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\Agent\AgentAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Agent\AgentLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Agent\AgentWritesInterface;

/**
 * Every public method of AgentMapper callers use, as the union of its roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface AgentMapperInterface extends
	AgentLookupInterface, AgentAccessInterface, AgentWritesInterface
{
}//end interface
