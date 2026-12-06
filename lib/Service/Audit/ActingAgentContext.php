<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ActingAgentContextInterface;

/**
 * The acting-agent frames of this request.
 *
 * The stack is static so every instance the container hands out, and the
 * audit mapper's attribution, see the same frames for the life of the request.
 *
 * @spec openspec/changes/tool-invocation-names-the-acting-agent/specs/ai-mcp/spec.md
 */
final class ActingAgentContext implements ActingAgentContextInterface {

	/**
	 * Open frames, innermost last.
	 *
	 * @var list<string>
	 */
	private static array $stack = [];

	/**
	 * Run the operation with the agent as the acting agent.
	 *
	 * @param string   $agentId   The agent's id; not empty.
	 * @param callable $operation The governed call.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @throws InvalidArgumentException When the agent id is empty.
	 */
	public function run(string $agentId, callable $operation): mixed {
		$agentId = trim($agentId);
		if ($agentId === '') {
			throw new InvalidArgumentException(message: 'An acting-agent frame needs an agent id.');
		}

		self::$stack[] = $agentId;

		try {
			return $operation();
		} finally {
			array_pop(self::$stack);
		}
	}//end run()

	/**
	 * The acting agent of the innermost open frame.
	 *
	 * @return string|null
	 */
	public function current(): ?string {
		return self::active();
	}//end current()

	/**
	 * The acting agent of the innermost open frame, for readers without an instance.
	 *
	 * @return string|null
	 */
	public static function active(): ?string {
		if (self::$stack === []) {
			return null;
		}

		return self::$stack[array_key_last(self::$stack)];
	}//end active()
}//end class
