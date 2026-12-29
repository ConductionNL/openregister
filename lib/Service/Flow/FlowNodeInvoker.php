<?php

/**
 * OpenRegister FlowNodeInvoker
 *
 * Calls a flow node in whichever form it implements.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Compat\ImplementationForm;
use RuntimeException;

/**
 * Runs a flow node written in either published form.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final class FlowNodeInvoker {

	/**
	 * Constructor
	 *
	 * @param ImplementationForm $form Tells the two forms apart.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function __construct(
		private readonly ImplementationForm $form=new ImplementationForm(),
	) {
	}//end __construct()

	/**
	 * Run the node on its input items.
	 *
	 * @param IFlowNode    $node The node.
	 * @param FlowNodeCall $call The input items, the step's configuration and the run-level context.
	 *
	 * @return array The output items.
	 *
	 * @throws RuntimeException When the node declares no execute().
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function execute(IFlowNode $node, FlowNodeCall $call): array {
		// A run that suppresses events writes quietly in every node it calls.
		return (array)(new FlowRunEvents())->around(context: $call->context, operation: fn (): array => $this->invoke(node: $node, call: $call));
	}//end execute()

	/**
	 * Call the node's execute() in the form it declares.
	 *
	 * @param IFlowNode    $node The node.
	 * @param FlowNodeCall $call The items, config and context.
	 *
	 * @return array The output items.
	 *
	 * @throws RuntimeException When the node declares no execute().
	 */
	private function invoke(IFlowNode $node, FlowNodeCall $call): array {
		if ($node instanceof ICallFlowNode) {
			return $node->execute($call);
		}

		if ($node instanceof ILegacyFlowNode) {
			return $node->execute($call->items, $call->config, $call->context);
		}

		return $this->executeUndeclared(node: $node, call: $call);
	}//end invoke()

	/**
	 * Call a node that implements neither call interface, in the shape its own execute() declares.
	 *
	 * @param IFlowNode    $node The node.
	 * @param FlowNodeCall $call The call.
	 *
	 * @return array The node's output items.
	 *
	 * @throws RuntimeException When the node has no execute() at all.
	 */
	private function executeUndeclared(IFlowNode $node, FlowNodeCall $call): array {
		if (method_exists($node, 'execute') === false) {
			throw new RuntimeException(sprintf('Flow node %s declares no execute().', $node::class));
		}

		$execute = [$node, 'execute'];
		if ($this->form->takesObject(target: [$node, 'execute'], parameterClass: FlowNodeCall::class) === true) {
			return $execute($call);
		}

		return $execute($call->items, $call->config, $call->context);
	}//end executeUndeclared()
}//end class
