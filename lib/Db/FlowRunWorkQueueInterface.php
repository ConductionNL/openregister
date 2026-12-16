<?php

/**
 * FlowRunWorkQueueInterface: the run queue the flow worker reads and trims.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use DateTime;

/**
 * Runs the background worker picks up, expires and prunes.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunWorkQueueInterface {

	/**
	 * Suspended runs that are due to resume.
	 *
	 * A run with no `resume_at` is waiting on something other than a clock — a
	 * child run, or a webhook — and is NOT picked up here. Resuming those on a
	 * timer would run them before whatever they are waiting for arrives.
	 *
	 * @param DateTime $now The current time.
	 * @param integer $limit Maximum runs to claim in one pass.
	 *
	 * @return array<int, FlowRun> The due runs.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function findDue(DateTime $now, int $limit = 25): array;

	/**
	 * Runs left in `running` by a worker pass that never came back.
	 *
	 * `execute()` sets `running` and clears it when the walk returns. A pass
	 * that dies instead — a fatal, a PHP timeout, an OOM, a container
	 * restart — never clears it, and no `catch` can help because the process
	 * is gone. The row then sits in `running` forever: the worker will not
	 * pick it up (it only reads `queued` and due `suspended` runs), so it is
	 * not just stale, it is unreachable.
	 *
	 * That was invisible while nothing read `running`. It stops being
	 * invisible the moment a dashboard widget shows live runs — 68 such rows
	 * existed on one dev instance, the oldest two days old, and every one of
	 * them would have read as "running right now".
	 *
	 * @param DateTime $before Runs not touched since this moment are stale.
	 * @param integer $limit Maximum runs to reap in one pass.
	 *
	 * @return array<int, FlowRun> The abandoned runs.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public function findStale(DateTime $before, int $limit = 25): array;

	/**
	 * Runs suspended on a SIGNAL that never came.
	 *
	 * The counterpart to {@see FlowRunMapper::findStale()}, for the other status that can
	 * strand a run. `findDue()` deliberately skips suspended runs with no
	 * `resume_at`, because waking those on a clock would run them before the
	 * thing they are waiting for arrives. The consequence, until this existed,
	 * was that nothing looked at them at ALL: no query read them, so a signal
	 * that was never delivered — an approval nobody actioned, a webhook that
	 * fired at a dead endpoint, a child run that failed before it could report —
	 * left its run suspended forever.
	 *
	 * Forever is not the worst of it. `hasActiveRun()` counts `suspended`, so
	 * one such run also stops its flow from EVER being scheduled again. A
	 * missed signal silently retires the flow.
	 *
	 * These are FAILED rather than resumed, for the same reason
	 * {@see \OCA\OpenRegister\BackgroundJob\FlowRunWorker::reapStale()} fails rather than
	 * requeues: the run is mid-graph and resuming it would run the awaiting node
	 * as though its answer had arrived, when what actually happened is that
	 * nobody answered. Failing says that, and leaves retry to a person.
	 *
	 * @param DateTime $before Runs not touched since this moment have waited too long.
	 * @param integer $limit Maximum runs to claim in one pass.
	 *
	 * @return array<int, FlowRun> The abandoned runs.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-suspended-on-an-external-signal-must-be-reachable
	 */
	public function findAbandonedSignals(DateTime $before, int $limit = 25): array;

	/**
	 * Runs parked waiting for somebody to allow a delegation.
	 *
	 * NO time predicate, unlike every other sweep here. A consent is not waiting
	 * on a clock: re-asking in five minutes is not how a person decides, and a
	 * parked run must be released the moment the answer lands rather than on the
	 * next tick of a timer that has nothing to do with it. The sweep re-resolves
	 * each run's delegation instead — the grant record IS the signal.
	 *
	 * Oldest first, so a run that has been waiting longest is released first when
	 * one answer frees several.
	 *
	 * @param integer $limit Maximum runs to claim in one pass.
	 *
	 * @return array<int, FlowRun> The parked runs.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function findAwaitingConsent(int $limit = 25): array;

	/**
	 * Runs waiting to start, shared FAIRLY between the flows that are waiting.
	 *
	 * A single global FIFO — which is what this was — makes queue position a
	 * function of nothing but arrival order, so one flow that queues in bulk
	 * owns the entire queue until it drains. Measured on the dev instance
	 * 2026-08-02: ONE flow held 9,644 queued runs, and at 25 per cron pass a
	 * run queued behind them waited about thirty-two hours to start. Anything
	 * queued in that window — a schedule tick, a user pressing "run", a
	 * sub-flow — waited the same thirty-two hours, because FIFO cannot tell
	 * those apart from the burst.
	 *
	 * That is not a backlog that clears; it is a queue with no fairness
	 * property at all, and it returns the moment anything queues in bulk again.
	 *
	 * So the batch is divided between the flows that have work rather than
	 * handed to whoever arrived first: each waiting flow may take about
	 * `limit / flowCount` runs, oldest-first within the flow. The guarantee is
	 * the one FIFO lacks — NO FLOW CAN CONSUME MORE THAN ITS SHARE WHILE
	 * ANOTHER FLOW HAS WORK WAITING — so a flow that queues one run starts it
	 * on the next pass no matter how deep anyone else's backlog is.
	 *
	 * Flows are served oldest-waiting-first, and that ordering rotates by
	 * itself: serving a flow advances its oldest queued id, which moves it
	 * behind the flows it just went ahead of. Round-robin falls out of the
	 * ordering instead of needing a stored cursor.
	 *
	 * With exactly one flow waiting this is byte-for-byte the old behaviour —
	 * it takes the whole batch, oldest first — so the common case is unchanged.
	 *
	 * @param integer $limit Maximum runs to claim in one pass.
	 *
	 * @return array<int, FlowRun> The queued runs.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	public function findQueued(int $limit = 25): array;

	/**
	 * Abandon runs that have waited in `queued` past their sell-by date.
	 *
	 * A queued run is an intention to do something NOW. Running a schedule tick
	 * from last Tuesday does not catch the flow up, it replays a decision
	 * against a world that has moved on — and a poll, a reminder or a sync that
	 * fires days late is usually worse than one that never fired, because
	 * nothing downstream expects it any more.
	 *
	 * FAILED rather than deleted, and failed one row at a time in capped
	 * batches rather than in a single sweeping statement. The status carries an
	 * explanation, the run stays visible on every surface that lists runs, and
	 * the existing retry endpoint turns it back into work if a person decides
	 * the tick still matters. That is the same call `reapStale()` makes for
	 * abandoned `running` rows, for the same reason: a cron job may say "this
	 * did not happen", never "this should happen anyway".
	 *
	 * This also unwedges the SCHEDULER. `hasActiveRun()` counts `queued`, so a
	 * starved run makes the singleton guard refuse every later tick of its own
	 * flow ({@see FlowScheduleService}) — one stuck run silently stops the
	 * whole schedule. Expiring it lets the next tick fire.
	 *
	 * @param FlowRunQueueExpiry $expiry The cut-off, the recorded reason and the batch cap.
	 *
	 * @return array<int, FlowRun> The runs that were expired.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	public function expireQueuedBefore(FlowRunQueueExpiry $expiry): array;

	/**
	 * Delete terminal runs older than a cut-off.
	 *
	 * Runs are operational data and grow without bound; this instance has
	 * already been taken down once by an unbounded log file. Only TERMINAL
	 * runs are eligible — deleting a suspended run would strand whatever it
	 * was waiting for.
	 *
	 * @param DateTime $before Delete terminal runs last updated before this.
	 *
	 * @return integer The number of runs deleted.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function pruneBefore(DateTime $before): int;
}//end interface
