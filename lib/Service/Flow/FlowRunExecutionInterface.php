<?php

/**
 * FlowRunExecutionInterface: executing the passes and nodes of a flow run.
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

use OCA\OpenRegister\Db\FlowRun;

/**
 * Execute a pass, advance a branch, run one node and seed the items a loop walks.
 */
interface FlowRunExecutionInterface {

	/**
	 * Execute (or continue) a run to its next stopping point.
	 *
	 * Called by the queue worker, never by a trigger. Returns the run in
	 * whatever state the walk left it: terminal, or suspended and resumable.
	 *
	 * @param FlowRunPass   $pass   The run to advance, the flow document and the object the run is about.
	 * @param FlowRunOrigin $origin Items and node to start from (run-from-here); ignored when resuming.
	 *
	 * @return FlowRun The updated run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowToken::fromArray is a stateless
	 * rehydrator for a value object; injecting a factory to call it would add a
	 * dependency without removing any coupling.
	 */
	public function executePass(FlowRunPass $pass, FlowRunOrigin $origin): FlowRun;

	/**
	 * Advance ONE stream of a run in the calling request, within a budget.
	 *
	 * ADR-098 D9's advance budget follows the token: completing a task on one
	 * branch may advance THAT branch — taking claims exactly as a worker does,
	 * bounded by the ceiling, per-firing oversight and the runtime budget —
	 * while its siblings are untouched. A sibling's claim ends the advance
	 * and returns the run as it stands; the queue does the rest.
	 *
	 * `$budget` is `0` (nothing; the run is left queued), a count, or `"all"`
	 * (bounded by the same three things a worker is).
	 *
	 * @param FlowRunPass       $pass    The run, already resolved and pinned, its flow document and subject.
	 * @param FlowStreamAdvance $advance The completing branch and its budget (`0`, `N`, or `"all"`).
	 *
	 * @return FlowRun The run as it stands after the advance.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-completions-advance-budget-must-apply-to-the-completing-branch
	 */
	public function advanceBranch(FlowRunPass $pass, FlowStreamAdvance $advance): FlowRun;

	/**
	 * Run exactly ONE named node of a queued run's published graph, and stop.
	 *
	 * The mode or-flow-run-node's tasks.md asked for, distinct from
	 * {@see executePass()}'s `startAt`: `startAt` still walks the WHOLE graph
	 * onward from a chosen node, following every real edge, join and loop it
	 * meets. This does not walk at all — it dispatches the one named step
	 * directly through {@see RegistryStepDispatcher}, exactly the way
	 * {@see FlowEngine} would for that one hop, and records the result. There
	 * is deliberately no engine-level graph traversal here: a node invoked
	 * this way is being asked to do its own work in isolation, not to hand
	 * off to whatever it happens to point at in its authoring graph — routing
	 * output onward would silently run MORE of the flow than the caller was
	 * authorized (RN-1) to run.
	 *
	 * The queued run this expects came from {@see queueRun()} with
	 * `trigger: FlowRunService::TRIGGER_DIRECT_NODE`, so it already carries a resolved
	 * attribution and a version pin exactly like any other dispatch — a
	 * direct-invoked node still needs to know WHOSE rights it writes with and
	 * WHICH published graph it belongs to.
	 *
	 * The node to run is the one the run was queued for, named in its context
	 * under {@see self::NODE_ID_CONTEXT_KEY}.
	 *
	 * @param FlowRunPass $pass   The queued run, the flow document (used only to resolve the published pin)
	 *                            and the subject object the node acts on.
	 * @param array       $config The caller's config, overlaid on the published step's config after
	 *                      pinning (caller keys win). The pin replaces the graph's nodes, so
	 *                      this is the only way a picker's choice reaches the node.
	 *
	 * @return FlowRun The updated run: COMPLETED with the node's output items,
	 *                 or FAILED with the node's exception recorded. Never
	 *                 SUSPENDED — see {@see failSuspendedNode()}.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
	 * @spec openspec/specs/flow-run-node/spec.md#scenario-the-callers-config-reaches-the-node
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::fromSubject/normalise are
	 * stateless value normalisers, the same ones executePass() calls under the same
	 * suppression reasoning already given there: injecting a factory to call
	 * them would add a dependency without removing any coupling.
	 */
	public function runNode(FlowRunPass $pass, array $config = []): FlowRun;

	/**
	 * The items a run starts from, read from a seed exactly as a caller sent it.
	 *
	 * A test run may be seeded by hand; what arrives is whatever the request
	 * carried. Anything that is not an item list (or one item) yields none.
	 *
	 * @param mixed $value The seed as sent.
	 *
	 * @return array<int, array<string, mixed>> The well-formed items.
	 *
	 * @spec openspec/specs/flow-partial-run/spec.md
	 */
	public function seedItemsFrom(mixed $value): array;
}//end interface
