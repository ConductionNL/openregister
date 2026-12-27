<?php

/**
 * FlowRunQueueInterface: queueing, retrying and signalling flow runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;

/**
 * Queue a run, check for an active one, retry a run and signal a waiting one.
 */
interface FlowRunQueueInterface {

	/**
	 * Queue a run without executing it.
	 *
	 * This is what a trigger calls. A Nextcloud Flow rule, an object event or a
	 * file write runs inside the dispatch of the thing that caused it, and an
	 * arbitrary graph must not sit on that critical path — so the trigger only
	 * records the intent and returns.
	 *
	 * @param string              $flowId  The flow to run.
	 * @param FlowRunQueueOptions $options The subject (`{uuid, register, schema}`), what caused this run,
	 *                                     run-level metadata and the user whose action caused it.
	 *
	 * @return FlowRun The queued run.
	 *
	 * @throws FlowLifecycleRefused When the trigger is not `test` and the flow
	 *                     has no published version (or its published version
	 *                     is unsound) — `requirePublishedAndSound()`'s
	 *                     refusal. Pre-existing but previously undeclared
	 *                     here: `FlowController::run()` already catches it
	 *                     around this same call chain, so the contract was
	 *                     always real, just missing from this signature —
	 *                     surfaced by phpstan flagging a new caller's catch
	 *                     of it as dead, which it was not.
	 * @throws FlowDeadEnd When a node has no outgoing edge and does not end the
	 *                     flow, so the run is refused rather than started. Declared
	 *                     because it is part of this method's contract: every
	 *                     dispatch path arrives here, and a caller that cannot see
	 *                     the refusal in the signature will not handle it — which
	 *                     is how it reached HTTP as a bare 500.
	 * @throws FlowUnattributed When nothing names the identity the run would
	 *                         execute as. Declared for the same reason: the
	 *                         schedule sweep must catch it PER FLOW, and a caller
	 *                         that cannot see it in the signature lets one
	 *                         unattributed flow abort the whole sweep.
	 * @throws \OCA\OpenRegister\Service\Delegation\DelegationRefused When the trigger asserts a delegation that is no
	 *                         longer live. Declared for the same reason again —
	 *                         and it is a DIFFERENT fault from the one above, so
	 *                         it must not be folded into it: "nobody was named"
	 *                         and "the person named it may no longer act as them"
	 *                         want opposite fixes.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function queueRun(string $flowId, FlowRunQueueOptions $options): FlowRun;

	/**
	 * Whether a flow already has a run that has not finished.
	 *
	 * Exposed for the SCHEDULER, which must not start tick N+1 of a flow while
	 * tick N is still going: a scheduled flow can outlive its own interval, and
	 * two concurrent runs of one flow race on whatever that flow is
	 * bookkeeping. See FlowRunMapper::hasActiveRun() for why "not finished"
	 * includes `suspended` and `queued`, not just `running`.
	 *
	 * @param string $flowId The flow's uuid.
	 *
	 * @return boolean True when a non-terminal run exists for this flow.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function hasActiveRun(string $flowId): bool;

	/**
	 * Queue a fresh run that repeats a finished one.
	 *
	 * Retry NEVER re-executes the old run — that would repeat every side effect
	 * it already performed. It creates a NEW queued run against the same flow,
	 * subject and trigger, so the worker executes it from the start. The
	 * original is left exactly as it ended, as the record of what happened.
	 *
	 * Only a terminal run can be retried: a queued or running one is already on
	 * its way, and a suspended one resumes rather than restarts.
	 *
	 * The new run acts as whoever retries it, when given. A retry is a new
	 * start, and a run you start acts as you; carrying the original
	 * `triggeredBy` over would let anyone allowed to run the flow start a run
	 * with the rights of the person who triggered the original.
	 *
	 * @param FlowRun     $run       The run to repeat.
	 * @param string|null $retriedBy The uid retrying it; null keeps the original's `triggeredBy`.
	 *
	 * @return FlowRun|null The new queued run, or null when the source is not terminal.
	 *
	 * @spec openspec/specs/flow-tooling/spec.md
	 */
	public function retry(FlowRun $run, ?string $retriedBy = null): ?FlowRun;

	/**
	 * Cancel a queued or suspended run: stop it with who cancelled it, never resume it, and publish its end.
	 *
	 * @param FlowRun $run         The run.
	 * @param string  $cancelledBy Who cancels it.
	 *
	 * @return FlowRun|null The stopped run, or null when it is running or finished.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function cancel(FlowRun $run, string $cancelledBy): ?FlowRun;

	/**
	 * Deliver the external signal a suspended run is waiting for.
	 *
	 * The missing half of {@see FlowSuspension}. That exception has always
	 * documented `resumeAt: null` as "waits for an external signal (a child run,
	 * a webhook)", and the engine has always suspended correctly on it — but
	 * nothing could ever wake such a run, because no query reads it and no
	 * endpoint existed to say the signal had arrived. The documented case was
	 * unreachable, and any run that used it stranded its flow.
	 *
	 * The run is PARKED, not advanced inline: a signal arrives on an HTTP
	 * request, and that request has to return. Setting `resume_at` to now makes
	 * the run due, so the next worker pass picks it up through the ordinary
	 * `findDue()` path rather than through a second execution route that would
	 * have to re-implement guards, fairness and error handling. The cost is
	 * latency — up to one worker pass, and the stock system cron is every five
	 * minutes — which is the right trade for an approval and the wrong one for a
	 * tight machine-to-machine handshake. Worth knowing before using it for the
	 * latter.
	 *
	 * The payload lands at `$context['signal']` and is consumed by the next
	 * walk ({@see FlowRunService::persistResult()}), so a node reads the answer to ITS
	 * question rather than one left behind by an earlier suspension.
	 *
	 * 🔴 THIS IS THE UNGUARDED PRIMITIVE, for trusted engine-internal delivery
	 * only: it checks the run's STATUS and nothing about the CALLER, so calling
	 * it directly is asserting "whoever I am acting for has already been
	 * allowed to answer this". Everything outside the engine goes through
	 * {@see FlowRunSignalService::signalAs()}, which applies the
	 * recorded-assignee guard (group resolution included) and audits a refusal
	 * — the HTTP resume endpoints use that same seam, so there is exactly one
	 * guard. A consumer that calls this method instead has re-opened the gap
	 * the seam exists to close, silently: the wrong person's answer arrives
	 * correctly formatted.
	 *
	 * Signals that arrive before the run wakes are merged, not replaced: a later
	 * signal adds the keys the waiting one lacks. A key both carry with different
	 * values is a conflict between two signallers: the answer already waiting
	 * stands, the later value is refused and logged, so one signaller can never
	 * overwrite what another delivered (and the two answers are never mixed
	 * under one key).
	 *
	 * @param FlowRun $run The suspended run to wake.
	 * @param array $payload What the signaller wants the run to know.
	 *
	 * @return FlowRun|null The updated run, or null when it was not suspended.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	public function signal(FlowRun $run, array $payload = []): ?FlowRun;
}//end interface
