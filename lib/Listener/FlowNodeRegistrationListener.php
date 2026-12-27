<?php

/**
 * Registers OpenRegister's own built-in flow node types.
 *
 * OpenRegister contributes its nodes through exactly the same event every other
 * app uses ({@see RegisterFlowNodesEvent}) rather than seeding the registry
 * directly from the container. If the owner of the mechanism does not use the
 * mechanism, the mechanism rots: a bug in contribution would show up for
 * consuming apps and never for us.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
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

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Listener\FlowNodes\ActionFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\BoundaryFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\CoreFlowNodes;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNodeInterface;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Contributes the built-in node types.
 *
 * @template-implements IEventListener<RegisterFlowNodesEvent>
 */
class FlowNodeRegistrationListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * The built-ins come in three families, each listing its nodes in the
	 * order they register; see {@see CoreFlowNodes}, {@see ActionFlowNodes}
	 * and {@see BoundaryFlowNodes} for why each group sits where it does.
	 *
	 * @param CoreFlowNodes     $core     Shaping, branching, routing and object steps.
	 * @param ActionFlowNodes   $actions  Reshaping, messaging, human and lock steps.
	 * @param BoundaryFlowNodes      $boundary The case-layer steps and the entry points.
	 * @param CodeNodeInterface|null $code     The code step, registered last; it hides itself without its runner.
	 * @param WriteFileNodeInterface|null $writeFile The write-file step (flow-parity-mapping-and-webhooks 6.4).
	 * @param McpClientNodeInterface|null $mcpClient The step that calls a tool on an external MCP server (REQ-FMCP-002).
	 */
	public function __construct(
		private readonly CoreFlowNodes $core,
		private readonly ActionFlowNodes $actions,
		private readonly BoundaryFlowNodes $boundary,
		private readonly ?CodeNodeInterface $code=null,
		private readonly ?WriteFileNodeInterface $writeFile=null,
		private readonly ?McpClientNodeInterface $mcpClient=null,
	) {

	}//end __construct()

	/**
	 * Register the built-ins.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof RegisterFlowNodesEvent) === false) {
			return;
		}

		foreach ($this->builtInNodes() as $node) {
			$event->registerNode(node: $node);
		}
	}//end handle()

	/**
	 * Every built-in node, in registration order: the core, action and boundary nodes, then each optional step that is bound.
	 *
	 * @return list<\OCA\OpenRegister\Service\Flow\IFlowNode> The nodes.
	 */
	private function builtInNodes(): array {
		$nodes = [...$this->core->nodes(), ...$this->actions->nodes(), ...$this->boundary->nodes()];
		foreach ([$this->code, $this->writeFile, $this->mcpClient] as $optional) {
			if ($optional !== null) {
				$nodes[] = $optional;
			}
		}

		return $nodes;
	}//end builtInNodes()
}//end class
