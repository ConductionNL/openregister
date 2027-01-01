<?php

/**
 * CheckFlowTimerInvariants: COUNTS timer-store defects and reports them; it
 * never repairs them quietly.
 *
 * Four invariants (design.md, Migration Plan step 5 and D-9): every armed
 * timer has a non-NULL `fire_at`; every suspended timer has a NULL `fire_at`
 * and a NULL `running_since`; and no armed or suspended timer's task subject
 * is terminal or absent. A non-zero count is a defect in whoever completed
 * the subject or wrote the budget — cancelling the orphan here would hide
 * exactly the bug the count exists to surface.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Repair\Support\FlowTimerTables;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reports armed-without-fire_at, suspended-with-fire_at and orphaned timers.
 */
class CheckFlowTimerInvariants implements IRepairStep {

	/**
	 * Rows read per page.
	 *
	 * @var int
	 */
	private const PAGE = 500;

	/**
	 * The timer table.
	 *
	 * @var FlowTimerMapperInterface
	 */
	private readonly FlowTimerMapperInterface $timers;

	/**
	 * The task table, for subject existence and terminality.
	 *
	 * @var TaskMapperInterface
	 */
	private readonly TaskMapperInterface $tasks;

	/**
	 * Constructor.
	 *
	 * @param FlowTimerTables $pair The timer table and the task table the flow timer check reads.
	 * @param LoggerInterface $logger Diagnostics.
	 */
	public function __construct(
		FlowTimerTables $pair,
		private readonly LoggerInterface $logger,
	) {
		$this->timers = $pair->timers;
		$this->tasks = $pair->tasks;

	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function getName(): string {
		return 'Check business-timer invariants (armed fire_at, suspended NULLs, orphaned timers) and report defects';
	}//end getName()

	/**
	 * Run the check. Reports counts; mutates nothing.
	 *
	 * @param IOutput $output Output interface for status messages.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$counts = $this->measure();
		} catch (Throwable $failure) {
			// A fresh install has no table yet when this runs pre-seed; say so rather than fail the upgrade.
			$this->logger->warning('[CheckFlowTimerInvariants] Check skipped: ' . $failure->getMessage());
			$output->warning('Business-timer invariant check skipped: ' . $failure->getMessage());

			return;
		}

		if (array_sum($counts) === 0) {
			$output->info(self::summary(counts: $counts));

			return;
		}

		$this->reportDefects(counts: $counts, output: $output);
	}//end run()

	/**
	 * The counts line.
	 *
	 * @param array{armedWithoutFireAt: int, suspendedWithClock: int, orphaned: int} $counts The defect counts.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	private static function summary(array $counts): string {
		return sprintf(
			'Business-timer invariants: %d armed without fire_at, %d suspended with fire_at or running_since, %d orphaned (subject terminal or absent).',
			$counts['armedWithoutFireAt'],
			$counts['suspendedWithClock'],
			$counts['orphaned']
		);
	}//end summary()

	/**
	 * Warn about the defects and log them with their counts; nothing is cancelled.
	 *
	 * @param array{armedWithoutFireAt: int, suspendedWithClock: int, orphaned: int} $counts The defect counts.
	 * @param IOutput                                                                 $output Migration output handle.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	private function reportDefects(array $counts, IOutput $output): void {
		$message = self::summary(counts: $counts);
		$output->warning($message . ' These are DEFECTS in whoever completed the subject; they are reported, not cancelled.');
		$this->logger->warning('[CheckFlowTimerInvariants] ' . $message, $counts);
	}//end reportDefects()

	/**
	 * Count the defects across the armed and suspended timers.
	 *
	 * @return array{armedWithoutFireAt: int, suspendedWithClock: int, orphaned: int} The counts.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	public function measure(): array {
		$counts = ['armedWithoutFireAt' => 0, 'suspendedWithClock' => 0, 'orphaned' => 0];

		foreach ([FlowTimer::STATE_ARMED, FlowTimer::STATE_SUSPENDED] as $state) {
			$this->inspectState(state: $state, counts: $counts);
		}

		return $counts;
	}//end measure()

	/**
	 * Inspect every timer in one state, page by page.
	 *
	 * @param string                                                               $state  The timer state.
	 * @param array{armedWithoutFireAt: int, suspendedWithClock: int, orphaned: int} $counts The running counts, by reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	private function inspectState(string $state, array &$counts): void {
		$afterId = 0;
		$more = true;
		while ($more === true) {
			$page = $this->timers->findByStatePaged(state: $state, cursor: new IdCursor(afterId: $afterId, limit: self::PAGE));
			foreach ($page as $timer) {
				$afterId = (int)$timer->getId();
				$this->inspect(timer: $timer, counts: $counts);
			}

			$more = (count($page) === self::PAGE);
		}
	}//end inspectState()

	/**
	 * Inspect one open timer against the invariants.
	 *
	 * @param FlowTimer $timer The timer.
	 * @param array{armedWithoutFireAt: int, suspendedWithClock: int, orphaned: int} $counts The running counts, by reference.
	 *
	 * @return void
	 */
	private function inspect(FlowTimer $timer, array &$counts): void {
		if ($this->isArmedWithoutFireAt(timer: $timer) === true) {
			$counts['armedWithoutFireAt']++;
		}

		if ($this->isSuspendedWithClock(timer: $timer) === true) {
			$counts['suspendedWithClock']++;
		}

		if ($this->isOrphaned(timer: $timer) === true) {
			$counts['orphaned']++;
		}
	}//end inspect()

	/**
	 * Whether an armed timer has no moment to fire at.
	 *
	 * @param FlowTimer $timer The timer.
	 *
	 * @return boolean
	 */
	private function isArmedWithoutFireAt(FlowTimer $timer): bool {
		return $timer->getState() === FlowTimer::STATE_ARMED && $timer->getFireAt() === null;
	}//end isArmedWithoutFireAt()

	/**
	 * Whether a suspended timer still carries a running clock.
	 *
	 * @param FlowTimer $timer The timer.
	 *
	 * @return boolean
	 */
	private function isSuspendedWithClock(FlowTimer $timer): bool {
		return $timer->getState() === FlowTimer::STATE_SUSPENDED && ($timer->getFireAt() !== null || $timer->getRunningSince() !== null);
	}//end isSuspendedWithClock()

	/**
	 * Whether a timer's task subject is terminal or absent.
	 *
	 * @param FlowTimer $timer The timer.
	 *
	 * @return boolean
	 */
	private function isOrphaned(FlowTimer $timer): bool {
		return $timer->getSubjectType() === 'task' && $this->taskIsTerminalOrAbsent(uuid: (string)$timer->getSubjectUuid()) === true;
	}//end isOrphaned()

	/**
	 * Whether a task subject is terminal or does not exist.
	 *
	 * @param string $uuid The task uuid.
	 *
	 * @return boolean True when the timer is orphaned.
	 */
	private function taskIsTerminalOrAbsent(string $uuid): bool {
		try {
			return $this->tasks->findByUuid(uuid: $uuid)->isInTerminalState();
		} catch (DoesNotExistException) {
			return true;
		}
	}//end taskIsTerminalOrAbsent()
}//end class
