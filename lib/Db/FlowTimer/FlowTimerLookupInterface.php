<?php

/**
 * FlowTimerLookupInterface: one role of FlowTimerMapperInterface.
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

use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\IdCursor;

/**
 * Find flow timers by uuid, subject, run or state.
 */
interface FlowTimerLookupInterface {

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
	public function findByUuid(string $uuid): FlowTimer;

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
	public function findBySubject(TimerSubject $subject, array $states = []): array;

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
	public function findOpenByRun(string $runUuid): array;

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
	public function findByStatePaged(string $state, IdCursor $cursor): array;
}//end interface
