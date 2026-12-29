<?php

/**
 * Advance one queued run to wherever it can get to.
 *
 * Extracted from FlowRunWorker so the SAME code path serves both ways a run is
 * driven: the background worker draining the queue, and a synchronous run that
 * executes inline and answers with the finished run.
 *
 * That sharing is the point. A separate inline implementation would be a second
 * engine entry point that drifts — it would resolve the flow, the subject and
 * the payload seed slightly differently, and a flow would behave one way when a
 * human pressed Run and another way when cron picked it up.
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
use OCA\OpenRegister\Db\FlowRunWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessRevealAuditInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealingProcess;
use Throwable;

/**
 * Resolves what a run needs and hands it to the engine.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunAdvancer implements FlowRunAdvancerInterface {
	/**
	 * Persists a run that cannot proceed.
	 *
	 * @var FlowRunWriterInterface
	 */
	private readonly FlowRunWriterInterface $mapper;

	/**
	 * Records, once per pass, that the run revealed audited values.
	 *
	 * @var ProcessRevealAuditInterface|null
	 */
	private readonly ?ProcessRevealAuditInterface $processAudit;

	/**
	 * Resolves the flow and its subject, executes the run and logs.
	 *
	 * @var FlowExecution
	 */
	private readonly FlowExecution $execution;

	/**
	 * Resolves what a run walks.
	 *
	 * @var FlowRunPassResolver
	 */
	private readonly FlowRunPassResolver $passes;

	/**
	 * Constructor.
	 *
	 * @param FlowRunAdvanceRecording $recording The run store and the reveal audit.
	 * @param FlowExecution           $execution Resolves the flow and its subject, executes the run and logs.
	 */
	public function __construct(FlowRunAdvanceRecording $recording, FlowExecution $execution) {
		$this->mapper       = $recording->mapper;
		$this->processAudit = $recording->processAudit;
		$this->execution    = $execution;
		$this->passes       = new FlowRunPassResolver(resolvers: $execution->resolvers);
	}//end __construct()

	/**
	 * Advance one run, never letting its failure stop a batch.
	 *
	 * @param FlowRun $run The run to advance.
	 * @param boolean $rethrow Whether to rethrow instead of swallowing. The
	 *                         worker swallows so one poisoned run cannot stop
	 *                         the queue; a synchronous caller wants the error,
	 *                         because it is answering a request about THIS run.
	 *
	 * @return FlowRun The run, in whatever state it reached.
	 *
	 * @throws Throwable When $rethrow is true and the run could not be advanced.
	 *
	 * FlowItems::item is a pure value constructor with no state to inject; a
	 * factory collaborator would add a dependency to say the same thing.
	 *
	 * $rethrow selects who handles a failure, not what the method does. The cron
	 * worker must swallow and record it so one bad run cannot stop the queue; a
	 * synchronous run must let it out so the caller's HTTP response can carry it.
	 * Splitting that into two methods would duplicate the whole advance path to
	 * vary its final catch block.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	#[\Override]
	public function advance(FlowRun $run, bool $rethrow = false): FlowRun {
		try {
			return $this->advancePinned(run: $run);
		} catch (Throwable $e) {
			$this->logAdvanceFailure(run: $run, error: $e);

			if ($rethrow === true) {
				throw $e;
			}

			return $run;
		}//end try
	}//end advance()

	/**
	 * Resolve the run's pass and execute it, or fail the run when it cannot be resolved.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return FlowRun The run after the pass.
	 */
	private function advancePinned(FlowRun $run): FlowRun {
		$pass = $this->passes->resolvedPass(run: $run);
		if (is_string($pass) === true) {
			return $this->failRun(run: $run, error: $pass);
		}

		// 🔴 THE PIN. The pass carries the LIVE flow definition — which is
		// correct for authorization (a revoked owner must stop the next
		// hop) and wrong for the graph. A run parked on a human step for a
		// week must finish the flow it started, not the one its author has
		// since edited. So the graph, and only the graph, comes from the
		// version this run was pinned to at queue time.
		// The pin itself is enforced inside FlowRunService::execute(), which
		// every path into the engine goes through. Checking it here as well
		// would be a second copy of the rule — and the two would drift.

		$seed = $this->payloadSeed(pass: $pass);

		return $this->asRevealingProcess(
			run: $run,
			operation: fn (): FlowRun => $this->execution->runner->executePass(pass: $pass, origin: new FlowRunOrigin(items: $seed))
		);
	}//end advancePinned()

	/**
	 * Mark a run failed with a reason and store it.
	 *
	 * @param FlowRun $run   The run.
	 * @param string  $error Why it cannot advance.
	 *
	 * @return FlowRun The failed run.
	 */
	private function failRun(FlowRun $run, string $error): FlowRun {
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError($error);
		$this->mapper->update($run);
		return $run;
	}//end failRun()

	/**
	 * The first item of a run that walks its payload, or null when it walks an object.
	 *
	 * A subjectless run walks over a bare holder and is seeded from its
	 * payload instead of an object: a non-object trigger (a file, a user) puts
	 * what it is about under `payload` on the run context, and that becomes the
	 * first item, so the flow reads a file's path or a user's id exactly as it
	 * would an object's fields. A subject that named an object but could not be
	 * re-resolved (a deletion) takes the same path, on the same payload slot.
	 *
	 * @param FlowRunPass $pass The resolved pass.
	 *
	 * @return array|null The seed items, or null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::item is a pure value constructor.
	 */
	private function payloadSeed(FlowRunPass $pass): ?array {
		$payload = (array)(($pass->run->getContext() ?? [])['payload'] ?? []);
		if ($payload === [] || $this->passes->walksPayload(pass: $pass) === false) {
			return null;
		}

		return [FlowItems::item(json: $payload)];
	}//end payloadSeed()

	/**
	 * Log a run that could not be advanced.
	 *
	 * @param FlowRun   $run   The run.
	 * @param Throwable $error What stopped it.
	 *
	 * @return void
	 */
	private function logAdvanceFailure(FlowRun $run, Throwable $error): void {
		$this->execution->logger->error(
			message: '[FlowRunAdvancer] Failed to advance a run',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'run' => $run->getUuid(),
				'error' => $error->getMessage(),
			]
		);
	}//end logAdvanceFailure()

	/**
	 * Advance ONE stream of a suspended run in the calling request, within a budget.
	 *
	 * The completion side of a user task (flow-user-task-node, ADR-098 D9): the
	 * task on one branch was answered, and THAT branch may continue for the
	 * node's budget while its siblings are untouched. Resolution is the same
	 * as {@see self::advance()} so the two cannot drift on what a run needs;
	 * the walk itself is {@see FlowRunService::advanceStream()}, which scopes
	 * the stream collaborator, applies the run's version pin and honours the
	 * budget as a firing ceiling next to the run-wide one.
	 *
	 * Errors are NOT swallowed: the caller is a completion listener that has
	 * already committed the task and treats any failure here as "the worker
	 * takes over", so it wants to see the error to log it.
	 *
	 * @param FlowRun           $run     The suspended run.
	 * @param FlowStreamAdvance $advance The stream parked on the answered node, and its budget: `0`, `N`, or `"all"`.
	 *
	 * @return FlowRun The run as it stands after the advance.
	 *
	 * @throws Throwable When the run could not be advanced.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-advance-budget-says-how-far-a-completion-may-push-the-run
	 */
	public function advanceStream(FlowRun $run, FlowStreamAdvance $advance): FlowRun {
		$pass = $this->passes->resolvedPass(run: $run);
		if (is_string($pass) === true) {
			$run->setStatus(FlowRun::STATUS_FAILED);
			$run->setError($pass);

			return $this->mapper->update($run);
		}

		// A resumed walk reads its items from the run, never from a seed.
		return $this->asRevealingProcess(
			run: $run,
			operation: fn (): FlowRun => $this->execution->runner->advanceBranch(
				pass: $pass,
				advance: $advance
			)
		);
	}//end advanceStream()

	/**
	 * Run one pass of a flow run as a revealing process named after the run.
	 *
	 * @param FlowRun  $run       The run.
	 * @param callable $operation The pass.
	 *
	 * @return FlowRun The run after the pass.
	 *
	 * @spec openspec/changes/archive/2026-12-05-sensitive-field-reveal-audit/specs/row-field-level-security/spec.md
	 */
	private function asRevealingProcess(FlowRun $run, callable $operation): FlowRun {
		if ($this->processAudit === null) {
			return $operation();
		}

		return $this->processAudit->run(run: new RevealingProcess(process: 'flow', runId: (string)$run->getUuid()), operation: $operation);
	}//end asRevealingProcess()

}//end class
