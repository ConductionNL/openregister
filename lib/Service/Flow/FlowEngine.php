<?php

/**
 * The OpenRegister flow engine.
 *
 * OpenRegister is the only home for a flow engine in this fleet (ADR-022,
 * ADR-065): leaf apps consume this rather than growing their own. openconnector,
 * procest and openbuild are consumers, not owners.
 *
 * The execution core is symfony/workflow — a Petri net, chosen because it is a
 * superset of both flow models this fleet already has (ADR-065). What Symfony
 * does NOT provide, and what therefore lives here, is everything that makes a
 * run real: persistence of the marking, a run lifecycle, an append-only trace,
 * and a per-step error policy. Those are ported from openconnector's
 * FlowRunnerService, which had them right.
 *
 * This class is deliberately ignorant of what a step *does*. Side effects are
 * dispatched through a FlowStepDispatcher supplied by the caller, so the engine
 * can be unit-tested without a Nextcloud container and so a consuming app can
 * contribute its own step types without touching the engine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\Workflow;

/**
 * Runs a stored flow document to completion, or until it can go no further.
 *
 * It builds the workflow of a run and hands it to one of two walks: FlowSingleWalker for the
 * single in-memory stream every unit test and the flow tester use, and FlowStreamPassWalker
 * for the persisted streams a worker pass walks.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
class FlowEngine {

	/**
	 * Run states, ported from openconnector's flow_run lifecycle.
	 */
	public const STATUS_COMPLETED = 'completed';

	public const STATUS_STOPPED = 'stopped';

	public const STATUS_DEAD_LETTER = 'dead_letter';

	public const STATUS_FAILED = 'failed';

	/**
	 * The run has enabled work nobody took this pass — a claim was refused, or
	 * a join became enabled by the last commit — and the next pass drains it.
	 * Only produced by the stream walk; a single in-memory stream never
	 * contends with anyone.
	 */
	public const STATUS_QUEUED = 'queued';

	/**
	 * How many items of a step's input and output the run log keeps.
	 *
	 * Small on purpose. The log answers "what shape was this, and did it look
	 * right" — a question the first few items settle — not "give me the data",
	 * which is what the objects themselves are for. A larger window would put a
	 * synchronisation's whole payload into a record kept for months.
	 *
	 * @var integer
	 */
	public const LOG_ITEM_SAMPLE = 5;

	/**
	 * The run stopped mid-graph and will be resumed.
	 *
	 * Distinct from `stopped`, which is terminal. A suspended run keeps its
	 * marking and its items, and the marking is exactly what makes resuming
	 * cheap: the run picks up where it was instead of replaying side effects
	 * it already performed.
	 */
	public const STATUS_SUSPENDED = 'suspended';

	/**
	 * Per-step error policies, ported from openconnector's `onError`.
	 */
	public const ON_ERROR_STOP = FlowErrorPolicy::STOP;

	public const ON_ERROR_CONTINUE = FlowErrorPolicy::CONTINUE;

	public const ON_ERROR_DEAD_LETTER = FlowErrorPolicy::DEAD_LETTER;

	/**
	 * Hard ceiling on transitions fired in one run.
	 *
	 * A Petri net expresses loops, so a user-drawn cycle can run forever. This is
	 * a backstop against a graph that never settles, not a business rule: hitting
	 * it is a failure, reported as one, not a silent truncation.
	 */
	public const MAX_TRANSITIONS = 1000;

	/**
	 * The stream walk a worker pass uses.
	 *
	 * @var FlowStreamPassWalker
	 */
	private readonly FlowStreamPassWalker $streamWalk;

	/**
	 * The single in-memory walk.
	 *
	 * @var FlowSingleWalker
	 */
	private readonly FlowSingleWalker $singleWalk;

	/**
	 * Constructor.
	 *
	 * $services comes after $oversight, and is defaulted: unit tests construct
	 * the engine positionally and one passes the oversight registry third.
	 *
	 * @param FlowDefinitionBuilder $builder The document -> Petri-net translator.
	 * @param LoggerInterface $logger The logger.
	 * @param FlowOversightRegistry|null $oversight The pre-hop gate. Nullable so the
	 *                                              engine stays unit-testable without a
	 *                                              container; absent, nothing objects,
	 *                                              exactly as an empty registry does.
	 * @param FlowEngineServices $services The router, the item placement, the
	 *                                     optional attribution stack and the
	 *                                     optional mootness hook.
	 */
	public function __construct(
		private readonly FlowDefinitionBuilder $builder,
		private readonly LoggerInterface $logger,
		private readonly ?FlowOversightRegistry $oversight = null,
		private readonly FlowEngineServices $services=new FlowEngineServices(),
	) {
		$parts = new FlowWalkParts(services: $services, logger: $logger, oversight: $oversight);
		$this->streamWalk = new FlowStreamPassWalker(parts: $parts);
		$this->singleWalk = new FlowSingleWalker(parts: $parts);
	}//end __construct()

	/**
	 * Run a flow document.
	 *
	 * Fires enabled transitions until none remain. Where several are enabled at
	 * once the first is taken, so ordering is the author's (declaration order),
	 * not ours — a genuinely concurrent net is expressed as a split, not as a
	 * race between edges.
	 *
	 * The data channel is an item LIST ({@see FlowItems}), threaded from step to
	 * step. `$subject` is not that data: it carries the Petri-net marking and
	 * names what the run is about. A run with no explicit seed starts from one
	 * item built out of the subject, so a flow that never fans out behaves
	 * exactly like the single-object model this replaces.
	 *
	 * `$startAt` runs the flow from a chosen node instead of its start — n8n's
	 * "run from here". The seed items land on that node, and the steps before it
	 * do not run; an author pins their output ({@see FlowItemPlacement::pinnedItems()}) and
	 * re-runs only the part being worked on. It is the initial place overridden,
	 * so a resume — whose marking is already mid-graph and comes from the store —
	 * is unaffected.
	 *
	 * The flow, the marking store, the subject, the dispatcher, the run-level
	 * context and the per-run stream collaborator travel together in
	 * `$start` ({@see FlowRunStart}); a null stream collaborator walks a single
	 * in-memory stream exactly as before — a flow with one stream IS the run.
	 *
	 * @param FlowRunStart       $start  The flow, its collaborators, the context and the streams.
	 * @param FlowRunOrigin|null $origin Seed items (default: one item from the subject) and the node to start
	 *                                   from (default: the flow's own start).
	 *
	 * @return array The run result: `{status, log: [], context: [], items: []}`.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function run(FlowRunStart $start, ?FlowRunOrigin $origin=null): array {
		$begun = $start->startingAt(node: $origin?->startAt);
		$begun->items = ($origin->items ?? FlowItems::fromSubject(subject: $start->subject));

		return $this->startRun(start: $begun);
	}//end run()

	/**
	 * Build the workflow of a run and walk it.
	 *
	 * @param FlowRunStart $start What the run starts from.
	 *
	 * @return array The run result.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function startRun(FlowRunStart $start): array {
		try {
			$definition = $this->builder->build(flow: $start->flow);
		} catch (InvalidArgumentException $e) {
			return $this->refuseMalformedFlow(start: $start, error: $e);
		}

		$workflow = new Workflow(definition: $definition, markingStore: $start->store, name: (string)($start->flow['id'] ?? 'flow'));
		$start->placeItems = $this->services->placement->seedRun(start: $start, workflow: $workflow);

		if ($start->streams !== null) {
			return $this->streamWalk->walkStreams(pass: $start->streamPass(workflow: $workflow, streams: $start->streams));
		}

		return $this->singleWalk->walkSingle(pass: $start->walkPass(workflow: $workflow));
	}//end startRun()

	/**
	 * A malformed document is the author's error and must be visible.
	 *
	 * Unlike x-openregister-flows, this engine does not swallow.
	 *
	 * @param FlowRunStart             $start What the run starts from.
	 * @param InvalidArgumentException $error What the builder refused.
	 *
	 * @return array The failed run result.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	private function refuseMalformedFlow(FlowRunStart $start, InvalidArgumentException $error): array {
		$this->logger->warning(
			message: '[FlowEngine] Refusing to run a malformed flow',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);

		return $start->refused(error: $error->getMessage());
	}//end refuseMalformedFlow()

}//end class
