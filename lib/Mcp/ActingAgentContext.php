<?php

/**
 * OpenRegister ActingAgentContext
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ActingAgentContextInterface;

/**
 * The request-scoped acting agent, held on a static stack.
 *
 * Static, like OrganisationContext: the tool-invocation audit is built by hand
 * in the derived and attribute tool providers, so the frame must be readable
 * without the container handing every reader the same instance.
 *
 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
 */
final class ActingAgentContext implements ActingAgentContextInterface {

	/**
	 * The agent ids of the runs in progress, innermost last.
	 *
	 * @var array<int, string>
	 */
	private static array $stack = [];

	/**
	 * Run an operation with the given agent as the acting agent.
	 *
	 * @param string   $agentId   The acting agent's id (non-empty).
	 * @param callable $operation The operation to run.
	 *
	 * @return mixed What the operation returned.
	 *
	 * @throws InvalidArgumentException When the agent id is empty.
	 *
	 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
	 */
	public function run(string $agentId, callable $operation): mixed {
		if (trim($agentId) === '') {
			throw new InvalidArgumentException(message: 'An acting agent context needs an agent id.');
		}

		self::$stack[] = trim($agentId);

		try {
			return $operation();
		} finally {
			array_pop(self::$stack);
		}
	}//end run()

	/**
	 * The acting agent of the innermost run in progress, or null outside any run.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
	 */
	public function current(): ?string {
		return self::active();
	}//end current()

	/**
	 * The acting agent of the innermost run in progress, for readers that build their collaborators by hand.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
	 */
	public static function active(): ?string {
		if (self::$stack === []) {
			return null;
		}

		return self::$stack[array_key_last(self::$stack)];
	}//end active()
}//end class
