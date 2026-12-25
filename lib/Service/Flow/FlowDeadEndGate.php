<?php

/**
 * Refuses to queue a run whose graph has a node its token cannot leave.
 *
 * Split out of {@see FlowRunVersionPin}, which decides which graph a run walks;
 * this class judges that graph.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowMapperInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Judges the graph a run is about to walk, and refuses a dead end.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowDeadEndGate {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the flow mapper and the node preflight on first use.
	 * @param LoggerInterface    $logger    Logs a refusal.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse a test run whose draft has a node its token cannot leave.
	 *
	 * An unpinned test run walks the flow's editable head, so the head is the
	 * graph that must be sound. A flow that cannot be loaded is left to the
	 * downstream not-found handling, as in refuse().
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return void
	 *
	 * @throws FlowDeadEnd When a non-terminal node of the draft has no outgoing edge.
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function refuseInDraft(string $flowId): void {
		try {
			$flow = $this->container->get(FlowMapperInterface::class)->findByUuid($flowId);
		} catch (Throwable $e) {
			return;
		}

		$this->refuse(
			flowId: $flowId,
			graph: ['nodes' => (array)($flow->getNodes() ?? []), 'edges' => (array)($flow->getEdges() ?? [])]
		);

	}//end refuseInDraft()

	/**
	 * Refuse a graph that has a node its token cannot leave.
	 *
	 * 🔑 JUDGES THE GRAPH IT IS GIVEN — the version being pinned — never the
	 * flow's editable head. Judging the head would let a half-authored draft
	 * refuse runs of a sound published version, and let a repaired draft mask
	 * a dead end in the version actually going live.
	 *
	 * The flow's own status is still written, because that is the surface an
	 * author looks at, and a refusal nobody can see is a refusal that reads as
	 * "nothing happened".
	 *
	 * @param string     $flowId The flow uuid.
	 * @param array|null $graph  The graph of the version being pinned, or null.
	 *
	 * @return void
	 *
	 * @throws FlowDeadEnd When a non-terminal node has no outgoing edge.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function refuse(string $flowId, ?array $graph): void {
		if ($graph === null) {
			// Not a dead end, and it must not be reported as one: the advancer
			// fails the run naming the version, which is the accurate error.
			return;
		}

		try {
			$mapper = $this->container->get(FlowMapperInterface::class);
			$preflight = $this->container->get('OCA\OpenRegister\Service\Flow\FlowNodePreflight');
			$flow = $mapper->findByUuid($flowId);
		} catch (Throwable $e) {
			// A flow we cannot load is not a flow we can judge — `findByUuid()`
			// throws rather than returning null. Queueing proceeds and the
			// existing not-found handling downstream reports it; inventing a
			// dead-end refusal here would blame the document for a lookup
			// failure.
			return;
		}

		$deadEnds = (new FlowDeadEndSteps(preflight: $preflight))->inGraph(graph: $graph);
		$refusal = (new FlowDeadEndVerdict(mapper: $mapper, flow: $flow))->record(deadEnds: $deadEnds);
		$this->refuseQueueing(flowId: $flowId, refusal: $refusal);

	}//end refuse()

	/**
	 * Log a dead-end refusal, then throw it; nothing when there is none.
	 *
	 * @param string           $flowId  The flow uuid.
	 * @param FlowDeadEnd|null $refusal The refusal, or null for a sound graph.
	 *
	 * @return void
	 *
	 * @throws FlowDeadEnd When there is a refusal.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function refuseQueueing(string $flowId, ?FlowDeadEnd $refusal): void {
		if ($refusal === null) {
			return;
		}

		$this->logger->warning(
			message: '[FlowRunVersionPin] Refused to queue a flow with a dead end',
			context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flowId, 'nodes' => $refusal->getNodeIds()]
		);

		throw $refusal;
	}//end refuseQueueing()
}//end class
