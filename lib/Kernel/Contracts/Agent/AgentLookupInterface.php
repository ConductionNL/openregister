<?php

/**
 * AgentLookupInterface: one role of AgentMapperInterface.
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

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\AgentAudience;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Find, list and count agents.
 */
interface AgentLookupInterface {

	/**
	 * Find an agent by its ID
	 *
	 * @param int $id \OCA\OpenRegister\Mcp\Db\Agent ID
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Agent The agent entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws \Exception If user doesn't have read permission
	 */
	public function find(int $id): Entity;

	/**
	 * Find an agent by its UUID
	 *
	 * @param string $uuid \OCA\OpenRegister\Mcp\Db\Agent UUID
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Agent The agent entity
	 *
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 * @throws \Exception If user doesn't have read permission
	 */
	public function findByUuid(string $uuid): Entity;

	/**
	 * Find agents accessible by a user in an organisation
	 *
	 * Filters agents based on:
	 * - Agents in the organisation
	 * - Non-private agents (is_private = false)
	 * - Private agents owned by the user
	 * - Private agents where user is invited
	 *
	 * @param AgentAudience $audience The organisation and, for access filtering, the user (null = no filtering)
	 * @param ListQuery     $page     The limit and offset.
	 *
	 * @return (\OCA\OpenRegister\Mcp\Db\Agent|OCA\OpenRegister\Mcp\Db\Agent)[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return list<\OCA\OpenRegister\Mcp\Db\Agent>
	 */
	public function findByOrganisation(AgentAudience $audience, ListQuery $page): array;

	/**
	 * Find all agents with optional filters
	 *
	 * @param ListQuery $query The limit (ListQuery::unbounded() for none), offset, filter criteria and order.
	 *
	 * @return \OCA\OpenRegister\Mcp\Db\Agent[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return list<\OCA\OpenRegister\Mcp\Db\Agent>
	 */
	public function findAll(ListQuery $query): array;

	/**
	 * Count agents with optional filters
	 *
	 * @param array|null $filters Filter criteria
	 *
	 * @return int Total count of agents
	 * @throws \Exception If user doesn't have read permission
	 */
	public function count(?array $filters = []): int;
}//end interface
