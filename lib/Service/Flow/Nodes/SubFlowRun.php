<?php

/**
 * One call of a sub-flow step: the sub-flow, how the step is configured, and the parent run's context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunConstants;
use OCA\OpenRegister\Service\Flow\FlowRunOutcomeSummary;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowStepCounts;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowToken;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;

/**
 * One call of {@see SubFlowNode}.
 *
 * A run object (ADR-011 Rule 3): built by `execute()` once the sub-flow is
 * resolved, shared by the fan-out and the per-invocation helpers, and never
 * handed outside the node. It holds the parent's token, so a waited-on child
 * merges into the very instance the parent's later steps read.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final class SubFlowRun {

	/**
	 * Name the call.
	 *
	 * @param SubFlowTarget        $target  The resolved sub-flow, its id and the recursion stack.
	 * @param array<string, mixed> $config  The step configuration.
	 * @param array<string, mixed> $context The parent run's context.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function __construct(
		public readonly SubFlowTarget $target,
		public readonly array $config,
		public readonly array $context,
	) {
	}//end __construct()

	/**
	 * Whether the step calls the sub-flow once per item.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function fansOut(): bool {
		return ($this->config['fanOut'] ?? false) === true;
	}//end fansOut()

	/**
	 * A child run's context with the parent's token seeded into it as plain
	 * values, never as the parent's instance.
	 *
	 * @param array<string, mixed> $context The child run's context so far.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function withChildToken(array $context): array {
		$context[FlowToken::CONTEXT_KEY] = $this->parentToken()->all();
		// A waited child runs at once in this process; written as queued, the flow worker could run it too.
		$context[FlowRunQueueOptions::HELD_BY_CALLER] = (($this->config['wait'] ?? true) === true);

		return $context;
	}//end withChildToken()

	/**
	 * The items a child is seeded with: each record without the run's constants,
	 * which reach the child through its token.
	 *
	 * @param array $items The step's items.
	 *
	 * @return array The seed items.
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function seedItems(array $items): array {
		$constants = new FlowRunConstants();

		return $constants->strip(items: $items, constants: $constants->of(context: $this->context));
	}//end seedItems()

	/**
	 * Merge what a waited-on child gathered into the parent's token; the
	 * child wins on a conflicting key.
	 *
	 * @param FlowRun $child The finished child run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function absorb(FlowRun $child): void {
		$this->parentToken()->merge((array)(($child->getContext() ?? [])[FlowToken::CONTEXT_KEY] ?? []));
		$this->rollUp(child: $child);
	}//end absorb()

	/**
	 * Add a finished child's write outcomes to the step's report, so the parent's summary counts what its children wrote.
	 *
	 * The outcomes are added to what the step's report already holds, so the children of every
	 * pass of a repeat step add up in that step's report.
	 *
	 * @param FlowRun $child The finished child run.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-sub-flow-run-names-the-run-that-called-it-req-fesr-021
	 */
	private function rollUp(FlowRun $child): void {
		$report = ($this->context[FlowStepReport::CONTEXT_KEY] ?? null);
		if (($report instanceof FlowStepReport) === false) {
			return;
		}

		$summary = (new FlowRunOutcomeSummary())->summarize(log: (array)($child->getLog() ?? []));
		$reported = (array)($report->value(key: FlowWriteOutcomes::REPORT_KEY) ?? []);
		$report->put(key: FlowWriteOutcomes::REPORT_KEY, value: (new FlowWriteOutcomes())->sum(left: $reported, right: $summary['outcomes']));
		(new FlowStepCounts())->add(context: $this->context, counts: (array)($summary[FlowStepCounts::REPORT_KEY] ?? []));
	}//end rollUp()

	/**
	 * The parent's token: its own instance when the context carries one, so a
	 * waited-on child's values merge into what the parent's later steps read.
	 *
	 * @return FlowToken
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	private function parentToken(): FlowToken {
		$token = ($this->context[FlowToken::CONTEXT_KEY] ?? null);
		if ($token instanceof FlowToken === true) {
			return $token;
		}

		return (new FlowToken())->restore(stored: $token);
	}//end parentToken()
}//end class
