<?php

/**
 * AgentWritesInterface: one role of AgentMapperInterface.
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
 * Create, update and delete agents.
 */
interface AgentWritesInterface {

	/**
	 * Insert a new agent
	 *
	 * @param Entity&AgentInterface $entity Agent entity to insert
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Agent The inserted agent with updated ID
	 * @throws \Exception If user doesn't have create permission
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update an existing agent
	 *
	 * @param Entity&AgentInterface $entity Agent entity to update
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Agent The updated agent
	 * @throws \Exception If user doesn't have update permission or access to this organisation
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete an agent
	 *
	 * @param Entity&AgentInterface $entity Agent entity to delete
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Agent The deleted agent
	 * @throws \Exception If user doesn't have delete permission or access to this organisation
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * Create an agent from an array
	 *
	 * @param array $data The agent data
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Agent The created agent
	 */
	public function createFromArray(array $data): Entity;
}//end interface
