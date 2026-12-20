<?php

/**
 * AgentAccessInterface: one role of AgentMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Kernel\Contracts\Agent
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

namespace OCA\OpenRegister\Kernel\Contracts\Agent;

use OCA\OpenRegister\Kernel\Contracts\AgentInterface;
use OCP\AppFramework\Db\Entity;

/**
 * Whether a user may use or change one agent.
 */
interface AgentAccessInterface {

	/**
	 * Check if user can access an agent
	 *
	 * Access rules:
	 * - Non-private agents: anyone in the organisation can access
	 * - Private agents: only owner or invited users can access
	 *
	 * @param Entity&AgentInterface $agent Agent entity
	 * @param string $userId User ID
	 *
	 * @return bool True if user can access
	 */
	public function canUserAccessAgent(Entity $agent, string $userId): bool;

	/**
	 * Check if user can modify an agent
	 *
	 * Modification rules:
	 * - Only the owner can modify the agent
	 *
	 * @param Entity&AgentInterface $agent Agent entity
	 * @param string $userId User ID
	 *
	 * @return bool True if user can modify
	 */
	public function canUserModifyAgent(Entity $agent, string $userId): bool;
}//end interface
