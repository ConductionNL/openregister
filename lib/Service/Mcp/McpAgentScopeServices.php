<?php

/**
 * MCP Agent Scope services
 *
 * The collaborators McpAgentScope reads an agent, its grant and the tool catalogue through,
 * keeps a session's agent in, and writes a refused call with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Mcp;

use OCA\OpenRegister\Kernel\Contracts\AgentMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolCallAuditInterface;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolCatalogueInterface;
use OCA\OpenRegister\Service\Capability\ToolGrantResolver;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;

/**
 * Readonly bundle of the services McpAgentScope holds a session to its agent's grant with.
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
 */
final class McpAgentScopeServices {
	/**
	 * Grant grammar (shared with the chat). It holds no state, so the bundle builds it itself.
	 *
	 * @var ToolGrantResolver
	 */
	public readonly ToolGrantResolver $grantResolver;

	/**
	 * Constructor
	 *
	 * @param AgentMapperInterface      $agentMapper   Agent lookup
	 * @param McpToolCatalogueInterface $toolsService  The MCP tool catalogue
	 * @param ICacheFactory             $cacheFactory  Cache factory, for the session's agent
	 * @param LoggerInterface           $logger        Logger
	 * @param ToolCallAuditInterface    $toolCallAudit Writes the refusal to the audit trail
	 */
	public function __construct(
		public readonly AgentMapperInterface $agentMapper,
		public readonly McpToolCatalogueInterface $toolsService,
		public readonly ICacheFactory $cacheFactory,
		public readonly LoggerInterface $logger,
		public readonly ToolCallAuditInterface $toolCallAudit,
	) {
		$this->grantResolver = new ToolGrantResolver();
	}//end __construct()
}//end class
