<?php

/**
 * FlowInvokableStep
 *
 * Finds a node's authored step in a flow's published graph, and the
 * registered node of a type when that type opted in to direct invocation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowPublishedGraphInterface;
use OCA\OpenRegister\Service\Flow\IFlowDirectlyInvokable;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use Throwable;

/**
 * The published step of a node and its directly invokable node type.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
 */
final class FlowInvokableStep {

	/**
	 * Constructor.
	 *
	 * @param FlowPublishedGraphInterface $publishedGraphs Resolves a flow's published graph.
	 * @param FlowNodeRegistryInterface   $nodes           The registered node types.
	 */
	public function __construct(
		private readonly FlowPublishedGraphInterface $publishedGraphs,
		private readonly FlowNodeRegistryInterface $nodes,
	) {
	}//end __construct()

	/**
	 * The node's authored step in the flow's published graph.
	 *
	 * A flow with no published version at all answers null, folded into the
	 * SAME 404 a missing node id gets rather than a distinct "not published"
	 * answer — distinguishing them would let a caller probe whether a flow has
	 * ever been published, which is not this endpoint's business to reveal.
	 *
	 * @param string $flowId The flow's uuid.
	 * @param string $nodeId The node's id.
	 *
	 * @return array<string, mixed>|null The authored step, or null when unpublished or absent.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
	 */
	public function publishedStepOf(string $flowId, string $nodeId): array|null {
		$graph = $this->publishedGraphs->graphOf(flowId: $flowId);
		if ($graph === null) {
			return null;
		}

		return $this->publishedStep(graph: $graph, nodeId: $nodeId);
	}//end publishedStepOf()

	/**
	 * The registered node of this type, when it opted in to direct invocation.
	 *
	 * THE OPT-IN. A node type that has not implemented this is refused
	 * identically to a node id that does not exist at all (spec.md's own
	 * scenario) — there is no oracle for "exists but not invokable this
	 * way" versus "no such node".
	 *
	 * @param string $type The node type.
	 *
	 * @return IFlowNode|null The node, or null when unknown or not invokable this way.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
	 */
	public function invokableNode(string $type): IFlowNode|null {
		try {
			$node = $this->nodes->get(type: $type);
		} catch (Throwable $e) {
			return null;
		}

		if (($node instanceof IFlowDirectlyInvokable) === false) {
			return null;
		}

		return $node;
	}//end invokableNode()

	/**
	 * The first step of the published graph with this node id.
	 *
	 * @param array  $graph  The published graph.
	 * @param string $nodeId The node's id.
	 *
	 * @return array<string, mixed>|null The authored step, or null when the graph has none.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
	 */
	private function publishedStep(array $graph, string $nodeId): array|null {
		foreach ((array)($graph['nodes'] ?? []) as $candidate) {
			if ((string)($candidate['id'] ?? '') === $nodeId) {
				return $candidate;
			}
		}

		return null;
	}//end publishedStep()
}//end class
