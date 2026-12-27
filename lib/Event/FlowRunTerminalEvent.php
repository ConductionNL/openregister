<?php

/**
 * A flow run was persisted in a terminal status.
 *
 * Dispatched from the ONE choke point every terminal write passes —
 * {@see \OCA\OpenRegister\Db\FlowRunMapper::update()} — rather than from
 * each of the several service sites that set a terminal status, so no new
 * failure path can forget it. It may fire MORE THAN ONCE for one run (the
 * stale-run reaper can observe terminality again, and later updates of a
 * terminal run re-trigger it); every listener must therefore be idempotent,
 * which the task cancellation propagation is by construction (design D-8).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * Carries the terminal run's identity, status and failed-write count.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
 */
class FlowRunTerminalEvent extends Event {

	/**
	 * How many item writes failed in the run.
	 *
	 * @var integer
	 */
	private int $failedWrites = 0;

	/**
	 * Constructor.
	 *
	 * @param string $runUuid The run's public uuid.
	 * @param string $status The terminal status it was persisted with.
	 */
	public function __construct(
		private readonly string $runUuid,
		private readonly string $status,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * The run's public uuid.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	public function getRunUuid(): string {
		return $this->runUuid;
	}//end getRunUuid()

	/**
	 * The terminal status.
	 *
	 * @return string One of FlowRun::TERMINAL.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	public function getStatus(): string {
		return $this->status;
	}//end getStatus()

	/**
	 * This event with the run's failed-write count.
	 *
	 * @param int $count How many item writes failed in the run.
	 *
	 * @return static A copy carrying the count.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function withFailedWrites(int $count): static {
		$copy = clone $this;
		$copy->failedWrites = max(0, $count);

		return $copy;
	}//end withFailedWrites()

	/**
	 * How many item writes failed in the run; a completed run with failed writes
	 * must not advance an incremental cursor past them.
	 *
	 * @return integer The count, 0 when none failed.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function getFailedWrites(): int {
		return $this->failedWrites;
	}//end getFailedWrites()
}//end class
