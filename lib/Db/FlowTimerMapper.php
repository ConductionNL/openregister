<?php

/**
 * Persistence for {@see FlowTimer}: the two bounded range scans of the sweep,
 * the subject and run reads that cancellation needs, and the conditional
 * terminal claim.
 *
 * The sweep reads are `WHERE state = 'armed' AND fire_at <= :now` (expiries)
 * and `WHERE state = 'armed' AND next_rung_at <= :now` (rungs), each ordered
 * and LIMITed, served by `or_flowtimer_due_idx` and `or_flowtimer_rung_idx`.
 * Every row read is a row acted on — never a page of open rows filtered in
 * PHP afterwards, which is the measured failure mode this store replaces
 * (design D-8).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Mapper
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-the-sweep-is-bounded-to-due-work-by-index-not-by-a-page-of-candidates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowTimer\TimerSubject;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Mapper for `openregister_flow_timers`.
 *
 * @template-extends QBMapper<FlowTimer>
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Thirteen: each is a distinct
 * question the sweep, the lifecycle, the invariant check or the calendar
 * delete guard asks of the table, with its own predicate set, exactly as
 * {@see FlowRunMapper} argues.
 */
class FlowTimerMapper extends QBMapper implements FlowTimerMapperInterface {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_flow_timers', entityClass: FlowTimer::class);

	}//end __construct()

	/**
	 * Insert, stamping `created`.
	 *
	 * @param Entity $entity The timer to insert.
	 *
	 * @return FlowTimer The inserted timer, with its id.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function insert(Entity $entity): FlowTimer {
		if ($entity instanceof FlowTimer === false) {
			throw new InvalidArgumentException('FlowTimerMapper persists FlowTimer entities only.');
		}

		if ($entity->getCreated() === null) {
			$entity->setCreated(new DateTime());
		}

		return parent::insert(entity: $entity);
	}//end insert()

	/**
	 * Update, stamping `updated`.
	 *
	 * @param Entity $entity The timer to update.
	 *
	 * @return FlowTimer The updated timer.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function update(Entity $entity): FlowTimer {
		if ($entity instanceof FlowTimer === false) {
			throw new InvalidArgumentException('FlowTimerMapper persists FlowTimer entities only.');
		}

		$entity->setUpdated(new DateTime());

		return parent::update(entity: $entity);
	}//end update()

	/**
	 * Find a timer by its public uuid.
	 *
	 * @param string $uuid The timer uuid.
	 *
	 * @return FlowTimer The timer.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such timer exists.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function findByUuid(string $uuid): FlowTimer {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));

		return $this->findEntity(query: $qb);
	}//end findByUuid()

	/**
	 * The expiry range scan: armed ENFORCING-PURPOSE timers whose fire moment
	 * has passed, oldest first, bounded.
	 *
	 * `purpose = expiry` is part of the predicate because a `due` timer stays
	 * ARMED past its fire moment by design — that is what makes it overdue on
	 * read — and must not be re-selected every pass.
	 *
	 * @param DateTimeInterface $now The sweep instant.
	 * @param int $limit The batch limit.
	 *
	 * @return array<int, FlowTimer> The due expiry timers.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-the-sweep-is-bounded-to-due-work-by-index-not-by-a-page-of-candidates
	 */
	#[\Override]
	public function findDueExpiries(DateTimeInterface $now, int $limit): array {
		return $this->findDueOfPurpose(purpose: FlowTimer::PURPOSE_EXPIRY, now: $now, limit: $limit);
	}//end findDueExpiries()

	/**
	 * The rung range scan: armed timers whose next unfired rung is due, bounded.
	 *
	 * @param DateTimeInterface $now The sweep instant.
	 * @param int $limit The batch limit.
	 *
	 * @return array<int, FlowTimer> The timers with a due rung.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-the-sweep-is-bounded-to-due-work-by-index-not-by-a-page-of-candidates
	 */
	#[\Override]
	public function findDueRungs(DateTimeInterface $now, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('state', $qb->createNamedParameter(FlowTimer::STATE_ARMED)))
			->andWhere($qb->expr()->isNotNull('next_rung_at'))
			->andWhere($qb->expr()->lte('next_rung_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('next_rung_at', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findDueRungs()

	/**
	 * Every timer bound to a subject, optionally restricted to a state set.
	 *
	 * @param TimerSubject       $subject The subject's type and uuid.
	 * @param array<int, string> $states  Restrict to these states; empty means all.
	 *
	 * @return array<int, FlowTimer> The subject's timers, oldest first.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function findBySubject(TimerSubject $subject, array $states = []): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('subject_type', $qb->createNamedParameter($subject->type)))
			->andWhere($qb->expr()->eq('subject_uuid', $qb->createNamedParameter($subject->uuid)))
			->andWhere(self::notMoment(qb: $qb))
			->orderBy('id', 'ASC');

		if ($states !== []) {
			$qb->andWhere($qb->expr()->in('state', $qb->createNamedParameter($states, IQueryBuilder::PARAM_STR_ARRAY)));
		}

		return $this->findEntities(query: $qb);
	}//end findBySubject()

	/**
	 * The OPEN timers a run terminality reaches: bound to the run as subject,
	 * or carrying it as provenance.
	 *
	 * @param string $runUuid The run uuid.
	 *
	 * @return array<int, FlowTimer> The open timers.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function findOpenByRun(string $runUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(self::ofRun(qb: $qb, runUuid: $runUuid))
			->andWhere($this->isOpen(qb: $qb))
			->orderBy('id', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findOpenByRun()

	/**
	 * The condition for a timer of a run: it runs in the run, or the run is its subject.
	 *
	 * @param IQueryBuilder $qb      The query builder.
	 * @param string        $runUuid The run UUID.
	 *
	 * @return ICompositeExpression The condition.
	 */
	private static function ofRun(IQueryBuilder $qb, string $runUuid): ICompositeExpression {
		$runParam = $qb->createNamedParameter($runUuid);
		return $qb->expr()->orX(
			$qb->expr()->eq('run_uuid', $runParam),
			$qb->expr()->andX(
				$qb->expr()->eq('subject_type', $qb->createNamedParameter('run')),
				$qb->expr()->eq('subject_uuid', $runParam)
			)
		);
	}//end ofRun()

	/**
	 * Every timer in a state, paged by id, for the invariant check.
	 *
	 * @param string   $state  The state.
	 * @param IdCursor $cursor The rows after this id, and the page size.
	 *
	 * @return array<int, FlowTimer> The page.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function findByStatePaged(string $state, IdCursor $cursor): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('state', $qb->createNamedParameter($state)))
			->andWhere(self::notMoment(qb: $qb))
			->andWhere($cursor->after(qb: $qb))
			->orderBy('id', 'ASC')
			->setMaxResults($cursor->limit);

		return $this->findEntities(query: $qb);
	}//end findByStatePaged()

	/**
	 * CLAIM the terminal fire of a timer: `SET state = 'fired' WHERE uuid = ?
	 * AND state = 'armed'`. Zero affected rows means another pass owns it, so
	 * the outcome is applied at most once (design D-8).
	 *
	 * @param string $uuid The timer uuid.
	 * @param DateTimeInterface $firedAt The claim instant.
	 *
	 * @return boolean True when this caller won the claim.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-the-sweep-is-bounded-to-due-work-by-index-not-by-a-page-of-candidates
	 */
	#[\Override]
	public function claimFired(string $uuid, DateTimeInterface $firedAt): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('state', $qb->createNamedParameter(FlowTimer::STATE_FIRED))
			->set('fired_at', $qb->createNamedParameter($firedAt, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->set('updated', $qb->createNamedParameter(new DateTime(), IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter(FlowTimer::STATE_ARMED)));

		return $qb->executeStatement() === 1;
	}//end claimFired()

	/**
	 * The OPEN timers that name a working calendar, oldest first.
	 *
	 * Only `armed` and `suspended` block a calendar's deletion: a fired,
	 * cancelled or superseded timer will never consult the calendar again, so
	 * refusing on its account would make a calendar undeletable forever.
	 *
	 * @param string $calendarSlug The calendar's slug.
	 * @param int $limit How many rows to return at most.
	 *
	 * @return array<int, FlowTimer> The open timers naming that calendar.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-only-an-administrator-writes-a-calendar-and-a-referenced-one-cannot-be-deleted
	 */
	#[\Override]
	public function findOpenByCalendarSlug(string $calendarSlug, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('calendar_slug', $qb->createNamedParameter($calendarSlug)))
			->andWhere($this->isOpen(qb: $qb))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findOpenByCalendarSlug()

	/**
	 * How many OPEN timers name a working calendar.
	 *
	 * Counted in the database rather than by measuring
	 * {@see findOpenByCalendarSlug()}, whose result is capped at the ten uuids
	 * the refusal quotes: a count read off a capped page would report ten for
	 * a calendar a thousand timers depend on.
	 *
	 * @param string $calendarSlug The calendar's slug.
	 *
	 * @return integer The number of armed or suspended timers.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-only-an-administrator-writes-a-calendar-and-a-referenced-one-cannot-be-deleted
	 */
	#[\Override]
	public function countOpenByCalendarSlug(string $calendarSlug): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'open_timers'))
			->from($this->getTableName())
			->where($qb->expr()->eq('calendar_slug', $qb->createNamedParameter($calendarSlug)))
			->andWhere($this->isOpen(qb: $qb));

		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countOpenByCalendarSlug()

	/**
	 * Armed moments whose instant has passed, oldest first, bounded.
	 *
	 * @param DateTimeInterface $now   The worker instant.
	 * @param int               $limit The batch limit.
	 *
	 * @return array<int, FlowTimer> The due moments.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function findDueMoments(DateTimeInterface $now, int $limit): array {
		return $this->findDueOfPurpose(purpose: FlowTimer::PURPOSE_MOMENT, now: $now, limit: $limit);
	}//end findDueMoments()

	/**
	 * Armed timers of one purpose whose fire time has passed, oldest first, bounded.
	 *
	 * @param string            $purpose The timer purpose.
	 * @param DateTimeInterface $now     The sweep instant.
	 * @param int               $limit   The batch limit.
	 *
	 * @return array<int, FlowTimer> The due timers.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	private function findDueOfPurpose(string $purpose, DateTimeInterface $now, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('state', $qb->createNamedParameter(FlowTimer::STATE_ARMED)))
			->andWhere($qb->expr()->eq('purpose', $qb->createNamedParameter($purpose)))
			->andWhere($qb->expr()->isNotNull('fire_at'))
			->andWhere($qb->expr()->lte('fire_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('fire_at', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findDueOfPurpose()

	/**
	 * Every moment of one object, in any state, oldest first.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int, FlowTimer> The object's moments.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function findMomentsOf(string $objectUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('purpose', $qb->createNamedParameter(FlowTimer::PURPOSE_MOMENT)))
			->andWhere($qb->expr()->eq('subject_type', $qb->createNamedParameter('object')))
			->andWhere($qb->expr()->eq('subject_uuid', $qb->createNamedParameter($objectUuid)))
			->orderBy('id', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findMomentsOf()

	/**
	 * Delete an object's moments, or only the one for one subject (`calc:<name>`, `rule:<key>`).
	 *
	 * Only rows with purpose `moment` are deleted; a legal timer of the same object is never touched.
	 *
	 * @param string      $objectUuid The object's uuid.
	 * @param string|null $subject    The moment's subject, or null for all of the object's moments.
	 *
	 * @return int How many rows were deleted.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function deleteMoments(string $objectUuid, ?string $subject = null): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('purpose', $qb->createNamedParameter(FlowTimer::PURPOSE_MOMENT)))
			->andWhere($qb->expr()->eq('subject_type', $qb->createNamedParameter('object')))
			->andWhere($qb->expr()->eq('subject_uuid', $qb->createNamedParameter($objectUuid)));

		if ($subject !== null) {
			$qb->andWhere($qb->expr()->eq('node_id', $qb->createNamedParameter($subject)));
		}

		return $qb->executeStatement();
	}//end deleteMoments()

	/**
	 * The condition that a row is a legal timer, not a calculation moment.
	 *
	 * A row without a purpose counts as a legal timer, so the NULL case is spelled out.
	 *
	 * @param IQueryBuilder $qb The query the condition is for.
	 *
	 * @return ICompositeExpression The condition.
	 */
	private static function notMoment(IQueryBuilder $qb): ICompositeExpression {
		return $qb->expr()->orX(
			$qb->expr()->isNull('purpose'),
			$qb->expr()->neq('purpose', $qb->createNamedParameter(FlowTimer::PURPOSE_MOMENT))
		);
	}//end notMoment()

	/**
	 * The condition that a timer is still open: armed or suspended.
	 *
	 * @param IQueryBuilder $qb The query the condition is for.
	 *
	 * @return string
	 */
	private function isOpen(IQueryBuilder $qb): string {
		return $qb->expr()->in(
			'state',
			$qb->createNamedParameter([FlowTimer::STATE_ARMED, FlowTimer::STATE_SUSPENDED], IQueryBuilder::PARAM_STR_ARRAY)
		);
	}//end isOpen()
}//end class
