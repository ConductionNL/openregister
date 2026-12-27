<?php

/**
 * Recover an abandoned claim at a replay-safe sliced step instead of failing it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowLocatorInterface;
use OCA\OpenRegister\Service\Flow\FlowTokenRouter;
use Throwable;

/**
 * The claim reaper's path for a sliced repeat step whose process died.
 *
 * A replay-safe step that finished a slice is parked again, due now, and its
 * run re-armed, so the next pass continues from the committed pass and cursor.
 * The third crash of one slice fails the stream and the run with a reason that
 * names the slice. Every other claim is left to the reaper's usual path.
 *
 * @spec openspec/specs/flow-iteration/spec.md
 */
final class CrashedSliceRecovery {

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface    $runs    The run store.
	 * @param FlowStreamMapperInterface $streams The stream store.
	 * @param FlowLocatorInterface      $flows   Resolves a run's flow definition.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-3
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
		private readonly FlowStreamMapperInterface $streams,
		private readonly FlowLocatorInterface $flows,
	) {
	}//end __construct()

	/**
	 * Resume or fail the abandoned claim when its step is a replay-safe sliced step.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim; its place claim is already released.
	 *
	 * @return bool True when this handled the claim, false when the reaper's usual path must.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-3
	 */
	public function recover(AbandonedFlowClaim $abandoned): bool {
		$run = $this->runs->findByUuid(uuid: $abandoned->runUuid);
		$decision = $this->decisionFor(run: $run, transition: $abandoned->transition);
		if ($decision === null || $decision->applies() === false) {
			return false;
		}

		$this->settle(abandoned: $abandoned, run: $run, decision: $decision);
		return true;
	}//end recover()

	/**
	 * Record the crash on the run, then park it to resume or fail it, as the decision says.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 * @param FlowRun            $run       The run.
	 * @param CrashedSliceResume $decision  The decision for the claimed step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-3
	 */
	private function settle(AbandonedFlowClaim $abandoned, FlowRun $run, CrashedSliceResume $decision): void {
		$run->setContext($decision->contextWithCrash());
		if ($decision->resumes() === true) {
			$this->park(abandoned: $abandoned, run: $run);
			return;
		}

		$run->setError($decision->error());
		$this->fail(abandoned: $abandoned, run: $run);
	}//end settle()

	/**
	 * The decision for the claimed step, or null when its flow or step cannot be read.
	 *
	 * @param FlowRun $run        The run.
	 * @param string  $transition The abandoned step.
	 *
	 * @return CrashedSliceResume|null The decision.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-3
	 */
	private function decisionFor(FlowRun $run, string $transition): ?CrashedSliceResume {
		if ($transition === '') {
			return null;
		}

		$flow = $this->flowOf(run: $run);
		if ($flow === null) {
			return null;
		}

		$step = (new FlowTokenRouter())->stepFor(flow: $flow, transitionName: $transition);

		return new CrashedSliceResume(step: $step, context: ($run->getContext() ?? []), node: $transition);
	}//end decisionFor()

	/**
	 * The run's flow, or null when it cannot be read.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return mixed The flow, or null.
	 */
	private function flowOf(FlowRun $run): mixed {
		try {
			return $this->flows->resolveFlow((string)$run->getFlowId());
		} catch (Throwable $e) {
			return null;
		}
	}//end flowOf()

	/**
	 * Park the stream again, due now, and re-arm the run.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 * @param FlowRun            $run       The run.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-3
	 */
	private function park(AbandonedFlowClaim $abandoned, FlowRun $run): void {
		$this->writeStream(abandoned: $abandoned, error: null);
		$run->setStatus(FlowRun::STATUS_SUSPENDED);
		$run->setError(null);
		$run->setResumeAt(clone $abandoned->now);
		$run->setUpdated($abandoned->now);
		$this->runs->update($run);
	}//end park()

	/**
	 * Fail the stream and the run with the crash reason.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 * @param FlowRun            $run       The run, its error already set to the crash reason.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-3
	 */
	private function fail(AbandonedFlowClaim $abandoned, FlowRun $run): void {
		$this->writeStream(abandoned: $abandoned, error: (string)$run->getError());
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setResumeAt(null);
		$run->setUpdated($abandoned->now);
		$this->runs->update($run);
	}//end fail()

	/**
	 * Park the abandoned stream again, due now, or fail it with an error, when the stream still exists.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 * @param string|null        $error     The crash reason to fail it with, null to park it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-3
	 */
	private function writeStream(AbandonedFlowClaim $abandoned, ?string $error): void {
		$stream = $this->streams->findByRunAndStream(runUuid: $abandoned->runUuid, streamId: $abandoned->branch);
		if ($stream === null) {
			return;
		}

		self::markStream(stream: $stream, error: $error, now: $abandoned->now);
		$this->streams->update($stream);
	}//end writeStream()

	/**
	 * Set a stream failed with the error, or suspended and due now when there is none.
	 *
	 * @param FlowStream  $stream The stream row.
	 * @param string|null $error  The crash reason, null to park it.
	 * @param DateTime    $now    The pass clock.
	 *
	 * @return void
	 */
	private static function markStream(FlowStream $stream, ?string $error, DateTime $now): void {
		$stream->setStatus(FlowRun::STATUS_FAILED);
		$stream->setError($error);
		$stream->setResumeAt(null);
		if ($error === null) {
			$stream->setStatus(FlowRun::STATUS_SUSPENDED);
			$stream->setResumeAt(clone $now);
		}

		$stream->setUpdated($now);
	}//end markStream()
}//end class
