<?php

/**
 * Records the outcome of a direct-invoked flow node on its run.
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
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A direct-invoked node's result on its run: completed with its items and a
 * step row, or failed with the reason (a suspension is not supported there).
 *
 * Split from {@see FlowRunService}, which dispatches the node and hands the
 * output or the error here.
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
 */
final class FlowNodeCallOutcome {

	/**
	 * Constructor.
	 *
	 * @param FlowStepHistory $history The run's step history.
	 * @param LoggerInterface $logger  The logger.
	 */
	public function __construct(
		private readonly FlowStepHistory $history,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a single node that completed: its output, the completed status and its log entry.
	 *
	 * @param FlowNodeCallRun   $call   The run and the hop being recorded.
	 * @param array<int, mixed> $output What the node produced.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	public function complete(FlowNodeCallRun $call, array $output): void {
		$entry = $this->completedEntry(call: $call, output: $output);
		$run = $call->run;
		$run->setItems($output);
		$run->setStatus(FlowRun::STATUS_COMPLETED);
		$run->setLog(array_merge(($run->getLog() ?? []), [$entry]));
		$this->history->record(run: $run, entries: [$entry]);
	}//end complete()

	/**
	 * Record a single-node run that did not complete: a suspension the
	 * single-node path cannot honour, or a thrown failure.
	 *
	 * @param FlowNodeCallRun $call  The run and the hop being recorded.
	 * @param Throwable       $error What the dispatch threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	public function fail(FlowNodeCallRun $call, Throwable $error): void {
		if ($error instanceof FlowSuspension) {
			$this->failSuspendedNode(call: $call, suspension: $error);
			return;
		}

		$this->failThrownNode(call: $call, error: $error);
	}//end fail()

	/**
	 * The log entry of a single node that completed, with the step's report when it filed one.
	 *
	 * @param FlowNodeCallRun   $call   The hop being recorded, the items in and the node context.
	 * @param array<int, mixed> $output What the node produced.
	 *
	 * @return array<string, mixed> The log entry.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function completedEntry(FlowNodeCallRun $call, array $output): array {
		$entry = $call->hop->logEntry(status: 'completed', detail: ['itemsIn' => $call->itemsIn, 'itemsOut' => count($output)]);

		$report = ($call->context[FlowStepReport::CONTEXT_KEY] ?? null);
		if ($report instanceof FlowStepReport === true) {
			$detail = $report->take();
			if ($detail !== []) {
				$entry['report'] = $detail;
			}
		}

		return $entry;
	}//end completedEntry()

	/**
	 * Fail a run whose one node suspended — NOT SUPPORTED, deliberately, for
	 * now: this endpoint is a synchronous "run this and hand back the
	 * result" call — the contract the config-form-driven callers (a
	 * case-detail button) are built around. A node that suspends here has
	 * nothing to resume it: there is no graph position to wake into, only
	 * the one isolated hop this method ran. Reported as a clear failure
	 * rather than silently parking a run nothing will ever signal.
	 *
	 * @param FlowNodeCallRun $call       The run and the node that suspended, its type and start.
	 * @param FlowSuspension  $suspension What the node asked to wait for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function failSuspendedNode(FlowNodeCallRun $call, FlowSuspension $suspension): void {
		$run = $call->run;
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError(
			'This node suspended, which the direct-invoke endpoint does not '
			. 'support — it must complete synchronously: ' . $suspension->getMessage()
		);
		$run->setLog(array_merge(($run->getLog() ?? []), [$call->hop->logEntry(status: 'failed', detail: ['reason' => 'suspended-unsupported'])]));
	}//end failSuspendedNode()

	/**
	 * Fail a run whose one node threw.
	 *
	 * @param FlowNodeCallRun $call  The run and the node that threw, its type and start.
	 * @param Throwable       $error What the node threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	private function failThrownNode(FlowNodeCallRun $call, Throwable $error): void {
		$this->warnNodeFailed(call: $call, error: $error);

		$run = $call->run;
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError($error->getMessage());
		$run->setLog(array_merge(($run->getLog() ?? []), [$call->hop->logEntry(status: 'failed', detail: ['error' => $error->getMessage()])]));
	}//end failThrownNode()

	/**
	 * Log a direct-invoked node that threw.
	 *
	 * @param FlowNodeCallRun $call  The run and the node that threw.
	 * @param Throwable       $error What the node threw.
	 *
	 * @return void
	 */
	private function warnNodeFailed(FlowNodeCallRun $call, Throwable $error): void {
		$this->logger->warning(
			message: '[FlowNodeCallOutcome] Direct-invoked node failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'run' => $call->run->getUuid(),
				'node' => $call->hop->nodeId,
				'error' => $error->getMessage(),
			]
		);
	}//end warnNodeFailed()
}//end class
