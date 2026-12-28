<?php

/**
 * The built-ins that may be absent: the code step and the outbound steps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\FlowNodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\FlowNodes;

use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNodeInterface;

/**
 * The built-ins that may be absent, registered after every other family: the
 * code step first (it hides itself without its runner), then the outbound steps.
 *
 * Split out of FlowNodeRegistrationListener (unit interfacing: its constructor took six parameters).
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final readonly class OptionalFlowNodes {
	/**
	 * Constructor.
	 *
	 * @param OutboundFlowNodes      $outbound The write-file and MCP client steps.
	 * @param CodeNodeInterface|null $code     The code step.
	 */
	public function __construct(
		private OutboundFlowNodes $outbound,
		private ?CodeNodeInterface $code = null,
	) {
	}//end __construct()

	/**
	 * The nodes that are there, in registration order: code, write-file, MCP client.
	 *
	 * @return list<IFlowNode>
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function nodes(): array {
		$code = [];
		if ($this->code !== null) {
			$code = [$this->code];
		}

		return [...$code, ...$this->outbound->nodes()];
	}//end nodes()
}//end class
