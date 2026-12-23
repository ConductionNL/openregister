<?php

/**
 * One run of a repeat step: the invocation being repeated and the dispatcher
 * every pass runs its source and body through.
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
 * @spec openspec/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;

/**
 * The state every pass of one repeat step shares.
 *
 * @spec openspec/specs/flow-iteration/spec.md
 */
final class IterationRun {
	/**
	 * The page the latest pass read, when paging by cursor.
	 *
	 * @var FlowPageCursor|null
	 */
	private ?FlowPageCursor $page = null;

	/**
	 * Runs the source and the body steps: a dry-run's own dispatcher when it handed one over.
	 *
	 * @var FlowStepDispatcher
	 */
	public readonly FlowStepDispatcher $dispatcher;

	/**
	 * Describe the run.
	 *
	 * @param NodeInvocation     $step       The items that entered the loop, the step configuration and the run metadata.
	 * @param FlowStepDispatcher $dispatcher Runs the source and the body steps, unless a dry-run handed over its own.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	public function __construct(
		public readonly NodeInvocation $step,
		FlowStepDispatcher $dispatcher,
	) {
		$handed = ($step->context[FlowStepDispatcher::HANDED_CONTEXT_KEY] ?? null);
		$this->dispatcher = match (true) {
			$handed instanceof FlowStepDispatcher => $handed,
			default => $dispatcher,
		};
	}//end __construct()

	/**
	 * The source step that produces each batch.
	 *
	 * @return array The source step.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	public function source(): array {
		return (array)$this->step->config['source'];
	}//end source()

	/**
	 * The chain of steps every batch runs through.
	 *
	 * @return array The body steps.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	public function body(): array {
		return (array)$this->step->config['body'];
	}//end body()

	/**
	 * The most passes the loop may make.
	 *
	 * @return int The limit.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	public function maxIterations(): int {
		return (int)($this->step->config['maxIterations'] ?? IterateNode::DEFAULT_MAX_ITERATIONS);
	}//end maxIterations()

	/**
	 * Whether the loop ends quietly, keeping what it gathered, when it reaches its limit.
	 *
	 * @return bool True for `onLimit: stop`.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	public function stopsAtLimit(): bool {
		return (string)($this->step->config['onLimit'] ?? IterateNode::ON_LIMIT_FAIL) === IterateNode::ON_LIMIT_STOP;
	}//end stopsAtLimit()

	/**
	 * Start the next pass; paging by cursor, it reads the page the previous pass named.
	 *
	 * @param int $index The pass number, from zero.
	 *
	 * @return IterationPass The pass.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function pass(int $index): IterationPass {
		$context = $this->step->context;
		$context['iteration'] = [
			'index' => $index,
			'first' => ($index === 0),
		];

		$this->page = $this->nextPage();
		if ($this->page !== null) {
			$context['iteration']['cursor'] = $this->page->current();
		}

		return new IterationPass(context: $context, cursor: $this->page);
	}//end pass()

	/**
	 * Whether another pass may read a page: always when paging by index, else when the source named one.
	 *
	 * @return bool True when the loop goes on.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function hasMorePages(): bool {
		return $this->page === null || $this->page->hasNext();
	}//end hasMorePages()

	/**
	 * The cursor of the next page, or null when paging by index.
	 *
	 * @return FlowPageCursor|null The cursor.
	 */
	private function nextPage(): ?FlowPageCursor {
		if ((string)($this->step->config['paging'] ?? IterateNode::PAGING_INDEX) !== IterateNode::PAGING_CURSOR) {
			return null;
		}

		return new FlowPageCursor(current: $this->page?->nextCursor());
	}//end nextPage()
}//end class
