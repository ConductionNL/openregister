<?php

/**
 * FlowTimerSweepsInterface: one role of FlowTimerMapperInterface.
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

/**
 * The due expiries and rungs the timer sweep fires.
 */
interface FlowTimerSweepsInterface {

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
	public function findDueExpiries(DateTimeInterface $now, int $limit): array;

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
	public function findDueRungs(DateTimeInterface $now, int $limit): array;
}//end interface
