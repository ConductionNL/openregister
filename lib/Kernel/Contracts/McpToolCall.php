<?php

/**
 * OpenRegister McpToolCall
 *
 * One call of a tool on an external MCP server.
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
 * Which server, which tool and the tool's arguments
 * (see {@see McpToolCallerInterface::callTool()}).
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
final class McpToolCall {
	/**
	 * Constructor.
	 *
	 * @param McpEndpoint          $endpoint  The server and the credential the call is made with.
	 * @param string               $toolName  The tool to call.
	 * @param array<string, mixed> $arguments The tool's arguments.
	 */
	public function __construct(
		public readonly McpEndpoint $endpoint,
		public readonly string $toolName,
		public readonly array $arguments = [],
	) {
	}//end __construct()
}//end class
