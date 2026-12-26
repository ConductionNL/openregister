<?php

/**
 * Release a claim a dead worker pass left behind, and fail or recover the branch it held.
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

use OCA\OpenRegister\Db\FlowClaimMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowErrorPolicy;
use OCA\OpenRegister\Service\Flow\FlowLocatorInterface;
use OCA\OpenRegister\Service\Flow\FlowTokenRouter;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The claim reaper of the flow run worker: one abandoned claim at a time.
 *
 * A reaped branch is failed, never re-dispatched: it may already have written
 * an object, sent a message or called a remote system. The one exception is a
 * replay-safe sliced step, which resumes from its last finished slice
 * ({@see CrashedSliceRecovery}). The abandoned step's error policy decides the
 * siblings' fate: `continue` keeps them (the run is re-armed as queued),
 * anything else stops the run.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-branch-abandoned-by-a-crashed-worker-must-be-recovered-and-must-not-be-silently-re-run
 */
final class FlowClaimReaper {

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface    $runs    The run store.
	 * @param FlowClaimMapperInterface  $claims  The place claim store.
	 * @param FlowStreamMapperInterface $streams The stream store.
	 * @param FlowLocatorInterface|null $flows   Resolves a run's flow definition, null when unavailable.
	 * @param LoggerInterface           $logger  The logger.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
		private readonly FlowClaimMapperInterface $claims,
		private readonly FlowStreamMapperInterface $streams,
		private readonly ?FlowLocatorInterface $flows,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Release one abandoned claim and fail the branch it held, logging (never
	 * throwing) a failure.
	 *
	 * @spec openspec/changes/flow-resume-crashed-slice/tasks.md#task-3
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 *
	 * @return void
	 */
	public function reap(AbandonedFlowClaim $abandoned): void {
		try {
			$this->claims->releaseByOwner(runUuid: $abandoned->runUuid, owner: (string)$abandoned->claim->getOwner());
			// A replay-safe sliced step resumes from its last finished slice
			// (flow-resume-crashed-slice); every other claim fails as before.
			if ($this->flows !== null
				&& (new CrashedSliceRecovery(runs: $this->runs, streams: $this->streams, flows: $this->flows))->recover(abandoned: $abandoned) === true
			) {
				$this->logger->warning(
					message: '[FlowRunWorker] Released an abandoned place claim at a replay-safe sliced step',
					context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $abandoned->runUuid, 'transition' => $abandoned->transition]
				);
				return;
			}

			$this->failAbandonedBranch(abandoned: $abandoned);
			$this->failOrRearmClaimedRun(abandoned: $abandoned);
			$this->logReapedClaim(abandoned: $abandoned);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FlowRunWorker] Could not reap an abandoned claim',
				context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $abandoned->runUuid, 'error' => $e->getMessage()]
			);
		}
	}//end reap()

	/**
	 * Fail the stream the abandoned claim held, when it still exists.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 *
	 * @return void
	 */
	private function failAbandonedBranch(AbandonedFlowClaim $abandoned): void {
		$stream = $this->streams->findByRunAndStream(runUuid: $abandoned->runUuid, streamId: $abandoned->branch);
		if ($stream !== null) {
			$stream->setStatus(FlowRun::STATUS_FAILED);
			$stream->setError($abandoned->error);
			$stream->setUpdated($abandoned->now);
			$this->streams->update($stream);
		}
	}//end failAbandonedBranch()

	/**
	 * Fail the claimed run, or re-arm it when the step's policy lets a live
	 * sibling continue.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 *
	 * @return void
	 */
	private function failOrRearmClaimedRun(AbandonedFlowClaim $abandoned): void {
		$run = $this->runs->findByUuid(uuid: $abandoned->runUuid);
		// The abandoned step's policy decides the siblings' fate: the
		// default fails the run; `continue` with a live sibling re-arms
		// the run for the next pass instead.
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError($abandoned->error);
		$run->setResumeAt(null);
		$continues = $this->abandonedStepContinues(run: $run, transition: $abandoned->transition);
		if ($continues === true && $this->hasLiveSibling(runUuid: $abandoned->runUuid, failed: $abandoned->branch) === true) {
			$run->setStatus(FlowRun::STATUS_QUEUED);
			$run->setError(null);
		}

		$run->setUpdated($abandoned->now);
		$this->runs->update($run);
	}//end failOrRearmClaimedRun()

	/**
	 * Log a reaped claim.
	 *
	 * @param AbandonedFlowClaim $abandoned The abandoned claim.
	 *
	 * @return void
	 */
	private function logReapedClaim(AbandonedFlowClaim $abandoned): void {
		$this->logger->warning(
			message: '[FlowRunWorker] Released an abandoned place claim and failed its branch',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'run' => $abandoned->runUuid,
				'stream' => $abandoned->branch,
				'transition' => $abandoned->transition,
				'owner' => $abandoned->claim->getOwner(),
			]
		);
	}//end logReapedClaim()

	/**
	 * Whether the abandoned step's `onError` policy lets the run's siblings
	 * continue. Unknown flow or step reads as the default policy, `stop`.
	 *
	 * @param FlowRun $run The run.
	 * @param string $transition The abandoned transition.
	 *
	 * @return bool True when the policy is `continue`.
	 */
	private function abandonedStepContinues(FlowRun $run, string $transition): bool {
		if ($this->flows === null || $transition === '') {
			return false;
		}

		try {
			$flow = $this->flows->resolveFlow((string)$run->getFlowId());
		} catch (Throwable $e) {
			return false;
		}

		if ($flow === null) {
			return false;
		}

		$step = (new FlowTokenRouter())->stepFor(flow: $flow, transitionName: $transition);

		return FlowErrorPolicy::continues(step: $step);
	}//end abandonedStepContinues()

	/**
	 * Whether any stream of the run other than the failed one is still live.
	 *
	 * @param string $runUuid The run.
	 * @param string $failed The failed stream id.
	 *
	 * @return bool True when a sibling can still advance.
	 */
	private function hasLiveSibling(string $runUuid, string $failed): bool {
		foreach ($this->streams->findByRun(runUuid: $runUuid) as $stream) {
			if ((string)$stream->getStreamId() !== $failed && $stream->isTerminal() === false) {
				return true;
			}
		}

		return false;
	}//end hasLiveSibling()
}//end class
