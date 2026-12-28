<?php

/**
 * OpenRegister FlowRunConditions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\FlowRun;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunSubjectScope;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * The WHERE fragments the run queries share: visibility, organisation and
 * subject narrowing, status and time conditions, and reading a count.
 *
 * Pure query-building over a caller's query builder, no state of its own.
 * Split out of FlowRunMapper to bring its weighted method count down;
 * {@see FlowRunMapperSupport} extends it, so the mapper reaches these through
 * the support object it already holds.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunConditions {
	/**
	 * Narrow a run query to what one caller may see.
	 *
	 * Extracted so the LIST and the SINGLE-RUN reads apply the same predicate
	 * rather than each carrying its own copy. Two copies of one access rule do
	 * not stay identical, and the copy that drifts is the one nobody is looking
	 * at — a divergence here does not throw, it just answers with somebody
	 * else's run, correctly formatted, HTTP 200.
	 *
	 * A null `$requesterUid` applies NO scoping. That is an administrator's
	 * semantics and must never be reached by falling through from a missing
	 * session; callers resolve "no identity" to a refusal before calling.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param FlowRunViewer $viewer The caller and the flows the caller owns.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	public function scopeToVisible(IQueryBuilder $qb, FlowRunViewer $viewer): void {
		if ($viewer->requesterUid === null) {
			return;
		}

		$visible = $qb->expr()->orX(
			$qb->expr()->eq('triggered_by', $qb->createNamedParameter($viewer->requesterUid))
		);

		if (empty($viewer->ownedFlowIds) === false) {
			$visible->add($this->inFlows(qb: $qb, flowIds: $viewer->ownedFlowIds));
		}

		$qb->andWhere($visible);
	}//end scopeToVisible()

	/**
	 * The condition that a run belongs to one of the flows.
	 *
	 * @param IQueryBuilder      $qb      The query.
	 * @param array<int, string> $flowIds The flows.
	 *
	 * @return mixed The condition.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function inFlows(IQueryBuilder $qb, array $flowIds): mixed {
		return $qb->expr()->in(
			'flow_id',
			$qb->createNamedParameter($flowIds, IQueryBuilder::PARAM_STR_ARRAY)
		);
	}//end inFlows()

	/**
	 * Narrow an active-run query to one organisation, when one is given.
	 *
	 * @param IQueryBuilder $qb           The query being built.
	 * @param string|null   $organisation The organisation; null or empty means no restriction.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function narrowToOrganisation(IQueryBuilder $qb, ?string $organisation): void {
		if ($organisation === null || $organisation === '') {
			return;
		}

		$qb->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($organisation)));
	}//end narrowToOrganisation()

	/**
	 * Add the subject predicate when a subject was asked for.
	 *
	 * One place for both the row read and the count, so the two cannot drift
	 * apart on what "this subject's runs" means. A null or empty subject adds
	 * nothing, which is what makes the unfiltered read bit-identical to before.
	 *
	 * @param IQueryBuilder $qb The query being built.
	 * @param string|null $subject The subject object uuid, or null for no filter.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	public function narrowToSubject(IQueryBuilder $qb, ?string $subject): void {
		if ($subject === null || $subject === '') {
			return;
		}

		$qb->andWhere($qb->expr()->eq('subject_uuid', $qb->createNamedParameter($subject)));
	}//end narrowToSubject()

	/**
	 * The three predicates of the completed-runs read: terminal, this organisation, this subject.
	 *
	 * Order is a correctness statement, not an optimisation: the organisation
	 * predicate is unconditional, so a guessed subject uuid from another
	 * tenant matches zero rows rather than leaking one.
	 *
	 * @param IQueryBuilder       $qb    The query being built.
	 * @param FlowRunSubjectScope $scope The caller's organisation and the subject object uuid, both non-empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	public function whereTerminalForSubject(IQueryBuilder $qb, FlowRunSubjectScope $scope): void {
		$qb->where(
			$qb->expr()->in(
				'status',
				$qb->createNamedParameter(FlowRun::TERMINAL, IQueryBuilder::PARAM_STR_ARRAY)
			)
		)
			->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($scope->organisation)))
			->andWhere($qb->expr()->eq('subject_uuid', $qb->createNamedParameter($scope->subject)));
	}//end whereTerminalForSubject()

	/**
	 * Run a COUNT(*) query and return its one number.
	 *
	 * @param IQueryBuilder $qb A query selecting `COUNT(*) AS total`.
	 *
	 * @return integer The count.
	 *
	 * @spec openspec/changes/flow-runs-subject-scope/specs/flow-runs-subject-scope/spec.md
	 */
	public function fetchTotal(IQueryBuilder $qb): int {
		$result = $qb->executeQuery();
		$total = (int)$result->fetchOne();
		$result->closeCursor();

		return $total;
	}//end fetchTotal()

	/**
	 * The condition that a run's resume moment has come.
	 *
	 * @param IQueryBuilder $qb  The query.
	 * @param DateTime      $now The moment.
	 *
	 * @return mixed The condition.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function resumesBy(IQueryBuilder $qb, DateTime $now): mixed {
		return $qb->expr()->lte(
			'resume_at',
			$qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)
		);
	}//end resumesBy()

	/**
	 * The condition that a run has one of the active statuses.
	 *
	 * @param IQueryBuilder $qb The query the condition is for.
	 *
	 * @return string The condition.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function hasActiveStatus(IQueryBuilder $qb): string {
		return $qb->expr()->in(
			'status',
			$qb->createNamedParameter(FlowRun::ACTIVE, IQueryBuilder::PARAM_STR_ARRAY)
		);
	}//end hasActiveStatus()

	/**
	 * The condition that a run was last touched before a moment.
	 *
	 * @param IQueryBuilder $qb     The query the condition is for.
	 * @param DateTime      $before The moment.
	 *
	 * @return string The condition.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function untouchedSince(IQueryBuilder $qb, DateTime $before): string {
		return $qb->expr()->lt(
			'updated',
			$qb->createNamedParameter($before, IQueryBuilder::PARAM_DATETIME_MUTABLE)
		);
	}//end untouchedSince()

	/**
	 * The condition that a run was created before a moment.
	 *
	 * @param IQueryBuilder $qb     The query the condition is for.
	 * @param DateTime      $before The moment.
	 *
	 * @return string The condition.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	public function createdBefore(IQueryBuilder $qb, DateTime $before): string {
		return $qb->expr()->lt(
			'created',
			$qb->createNamedParameter($before, IQueryBuilder::PARAM_DATETIME_MUTABLE)
		);
	}//end createdBefore()

	/**
	 * The condition that a run's id is one of these.
	 *
	 * @param IQueryBuilder   $qb  The query the condition is for.
	 * @param array<int, int> $ids The run ids.
	 *
	 * @return string The condition.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function hasIdIn(IQueryBuilder $qb, array $ids): string {
		return $qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY));
	}//end hasIdIn()
}//end class
