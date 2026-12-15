<?php

/**
 * FlowRunSubjectHistoryInterface: the runs anchored to one subject object.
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
 * The runs anchored to one subject object: finished ones and the suspended ones waiting on it.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunSubjectHistoryInterface {

	/**
	 * The finished runs anchored to ONE subject object, newest first.
	 *
	 * A case page's "what already ran here". The read is deliberately narrow
	 * in a way the history surface (`findAllRuns`) is not: the subject is
	 * REQUIRED and the organisation is REQUIRED, and both are equality
	 * predicates in the datastore. There is no org-wide "all finished runs"
	 * on this path; a caller who wants that has the history endpoint, with
	 * its own per-caller visibility rule. Widening THIS read would widen run
	 * visibility through the back door, which `or-flow-active-runs` forbids.
	 *
	 * Fails CLOSED on a missing predicate: an empty organisation or subject
	 * returns nothing without a query rather than dropping the predicate and
	 * answering a wider question than was asked.
	 *
	 * @param FlowRunSubjectScope $scope The caller's organisation and the subject object uuid; both required.
	 * @param integer             $limit Page size.
	 *
	 * @return array<int, FlowRun> The terminal runs, newest first.
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	public function findCompletedForSubject(FlowRunSubjectScope $scope, int $limit = 25): array;

	/**
	 * How many finished runs one subject object has, for the honest total.
	 *
	 * Same predicates as {@see findCompletedForSubject}, so "3 of 14 earlier
	 * runs" counts the set the rows came from.
	 *
	 * @param string $organisation The caller's organisation uuid.
	 * @param string $subject The subject object uuid.
	 *
	 * @return integer The number of terminal runs on the subject.
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	public function countCompletedForSubject(string $organisation, string $subject): int;

	/**
	 * The suspended runs whose subject is this object.
	 *
	 * "Which run is waiting on this thing" is the question a leaf app asks when
	 * something outside the engine finishes — a decision concluded, a document
	 * signed — and needs to wake whatever was waiting for it.
	 *
	 * Deliberately narrowed to SUSPENDED. A completed or failed run is not
	 * waiting for anything, and signalling one would be a no-op at best and a
	 * second advance of a finished run at worst.
	 *
	 * This does NOT scope by caller: it is an engine-side lookup used to route
	 * an external outcome, not a user-facing read. Callers that expose anything
	 * derived from it must apply their own visibility rule.
	 *
	 * @param string  $subjectUuid The subject object's uuid.
	 * @param integer $limit       Maximum runs to return.
	 *
	 * @return FlowRun[] The suspended runs for that subject, oldest first.
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	public function findSuspendedBySubject(string $subjectUuid, int $limit = 25): array;
}//end interface
