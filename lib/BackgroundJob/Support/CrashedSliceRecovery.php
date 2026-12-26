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

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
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
 * @spec openspec/changes/flow-resume-crashed-slice/specs/flow-iteration/spec.md
 */
final class CrashedSliceRecovery {

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface    $runs    The run store.
	 * @param FlowStreamMapperInterface $streams The stream store.
	 * @param FlowLocatorInterface      $flows   Resolves a run's flow definition.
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
	 * @spec openspec/changes/flow-resume-crashed-slice/tasks.md#task-3
	 */
	public function recover(AbandonedFlowClaim $abandoned): bool {
		$run = $this->runs->findByUuid(uuid: $abandoned->runUuid);
		$decision = $this->decisionFor(run: $run, transition: $abandoned->transition);
		if ($decision === null || $decision->applies() === false) {
			return false;
		}

		$run->setContext($decision->contextWithCrash());
		if ($decision->resumes() === true) {
			$this->park(abandoned: $abandoned, run: $run);
			return true;
		}

		$this->fail(abandoned: $abandoned, run: $run, error: $decision->error());
		return true;
	}//end recover()

	/**
	 * The decision for the claimed step, or null when its flow or step cannot be read.
	 *
	 * @param FlowRun $run        The run.
	 * @param string  $transition The abandoned step.
	 *
	 * @return CrashedSliceResume|null The decision.
	 */
	private function decisionFor(FlowRun $run, string $transition): ?CrashedSliceResume {
		if ($transition === '') {
			return null;
		}

		try {
			$flow = $this->flows->resolveFlow((string)$run->getFlowId());
		} catch (Throwable $e) {
			return null;
		}

		if ($flow === null) {
			return null;
		}

		$step = (new FlowTokenRouter())->stepFor(flow: $flow, transitionName: $transition);

		return new CrashedSliceResume(step: $step, context: ($run->getContext() ?? []), node: $transition);
	}//end decisionFor()

	/**
	 * Park the stream again, due now, and re-arm the run.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 * @param FlowRun            $run       The run.
	 *
	 * @return void
	 */
	private function park(AbandonedFlowClaim $abandoned, FlowRun $run): void {
		$this->writeStream(abandoned: $abandoned, status: FlowRun::STATUS_SUSPENDED, error: null);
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
	 * @param FlowRun            $run       The run.
	 * @param string             $error     The reason.
	 *
	 * @return void
	 */
	private function fail(AbandonedFlowClaim $abandoned, FlowRun $run, string $error): void {
		$this->writeStream(abandoned: $abandoned, status: FlowRun::STATUS_FAILED, error: $error);
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError($error);
		$run->setResumeAt(null);
		$run->setUpdated($abandoned->now);
		$this->runs->update($run);
	}//end fail()

	/**
	 * Write the abandoned stream's status, when the stream still exists.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 * @param string             $status    The stream's new status.
	 * @param string|null        $error     Its error, null for none.
	 *
	 * @return void
	 */
	private function writeStream(AbandonedFlowClaim $abandoned, string $status, ?string $error): void {
		$stream = $this->streams->findByRunAndStream(runUuid: $abandoned->runUuid, streamId: $abandoned->branch);
		if ($stream === null) {
			return;
		}

		$stream->setStatus($status);
		$stream->setError($error);
		$stream->setResumeAt(null);
		if ($status === FlowRun::STATUS_SUSPENDED) {
			$stream->setResumeAt(clone $abandoned->now);
		}

		$stream->setUpdated($abandoned->now);
		$this->streams->update($stream);
	}//end writeStream()
}//end class
