<?php

/**
 * OpenRegister McpPost
 *
 * One JSON-RPC message posted to an MCP server, with the session headers it carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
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

namespace OCA\OpenRegister\Service\Integration;

/**
 * The JSON-RPC message and the session headers of one post in a tool call
 * (see {@see McpToolClient}).
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
final class McpPost {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>  $message The JSON-RPC message.
	 * @param array<string, string> $headers The session headers.
	 */
	public function __construct(
		public readonly array $message,
		public readonly array $headers = [],
	) {
	}//end __construct()
}//end class
