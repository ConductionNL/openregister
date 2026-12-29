<?php

/**
 * The optional built-ins that reach outside the flow: writing a file and calling an external MCP tool.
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
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNodeInterface;

/**
 * The optional built-ins that reach outside the flow, write-file before the MCP client.
 *
 * Either may be absent; an absent one registers nothing.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final readonly class OutboundFlowNodes {
	/**
	 * Constructor.
	 *
	 * @param WriteFileNodeInterface|null $writeFile The write-file step (flow-parity-mapping-and-webhooks 6.4).
	 * @param McpClientNodeInterface|null $mcpClient The step that calls a tool on an external MCP server (REQ-FMCP-002).
	 */
	public function __construct(
		private ?WriteFileNodeInterface $writeFile = null,
		private ?McpClientNodeInterface $mcpClient = null,
	) {
	}//end __construct()

	/**
	 * The nodes that are there, in registration order.
	 *
	 * @return list<IFlowNode>
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function nodes(): array {
		return array_values(array_filter([$this->writeFile, $this->mcpClient], static fn (?IFlowNode $node): bool => $node !== null));
	}//end nodes()
}//end class
