<?php

/**
 * FlowTimerWritesInterface: one role of FlowTimerMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\FlowTimer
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

namespace OCA\OpenRegister\Db\FlowTimer;

use DateTimeInterface;
use OCA\OpenRegister\Db\FlowTimer;
use OCP\AppFramework\Db\Entity;

/**
 * Arm, update and claim flow timers.
 */
interface FlowTimerWritesInterface {

	/**
	 * Insert, stamping `created`.
	 *
	 * @param Entity $entity The timer to insert.
	 *
	 * @return FlowTimer The inserted timer, with its id.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	public function insert(Entity $entity): FlowTimer;

	/**
	 * Update, stamping `updated`.
	 *
	 * @param Entity $entity The timer to update.
	 *
	 * @return FlowTimer The updated timer.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	public function update(Entity $entity): FlowTimer;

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
	public function claimFired(string $uuid, DateTimeInterface $firedAt): bool;
}//end interface
