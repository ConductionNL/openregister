<?php

/**
 * OpenRegister agents controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\AgentMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Mcp\Service\ToolRegistryInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\AgentInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\AgentAudience;

/**
 * The services of the agents API.
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class AgentsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param AgentMapperInterface         $agentMapper         Agent mapper for database operations
	 * @param TenancyInterface $organisationService Organisation service for multi-tenancy
	 * @param ToolRegistryInterface        $toolRegistry        Tool registry for available tools
	 * @param LoggerInterface     $logger              Logger for error tracking
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function __construct(
		public readonly AgentMapperInterface $agentMapper,
		public readonly TenancyInterface $organisationService,
		public readonly ToolRegistryInterface $toolRegistry,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * One page of the agents the caller may see; `_page` (1-based) wins over `_offset`.
	 *
	 * @param array<string, mixed> $params The request parameters (`_limit`, `_page`, `_offset`)
	 * @param string|null          $userId The caller, for the RBAC filter
	 *
	 * @return array<AgentInterface> The agents
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function agentsPage(array $params, ?string $userId): array {
		$limit = (int)($params['_limit'] ?? 50);

		return $this->findAgents(page: new ListQuery(limit: $limit, offset: self::pageOffset(params: $params, limit: $limit)), userId: $userId);
	}//end agentsPage()

	/**
	 * Read one page of agents.
	 *
	 * With an active organisation the mapper filters by organisation and user
	 * (multi-tenancy and RBAC); without one it lists global/legacy agents.
	 *
	 * @param ListQuery   $page   The page
	 * @param string|null $userId The caller, for the RBAC filter
	 *
	 * @return array<AgentInterface> The agents
	 */
	private function findAgents(ListQuery $page, ?string $userId): array {
		$organisationUuid = $this->organisationService->getActiveOrganisation()?->getUuid();
		if ($organisationUuid === null) {
			return $this->agentMapper->findAll(query: $page);
		}

		return $this->agentMapper->findByOrganisation(
			audience: new AgentAudience(organisationUuid: $organisationUuid, userId: $userId),
			page: $page
		);
	}//end findAgents()

	/**
	 * Resolve the list offset: `_page` (1-based) wins over `_offset`.
	 *
	 * @param array<string, mixed> $params The request parameters
	 * @param int                  $limit  The page size
	 *
	 * @return int The offset to read from
	 */
	private static function pageOffset(array $params, int $limit): int {
		if (isset($params['_page']) === true) {
			return ((int)$params['_page'] - 1) * $limit;
		}

		return (int)($params['_offset'] ?? 0);
	}//end pageOffset()
}//end class
