<?php

/**
 * ActingAgentContextInterface: the published way for an MCP caller to say which
 * agent is acting while it invokes OpenRegister tools.
 *
 * Every tool invocation is recorded as one hash-chained audit row under the
 * signed-in session's actor. When an AI agent (hermiq) makes the call on that
 * user's behalf, the row names the user but not the agent, so an auditor cannot
 * tell a person's call from an agent's. The caller wraps each governed call in
 * run(); the tool-invocation audit reads the agent from here and stores it on
 * the row. Attribution only: the agent widens no access and changes no outcome.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Contract
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

/**
 * The request-scoped acting agent of the MCP tool calls in progress.
 *
 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
 */
interface ActingAgentContextInterface {

	/**
	 * Run an operation with the given agent as the acting agent.
	 *
	 * Every tool invocation recorded while the operation runs names the agent.
	 * Nested runs stack: the innermost agent wins, and the outer one is back
	 * once the inner run ends, also when the operation throws.
	 *
	 * @param string   $agentId   The acting agent's id (non-empty).
	 * @param callable $operation The operation to run.
	 *
	 * @return mixed What the operation returned.
	 *
	 * @throws \InvalidArgumentException When the agent id is empty.
	 *
	 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
	 */
	public function run(string $agentId, callable $operation): mixed;

	/**
	 * The acting agent of the innermost run in progress, or null outside any run.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
	 */
	public function current(): ?string;
}//end interface
