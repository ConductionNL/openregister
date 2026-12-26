<?php

/**
 * FlowRunActiveRunsInterface: the runs that are still going.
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

/**
 * The runs that have not finished: listed, counted and asked about per flow.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunActiveRunsInterface {

	/**
	 * The runs that are still going, newest first.
	 *
	 * "Still going" is every NON-terminal status — `queued` (about to start),
	 * `running` (executing now) and `suspended` (mid-graph, waiting on a timer
	 * or a child run). A dashboard that showed only `running` would be empty
	 * almost all of the time: a run holds that status for the duration of one
	 * worker pass, while `queued` and `suspended` are where a run actually
	 * spends its wall-clock.
	 *
	 * Scoping is STRICT: pass an organisation and only that organisation's runs
	 * come back. A run recorded before runs carried an organisation (or queued
	 * with no session to attribute it to) has none, and is therefore returned
	 * to nobody — deliberately, since this feeds a widget every app renders to
	 * every user, and guessing a tenant for an unattributed run would leak one
	 * tenant's activity into another's dashboard.
	 *
	 * The subject filter only ever NARROWS. It is a second predicate on
	 * `subject_uuid` added NEXT TO the organisation predicate, never instead of
	 * it: a subject uuid is guessable, so a run in another organisation that
	 * happens to carry the asked-for subject must stay as invisible as it is
	 * without the filter. Filtering here, in the datastore, is also what keeps
	 * the total honest: a caller that filtered a bounded page client-side would
	 * silently drop every matching run the page did not contain.
	 *
	 * @param FlowRunSubjectScope $scope The organisation to restrict to and, optionally, the
	 *                                   subject object the runs must be anchored to.
	 * @param integer             $limit Page size.
	 *
	 * @return array<int, FlowRun> The non-terminal runs.
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	public function findActive(FlowRunSubjectScope $scope, int $limit = 25): array;

	/**
	 * How many runs are still going, for one organisation.
	 *
	 * Separate from {@see findActive} because a widget shows a bounded list but
	 * an honest total — "3 of 47 running" needs the 47, and paging the whole
	 * set to count it would be absurd.
	 *
	 * Takes the same subject filter as {@see findActive}, applied the same
	 * way, so the total a widget states is the total of the rows it filtered
	 * rather than of a set the caller never asked for.
	 *
	 * @param string|null $organisation Restrict to one organisation uuid.
	 * @param string|null $subject Restrict to runs anchored to one subject object uuid.
	 *
	 * @return integer The number of non-terminal runs.
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	public function countActive(?string $organisation = null, ?string $subject = null): int;

	/**
	 * Whether one flow already has a run that has not finished.
	 *
	 * A SCHEDULED flow can be slower than its own interval — a hydra-shaped
	 * pipeline poll easily outlives five minutes — and `fireDueFlows()` has no
	 * overlap guard of its own, so tick N+1 would start while tick N is still
	 * going. Two runs of the same flow then race on whatever that flow is
	 * bookkeeping.
	 *
	 * This is the query that lets the scheduler refuse to do that. It is
	 * deliberately the same NON-terminal definition {@see findActive} uses:
	 * `queued`, `running` and `suspended` all mean "still going". A guard that
	 * only looked at `running` would let a suspended run be overlapped, which
	 * is precisely the long-lived state a slow flow spends its time in.
	 *
	 * Cheap on purpose — a count with a limit, not a fetch. The scheduler asks
	 * this once per due flow on every cron tick.
	 *
	 * Counting `queued` has a sharp edge worth knowing about: a run that is
	 * STARVED in the queue reads as "still going", so the guard refuses every
	 * later tick of that flow and the whole schedule stops. That is a real
	 * failure, not a hypothetical — it is why queued runs now expire
	 * ({@see FlowRunQueueExpirer::expireQueuedBefore()}) rather than waiting indefinitely.
	 *
	 * @param string $flowId The flow's uuid.
	 *
	 * @return boolean True when a non-terminal run exists for this flow.
	 *
	 * @spec openspec/changes/or-flow-scheduled-trigger/specs/flow-scheduled-trigger/spec.md
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	public function hasActiveRun(string $flowId): bool;
}//end interface
