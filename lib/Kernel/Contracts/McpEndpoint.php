<?php

/**
 * OpenRegister McpEndpoint
 *
 * The external MCP server a tool call goes to, and the credential it is called with.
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
 * The MCP endpoint, the credential broker credential that authenticates the call
 * (null for none) and the user that credential resolves as when no session exists.
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
final class McpEndpoint {
	/**
	 * Constructor.
	 *
	 * @param string      $url          The MCP endpoint (http or https).
	 * @param string|null $credentialId A credential broker credential that authenticates the call, or null for none.
	 * @param string|null $actingUserId The user the credential resolves as when no session exists.
	 */
	public function __construct(
		public readonly string $url,
		public readonly ?string $credentialId = null,
		public readonly ?string $actingUserId = null,
	) {
	}//end __construct()
}//end class
