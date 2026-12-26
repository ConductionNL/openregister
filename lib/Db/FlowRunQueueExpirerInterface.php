<?php

/**
 * Fails the runs that waited in the queue past their cut-off.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;


/**
 * The queued-run expiry: what the worker calls to fail runs queued too long.
 *
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */
interface FlowRunQueueExpirerInterface {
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
}//end interface
