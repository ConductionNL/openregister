<?php

/**
 * Records each pass of a repeat step as a sub-step of that step.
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

use Closure;
use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowSubStep;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use Throwable;

/**
 * One pass as an open sub-step: what the source and the body record while it
 * runs become its children, so a page read by the source sits under its pass.
 */
final class IterationPassTrace {

	/**
	 * The step report, when the engine handed one.
	 *
	 * @var FlowStepReport|null
	 */
	private ?FlowStepReport $report;

	/**
	 * The pass being recorded.
	 *
	 * @var FlowSubStep|null
	 */
	private ?FlowSubStep $pass = null;

	/**
	 * Find the step report in the repeat step's context.
	 *
	 * @param array<string, mixed> $context The repeat step's context.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
	 */
	public function __construct(array $context) {
		$report = ($context[FlowStepReport::CONTEXT_KEY] ?? null);
		$this->report = null;
		if ($report instanceof FlowStepReport) {
			$this->report = $report;
		}
	}//end __construct()

	/**
	 * Open the sub-step of one pass: "Page n" when paging by cursor, else "Pass n".
	 *
	 * @param int                 $index  The pass number, from zero.
	 * @param FlowPageCursor|null $cursor The page cursor, when paging by cursor.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
	 */
	private function open(int $index, ?FlowPageCursor $cursor): void {
		if ($this->report === null) {
			return;
		}

		$name = 'Pass %d';
		$input = ['index' => $index];
		if ($cursor !== null) {
			$name = 'Page %d';
			$input['cursor'] = $cursor->current();
		}

		$this->pass = (new FlowSubStep(name: sprintf($name, ($index + 1))))->input(input: $input);
		$this->report->beginSubStep(step: $this->pass);
	}//end open()

	/**
	 * Run one pass as an open sub-step; an error closes it as failed (or skipped when suspended) and goes on.
	 *
	 * The pass closes itself through {@see self::close()} when it completes.
	 *
	 * @param int                 $index  The pass number, from zero.
	 * @param FlowPageCursor|null $cursor The page cursor, when paging by cursor.
	 * @param Closure             $pass   Runs the pass; returns its batch, or null when the loop ends.
	 *
	 * @return array|null What the pass returned.
	 *
	 * @throws Throwable What the pass threw.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
	 */
	public function record(int $index, ?FlowPageCursor $cursor, Closure $pass): ?array {
		$this->open(index: $index, cursor: $cursor);
		try {
			return $pass();
		} catch (Throwable $error) {
			$this->abort(error: $error);
			throw $error;
		}
	}//end record()

	/**
	 * Close the pass as completed, with how many items the source gave and the body returned.
	 *
	 * @param int                 $sourced  The items the source produced.
	 * @param int|null            $returned The items the body returned, or null when it did not run.
	 * @param FlowPageCursor|null $cursor   The page cursor, when paging by cursor.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
	 */
	public function close(int $sourced, ?int $returned, ?FlowPageCursor $cursor): void {
		if ($this->report === null || $this->pass === null) {
			return;
		}

		$this->pass->count(key: 'items', value: $sourced);
		if ($returned !== null) {
			$this->pass->count(key: 'out', value: $returned);
		}

		if ($cursor !== null) {
			$this->pass->output(output: ['next' => $cursor->nextCursor(), 'last' => ($cursor->hasNext() === false)]);
		}

		$this->pass->succeeded();
		$this->finish();
	}//end close()

	/**
	 * Close the pass on an error: failed, or skipped when the run was suspended.
	 *
	 * @param Throwable $error What stopped the pass.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
	 */
	private function abort(Throwable $error): void {
		if ($this->report === null || $this->pass === null) {
			return;
		}

		if ($error instanceof FlowSuspension) {
			$this->pass->skipped(reason: $error->getMessage());
			$this->finish();
			return;
		}

		$this->pass->failed(error: $error->getMessage());
		$this->finish();
	}//end abort()

	/**
	 * Record the pass and let go of it.
	 *
	 * @return void
	 */
	private function finish(): void {
		$this->report?->endSubStep();
		$this->pass = null;
	}//end finish()
}//end class
