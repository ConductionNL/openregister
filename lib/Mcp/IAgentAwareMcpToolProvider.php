<?php

/**
 * IAgentAwareMcpToolProvider — optional agent context for an MCP tool provider.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp;

use OCA\OpenRegister\Mcp\Db\Agent;

/**
 * A provider that wants the acting agent when the chat path calls its tools.
 *
 * Optional: a provider that only implements IMcpToolProvider keeps working
 * unchanged. When the chat orchestrator runs a provider tool on behalf of an
 * agent, McpProviderBridge hands that agent over right before invokeTool(),
 * the same context AbstractTool-based tools receive through setAgent(). The
 * agent only narrows what a tool may see (its user for cron runs, its views);
 * Nextcloud auth and ObjectService RBAC stay the authoritative gate.
 */
interface IAgentAwareMcpToolProvider extends IMcpToolProvider {
	/**
	 * Set the agent the next invokeTool() call runs for.
	 *
	 * @param Agent|null $agent The acting agent, or null when no agent is involved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function setAgent(?Agent $agent): void;
}//end interface
