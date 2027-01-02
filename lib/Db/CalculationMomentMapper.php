<?php

/**
 * The calculation moments, stored as FlowTimer rows with purpose `moment`.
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
use Symfony\Component\Uid\Uuid;

/**
 * Arms, reads and claims calculation moments on the FlowTimer table (design D-4).
 *
 * Every write goes straight through the timer mapper, never through
 * FlowTimerService, so a moment writes no ledger row, gets no calendar and no
 * projection, and raises no FlowTimerFiredEvent. At most one armed moment
 * exists per object and subject: arming replaces the earlier one.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4() is the codebase's uuid generator.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
class CalculationMomentMapper {

	/**
	 * Constructor.
	 *
	 * @param FlowTimerMapperInterface $timers The timer table.
	 */
	public function __construct(private readonly FlowTimerMapperInterface $timers) {
	}//end __construct()

	/**
	 * Arm a moment, replacing the armed one for the same object and subject.
	 *
	 * @param CalculationMoment $moment The moment, with its object, subject and instant.
	 *
	 * @return CalculationMoment The stored moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function arm(CalculationMoment $moment): CalculationMoment {
		$this->disarm(objectUuid: $moment->getObjectUuid(), subject: $moment->getSubject());
		$stored = $this->timers->insert(
			$moment->toTimer(uuid: Uuid::v4()->toRfc4122(), armedAt: new DateTime('now', new DateTimeZone('UTC')))
		);

		return CalculationMoment::fromTimer(timer: $stored);
	}//end arm()

	/**
	 * Arm a failed moment again at a later instant.
	 *
	 * @param CalculationMoment $moment The moment that failed.
	 * @param DateTimeInterface $dueAt  When to try again.
	 *
	 * @return CalculationMoment The re-armed moment.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function retry(CalculationMoment $moment, DateTimeInterface $dueAt): CalculationMoment {
		$again = new CalculationMoment();
		$again->setObjectUuid($moment->getObjectUuid());
		$again->setRegisterId($moment->getRegisterId());
		$again->setSchemaId($moment->getSchemaId());
		$again->setSubject($moment->getSubject());

		return $this->arm(moment: $again->at(dueAt: $dueAt));
	}//end retry()

	/**
	 * Delete the moment of one object and subject.
	 *
	 * @param string $objectUuid The object's uuid.
	 * @param string $subject    `calc:<name>` or `rule:<key>`.
	 *
	 * @return int How many rows were deleted.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function disarm(string $objectUuid, string $subject): int {
		return $this->timers->deleteMoments(objectUuid: $objectUuid, subject: $subject);
	}//end disarm()

	/**
	 * Delete every moment of an object (terminal state, deletion).
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return int How many rows were deleted.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function deleteForObject(string $objectUuid): int {
		return $this->timers->deleteMoments(objectUuid: $objectUuid);
	}//end deleteForObject()

	/**
	 * The armed moments whose instant has passed, earliest first.
	 *
	 * @param DateTimeInterface $now   The worker instant.
	 * @param int               $limit The batch limit.
	 *
	 * @return array<int, CalculationMoment> The due moments.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function findDue(DateTimeInterface $now, int $limit): array {
		$utc = DateTime::createFromInterface($now)->setTimezone(new DateTimeZone('UTC'));

		return array_map(
			static fn (FlowTimer $timer): CalculationMoment => CalculationMoment::fromTimer(timer: $timer),
			$this->timers->findDueMoments(now: $utc, limit: $limit)
		);
	}//end findDue()

	/**
	 * Claim a due moment once, then delete its row: a moment keeps no history.
	 *
	 * A moment re-armed after it was read has a new row, so the old claim fails.
	 *
	 * @param CalculationMoment $moment The due moment, as read.
	 *
	 * @return bool True when this caller won the claim.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function claim(CalculationMoment $moment): bool {
		$uuid = (string) $moment->getId();
		if ($uuid === '' || $this->timers->claimFired(uuid: $uuid, firedAt: new DateTime('now', new DateTimeZone('UTC'))) === false) {
			return false;
		}

		$this->timers->deleteMoments(objectUuid: $moment->getObjectUuid(), subject: $moment->getSubject());

		return true;
	}//end claim()
}//end class
