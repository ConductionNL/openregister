<?php

/**
 * OpenRegister McpToolCallerInterface
 *
 * Calls one tool on an external MCP server for a caller outside Integrations, such as the MCP client flow step.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Calls one tool on an external MCP server over the Streamable HTTP transport:
 * initialize, the initialized notification, then tools/call.
 *
 * Implemented by \OCA\OpenRegister\Service\Integration\McpToolClient (Integrations); the flow step
 * \OCA\OpenRegister\Service\Flow\Nodes\McpClientNode (Processes) calls it.
 */
interface McpToolCallerInterface {

	/**
	 * The flow node type of the MCP client step.
	 */
	public const NODE_TYPE = 'openregister.mcp-client';

	/**
	 * Call one tool.
	 *
	 * @param string               $serverUrl    The MCP endpoint (http or https).
	 * @param string               $toolName     The tool to call.
	 * @param array<string, mixed> $arguments    The tool's arguments.
	 * @param string|null          $credentialId A credential broker credential that authenticates the call, or null for none.
	 * @param string|null          $actingUserId The user the credential resolves as when no session exists.
	 *
	 * @return array{content: list<mixed>, structuredContent: mixed, isError: bool} The tool's result.
	 *
	 * @throws McpToolCallRefused When the server cannot be reached, refuses the call or answers with a protocol error.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function callTool(
		string $serverUrl,
		string $toolName,
		array $arguments,
		?string $credentialId=null,
		?string $actingUserId=null,
	): array;
}//end interface
