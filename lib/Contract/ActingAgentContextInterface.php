<?php

/**
 * ActingAgentContextInterface: the published way for an MCP caller to name the
 * agent a tool call is made for.
 *
 * Every tool-invocation audit row names the signed-in user. When an agent
 * (Hermiq, for example) calls a tool on a user's behalf, the row could not say
 * which agent acted. A caller wraps the governed call in run(); every audit row
 * written inside it, the mcp.* row and the object writes the tool causes,
 * carries `resultSummary.agentId`, inside the canonical JSON the hash chain seals.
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
 * A request-scoped frame naming the agent that acts.
 *
 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
 */
interface ActingAgentContextInterface {

	/**
	 * Run the operation with the agent as the acting agent; the frame closes
	 * when it returns or throws. Frames nest: the innermost agent is current.
	 *
	 * @param string   $agentId   The agent's id (uuid or slug); not empty.
	 * @param callable $operation The governed call.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @throws \InvalidArgumentException When the agent id is empty.
	 */
	public function run(string $agentId, callable $operation): mixed;

	/**
	 * The acting agent of the innermost open frame, or null outside any frame.
	 *
	 * @return string|null
	 */
	public function current(): ?string;
}//end interface
