<?php

/**
 * Arms, finds and claims the moments at which temporal values cross.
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
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use DateTimeInterface;
use DateTimeZone;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Mapper of `openregister_calculation_moments` (design D-4).
 *
 * One moment per object and subject: arming replaces the earlier one. The worker reads the due moments,
 * earliest first, and claims each by deleting it, so two cron runners never fire one moment twice.
 *
 * @template-extends QBMapper<CalculationMoment>
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
class CalculationMomentMapper extends QBMapper {

	public const TABLE = 'openregister_calculation_moments';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: self::TABLE, entityClass: CalculationMoment::class);
	}//end __construct()

	/**
	 * Arm the moment of one subject of one object, replacing any earlier one.
	 *
	 * @param ObjectEntity      $object  The object, for its uuid, register and schema.
	 * @param string            $subject `calc:<name>` or `rule:<key>`.
	 * @param DateTimeInterface $dueAt   When the value crosses.
	 * @param DateTimeInterface $now     The clock.
	 *
	 * @return CalculationMoment The stored moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function arm(ObjectEntity $object, string $subject, DateTimeInterface $dueAt, DateTimeInterface $now): CalculationMoment {
		$this->disarm(objectUuid: (string) $object->getUuid(), subject: $subject);

		$moment = new CalculationMoment();
		$moment->setObjectUuid((string) $object->getUuid());
		$moment->setRegisterId((int) $object->getRegister());
		$moment->setSchemaId((int) $object->getSchema());
		$moment->setSubject($subject);
		$moment->setDueAt(self::utc(clock: $dueAt));
		$moment->setArmedAt(self::utc(clock: $now));

		return $this->insert(entity: $moment);
	}//end arm()

	/**
	 * Arm a claimed moment again at another time, for a firing that failed.
	 *
	 * @param CalculationMoment $moment The claimed moment.
	 * @param DateTimeInterface $dueAt  When to try again.
	 * @param DateTimeInterface $now    The clock.
	 *
	 * @return CalculationMoment The stored moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function retry(CalculationMoment $moment, DateTimeInterface $dueAt, DateTimeInterface $now): CalculationMoment {
		$this->disarm(objectUuid: $moment->getObjectUuid(), subject: $moment->getSubject());

		$again = new CalculationMoment();
		$again->setObjectUuid($moment->getObjectUuid());
		$again->setRegisterId($moment->getRegisterId());
		$again->setSchemaId($moment->getSchemaId());
		$again->setSubject($moment->getSubject());
		$again->setDueAt(self::utc(clock: $dueAt));
		$again->setArmedAt(self::utc(clock: $now));

		return $this->insert(entity: $again);
	}//end retry()

	/**
	 * Remove the moment of one subject of one object, if armed.
	 *
	 * @param string $objectUuid The object.
	 * @param string $subject    The subject.
	 *
	 * @return int The rows removed.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function disarm(string $objectUuid, string $subject): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->andWhere($qb->expr()->eq('subject', $qb->createNamedParameter($subject)));

		return $qb->executeStatement();
	}//end disarm()

	/**
	 * Remove every moment of one object: it reached a terminal state or was deleted.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return int The rows removed.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function deleteForObject(string $objectUuid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)));

		return $qb->executeStatement();
	}//end deleteForObject()

	/**
	 * The moments that have come due, earliest first.
	 *
	 * @param DateTimeInterface $now   The clock.
	 * @param int               $limit At most this many.
	 *
	 * @return list<CalculationMoment>
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function findDue(DateTimeInterface $now, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->lte('due_at', $qb->createNamedParameter(self::utc(clock: $now), IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('due_at', 'ASC')
			->addOrderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findDue()

	/**
	 * Claim a due moment for firing by deleting it; only the call that deletes the row claims it.
	 *
	 * Re-arming replaces a row with a new id, so a moment read before it was re-armed is no longer claimable.
	 *
	 * @param CalculationMoment $moment The moment as read by findDue().
	 *
	 * @return bool True when this call claimed it.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function claim(CalculationMoment $moment): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($moment->getId(), IQueryBuilder::PARAM_INT)));

		return $qb->executeStatement() === 1;
	}//end claim()

	/**
	 * A mutable UTC copy of a clock, as the query builder's date parameter requires.
	 *
	 * @param DateTimeInterface $clock The clock.
	 *
	 * @return DateTime The UTC instant.
	 */
	private static function utc(DateTimeInterface $clock): DateTime {
		return DateTime::createFromInterface($clock)->setTimezone(new DateTimeZone('UTC'));
	}//end utc()
}//end class
