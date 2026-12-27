<?php

/**
 * One pass of a repeat step: its context and, when paging by cursor, the page it reads.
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
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowPageCursor;

/**
 * The context a pass runs in, the page it reads, and the sub-step that records it.
 */
final class IterationPass {

	/**
	 * Records this pass as a sub-step of the repeat step.
	 *
	 * @var IterationPassTrace
	 */
	public readonly IterationPassTrace $trace;

	/**
	 * Describe the pass.
	 *
	 * @param array<string, mixed> $context The pass's context, `iteration` included.
	 * @param FlowPageCursor|null  $cursor  The page this pass reads, when paging by cursor.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
	 */
	public function __construct(
		public readonly array $context,
		public readonly ?FlowPageCursor $cursor,
	) {
		$this->trace = new IterationPassTrace(pass: $this);
	}//end __construct()

	/**
	 * The pass number, from zero.
	 *
	 * @return int The index.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
	 */
	public function index(): int {
		return (int)($this->context['iteration']['index'] ?? 0);
	}//end index()

	/**
	 * Whether the source of this pass runs against the items that entered the loop: on the first pass,
	 * and on every pass when paging by cursor, so the source renders the same query on every page.
	 *
	 * @return bool True when it does.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function carriesInput(): bool {
		return $this->cursor !== null || $this->index() === 0;
	}//end carriesInput()

	/**
	 * The context the source runs in: paging by cursor, it alone gets the cursor.
	 *
	 * @return array<string, mixed> The source's context.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function sourceContext(): array {
		$context = $this->context;
		if ($this->cursor !== null) {
			$context[FlowPageCursor::CONTEXT_KEY] = $this->cursor;
		}

		return $context;
	}//end sourceContext()
}//end class
