<?php

/**
 * The child run of a sub-flow step: queued against the parent's subject, run when the step waits.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-sub-flow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use RuntimeException;
use stdClass;

/**
 * Queues and, when the step waits, executes one child run of a sub-flow step.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final class SubFlowChildRuns {

	/**
	 * Constructor.
	 *
	 * @param FlowRunServiceInterface $runs Queues and executes the sub-run.
	 */
	public function __construct(
		private readonly FlowRunServiceInterface $runs,
	) {
	}//end __construct()

	/**
	 * One invocation of the sub-flow with the given items.
	 *
	 * @param SubFlowRun $run   The step's call: target, configuration and run context.
	 * @param array      $items The items to seed the child with.
	 *
	 * @return array What the child produced, or the input when fire-and-forget.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function invoke(SubFlowRun $run, array $items): array {
		$child = $this->queueChild(run: $run, childContext: $this->childContext(run: $run, items: $items));

		// Fire-and-forget: the child is queued against the subject and the step
		// carries on. The queued run starts from its subject, not from these
		// items — an independent flow, kicked off, not a function whose result we read.
		if (($run->config['wait'] ?? true) !== true) {
			return $items;
		}

		// Wait: run the sub-flow now, seeded with these items, and return what
		// it produced. It gets its own persisted run and trace, so a sub-flow
		// is as inspectable as a top-level one.
		$child = $this->runs->executePass(
			pass: new FlowRunPass(run: $child, flow: $run->target->flow, subject: new stdClass()),
			origin: new FlowRunOrigin(items: $items, startAt: null)
		);

		// The child ran to a stop; hand what it gathered back to the parent.
		// The parent's own token instance is merged into, so this is what
		// the parent's later steps read. The child wins on a conflicting key —
		// it ran later and is the more specific writer.
		$run->absorb(child: $child);
		$produced = $this->itemsFrom(run: $child, flowId: $run->target->flowId);

		return $this->resultOf(run: $run, items: ['in' => $items, 'out' => $produced]);
	}//end invoke()

	/**
	 * A waited step's items: the child's output, or with `keepItems` the step's own input.
	 *
	 * `keepItems` lets a later step read the records this step got (one per record)
	 * after the child finished, instead of whatever the child returns, such as one
	 * item per follower of a fanned-out upsert.
	 *
	 * @param SubFlowRun                                         $run   The step's call.
	 * @param array{in: array<int,array>, out: array<int,array>} $items The input and the child's output.
	 *
	 * @return array<int, array> The step's output items.
	 *
	 * @spec openspec/specs/flow-sub-flow/spec.md#requirement-a-waited-sub-flow-can-keep-its-own-items-req-sfk-001
	 */
	private function resultOf(SubFlowRun $run, array $items): array {
		if (($run->config['keepItems'] ?? false) === true) {
			return $items['in'];
		}

		return $items['out'];
	}//end resultOf()

	/**
	 * The context a child run starts with: the recursion stack, the parent's
	 * token as values, and — fanned out — its one record as the seed payload.
	 *
	 * @param SubFlowRun $run   The step's call: target, configuration and run context.
	 * @param array      $items The items the child is invoked for.
	 *
	 * @return array<string, mixed> The child run's context.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	private function childContext(SubFlowRun $run, array $items): array {
		$childCtx = $run->context;
		$childCtx[SubFlowNode::STACK_KEY] = $run->target->stack;

		// The child gets its OWN token, seeded with the parent's values rather
		// than the parent's instance. Sharing one instance would let a
		// fire-and-forget child write into a parent that has already moved on,
		// and nothing orders those two writes. Seeding as plain values is also
		// what the child's run persists and rehydrates, so the child sees a
		// token identical in shape to any other run's.
		$childCtx = $run->withChildToken(context: $childCtx);

		// Fanned out and NOT waiting: the queued child starts from its subject,
		// not from these items, so without this a per-object fan-out would queue
		// N identical runs that never see their object. `payload` is the seeding
		// path a subjectless run already uses, so the child reads its record as
		// the first item exactly as a waiting child would.
		if ($run->fansOut() === true && count($items) === 1) {
			$childCtx['payload'] = (array)($items[0][FlowItems::JSON] ?? []);
		}

		return $this->withPayloadReference(run: $run, childCtx: $childCtx);
	}//end childContext()

	/**
	 * A waited child without `fanOut` whose flow never reads `payload` gets a
	 * reference to its parent run instead of a copy of the parent's payload.
	 *
	 * Such a child is seeded from the step's items, so the copied payload only
	 * doubled what its run log stores (187 KB for 200 rows, measured in the
	 * archived change flow-run-log-size, task 7). A child whose trigger or
	 * expressions mention `payload` keeps it whole, as before.
	 *
	 * @param SubFlowRun           $run      The step's call: target, configuration and run context.
	 * @param array<string, mixed> $childCtx The child run's context so far.
	 *
	 * @return array<string, mixed> The child run's context.
	 *
	 * @spec openspec/changes/archive/2027-01-01-flow-child-payload-reference/specs/flow-sub-flow/spec.md#requirement-a-waited-child-that-does-not-read-payload-gets-a-reference-req-fcpr-001
	 */
	private function withPayloadReference(SubFlowRun $run, array $childCtx): array {
		if ($this->childKeepsPayload(run: $run, childCtx: $childCtx) === true) {
			return $childCtx;
		}

		unset($childCtx['payload']);
		$parent = ($run->context['runUuid'] ?? null);
		if (is_string($parent) === true && $parent !== '') {
			$childCtx['parentRunUuid'] = $parent;
		}

		return $childCtx;
	}//end withPayloadReference()

	/**
	 * Whether the child keeps the parent's payload: a fanned-out or fire-and-forget
	 * child, a context without one, or a child flow that reads it.
	 *
	 * @param SubFlowRun           $run      The step's call: target, configuration and run context.
	 * @param array<string, mixed> $childCtx The child run's context so far.
	 *
	 * @return bool True when the payload stays.
	 *
	 * @spec openspec/changes/archive/2027-01-01-flow-child-payload-reference/specs/flow-sub-flow/spec.md#requirement-a-waited-child-that-does-not-read-payload-gets-a-reference-req-fcpr-001
	 */
	private function childKeepsPayload(SubFlowRun $run, array $childCtx): bool {
		return $run->fansOut() === true
			|| ($run->config['wait'] ?? true) !== true
			|| array_key_exists('payload', $childCtx) === false
			|| (new SubFlowPayloadUse())->reads(flow: $run->target->flow) === true;
	}//end childKeepsPayload()

	/**
	 * Queue the child run against the parent's subject.
	 *
	 * @param SubFlowRun           $run          The step's call: target and run context.
	 * @param array<string, mixed> $childContext The child run's context.
	 *
	 * @return FlowRun The queued child run.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	private function queueChild(SubFlowRun $run, array $childContext): FlowRun {
		return $this->runs->queueRun(
			flowId: $run->target->flowId,
			options: new FlowRunQueueOptions(
				subject: $this->subjectDescriptor(context: $run->context),
				trigger: 'sub-flow',
				context: $childContext,
				// The child inherits the parent's ACTING identity, not its
				// provenance. Identity narrows along an invocation chain and never
				// widens (ADR-099): a sub-flow may do what its caller could do, and
				// nothing more. Passing `triggeredBy` here would hand the child the
				// identity that CAUSED the parent, which for a scheduled run is a
				// different — and possibly more privileged — user than the one the
				// parent was actually executing as.
				user: ($run->context['runAs'] ?? null)
			)
		);
	}//end queueChild()

	/**
	 * Read the sub-run's output items, raising when it did not complete cleanly.
	 *
	 * A completed sub-run hands its items back to the parent. A stopped, failed
	 * or dead-lettered one raises, so it reaches the parent as a step failure
	 * and is handled by the parent step's `onError` policy — exactly as if the
	 * failing work had been inline. A suspended sub-run is treated the same: a
	 * synchronous caller cannot wait indefinitely for a paused branch.
	 *
	 * @param FlowRun $run The finished sub-run.
	 * @param string $flowId The sub-flow id (for the message).
	 *
	 * @return array<int, array> The sub-run's output items.
	 *
	 * @throws RuntimeException When the sub-run did not complete.

	 */
	private function itemsFrom(FlowRun $run, string $flowId): array {
		// `stopped` is a SUCCESS terminal state, not a failure: it is what an
		// End node does — it halts the token deliberately. Accepting only
		// `completed` made a well-formed child unusable as a sub-flow, and the
		// engine REQUIRES an end node on every flow, so the two rules
		// contradicted each other: any child that satisfied the connectivity
		// check failed here with "did not complete (status: stopped)". Measured
		// on a paginated sync whose per-page child ended, correctly, at an End.
		$status = (string)$run->getStatus();
		$finished = [FlowRun::STATUS_COMPLETED, FlowRun::STATUS_STOPPED];
		if (in_array($status, $finished, true) === false) {
			$detail = '';
			if ($run->getError() !== null) {
				$detail = ': ' . $run->getError();
			}

			throw new RuntimeException(
				sprintf('Sub-flow "%s" did not complete (status: %s%s).', $flowId, $status, $detail)
			);
		}

		return FlowItems::normalise(value: ($run->getItems() ?? []));
	}//end itemsFrom()

	/**
	 * The subject descriptor to run the sub-flow against.
	 *
	 * A sub-flow is about the same object the parent run is about, so the
	 * parent's subject descriptor is carried through. Absent one (a flow with no
	 * subject), an empty descriptor is fine: a waited sub-flow is seeded with
	 * items, not the subject.
	 *
	 * @param array $context The run context.
	 *
	 * @return array<string, string|null> `{uuid, register, schema}`.
	 */
	private function subjectDescriptor(array $context): array {
		$subject = (array)($context['subject'] ?? []);

		return [
			'uuid' => ($subject['uuid'] ?? null),
			'register' => ($subject['register'] ?? null),
			'schema' => ($subject['schema'] ?? null),
		];

	}//end subjectDescriptor()
}//end class
