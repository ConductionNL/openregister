<?php

/**
 * Pins what the calendar-change recompute job does with its argument.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\JobRuntime;
use DateTime;
use OCA\OpenRegister\BackgroundJob\RecomputeTimersForCalendarJob;
use OCA\OpenRegister\BackgroundJob\RecomputeTimersForCalendarJobServices;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Kernel\Contracts\FlowTimerControlInterface;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\Timer\CalendarBatch;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecompute;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\BackgroundJob\RecomputeTimersForCalendarJob::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\JobRuntime::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\RecomputeTimersForCalendarJobServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\CalendarBatch::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimer::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdCursor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\TimerChange::class)]
final class RecomputeTimersForCalendarJobTest extends TestCase {

	/**
	 * The timers.
	 *
	 * @var FlowTimerMapperInterface&MockObject
	 */
	private FlowTimerMapperInterface&MockObject $timers;

	/**
	 * The supersession path.
	 *
	 * @var FlowTimerControlInterface&MockObject
	 */
	private FlowTimerControlInterface&MockObject $service;

	/**
	 * The rule.
	 *
	 * @var CalendarRecompute&MockObject
	 */
	private CalendarRecompute&MockObject $recompute;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->timers    = $this->createMock(FlowTimerMapperInterface::class);
		$this->service   = $this->createMock(FlowTimerControlInterface::class);
		$this->recompute = $this->createMock(CalendarRecompute::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The job under test.
	 *
	 * @return RecomputeTimersForCalendarJob
	 */
	private function job(): RecomputeTimersForCalendarJob {
		return new RecomputeTimersForCalendarJob(
			new JobRuntime($this->createMock(ITimeFactory::class), $this->logger),
			new RecomputeTimersForCalendarJobServices($this->timers, $this->service, $this->recompute)
		);
	}//end job()

	/**
	 * Run the protected run() with an argument.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return void
	 */
	private function runWith(mixed $argument): void {
		(new ReflectionMethod(RecomputeTimersForCalendarJob::class, 'run'))->invoke($this->job(), $argument);
	}//end runWith()

	/**
	 * A missing slug or version does nothing but warn.
	 *
	 * @return void
	 */
	public function testAnIncompleteArgumentDoesNothing(): void {
		$this->recompute->expects($this->never())->method('recompute');
		$this->recompute->expects($this->never())->method('markRan');
		$this->logger->expects($this->exactly(3))->method('warning');

		$this->runWith(['slug' => 'nl', 'version' => ' ']);
		$this->runWith(['version' => '1.0.0']);
		$this->runWith('not an array');
	}//end testAnIncompleteArgumentDoesNothing()

	/**
	 * Every open timer is offered, superseded with the calendar reason naming
	 * the version, and the version is marked.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-calendar-change-re-projects-the-timers-that-depend-on-it
	 *
	 * @return void
	 */
	public function testTheOpenTimersAreSupersededAndTheVersionMarked(): void {
		$armed = new FlowTimer();
		$armed->setId(7);
		$armed->setUuid('t-armed');
		$armed->setAnchorAt(new DateTime('2026-01-05T09:00:00+00:00'));
		$this->timers->method('findByStatePaged')->willReturnCallback(
			static fn (string $state, IdCursor $cursor): array => ($state === FlowTimer::STATE_ARMED && $cursor->afterId === 0 && $cursor->limit === 500) ? [$armed] : []
		);
		$this->service->expects($this->once())->method('supersede')->with(
			new TimerAnchorMove(uuid: 't-armed', anchorEventAt: $armed->getAnchorAt()),
			new TimerChange(reason: 'calendar-changed: nl version 2.0.0', actor: 'calendar-recompute')
		);
		$this->recompute->expects($this->once())->method('recompute')->willReturnCallback(
			function (CalendarBatch $batch): array {
				$this->assertSame('nl', $batch->slug);
				$this->assertSame('2.0.0', $batch->version);
				foreach ($batch->timers as $timer) {
					($batch->supersede)($timer, $batch->reason());
				}

				return ['examined' => 1, 'moved' => 1, 'unchanged' => 0, 'unresolvable' => 0, 'deferred' => 0, 'skipped' => false];
			}
		);
		$this->recompute->expects($this->once())->method('markRan')->with('nl', '2.0.0');

		$this->runWith(['slug' => ' nl ', 'version' => '2.0.0']);
	}//end testTheOpenTimersAreSupersededAndTheVersionMarked()

	/**
	 * A skipped pass and a failed pass are not marked.
	 *
	 * @return void
	 */
	public function testASkippedOrFailedPassIsNotMarked(): void {
		$this->recompute->method('recompute')->willReturnOnConsecutiveCalls(
			['examined' => 0, 'moved' => 0, 'unchanged' => 0, 'unresolvable' => 0, 'deferred' => 0, 'skipped' => true],
			$this->throwException(new RuntimeException('boom'))
		);
		$this->recompute->expects($this->never())->method('markRan');
		$this->logger->expects($this->once())->method('error');

		$this->runWith(['slug' => 'nl', 'version' => '2.0.0']);
		$this->runWith(['slug' => 'nl', 'version' => '2.0.0']);
	}//end testASkippedOrFailedPassIsNotMarked()

	/**
	 * A timer page that cannot be read ends the candidate list there, and says which state and calendar.
	 *
	 * @return void
	 */
	public function testAnUnreadableTimerPageEndsTheCandidatesWithAnError(): void {
		$asked = [];
		$this->timers->method('findByStatePaged')->willReturnCallback(
			static function (string $state, IdCursor $cursor) use (&$asked): array {
				$asked[] = $state;
				throw new RuntimeException('timeout');
			}
		);
		$this->logger->expects($this->once())
			->method('error')
			->with('[RecomputeTimersForCalendarJob] could not page '.FlowTimer::STATE_ARMED.' timers for nl: timeout');
		$offered = [];
		$this->recompute->method('recompute')->willReturnCallback(
			static function (CalendarBatch $batch) use (&$offered): array {
				foreach ($batch->timers as $timer) {
					$offered[] = $timer;
				}

				return ['examined' => 0, 'moved' => 0, 'unchanged' => 0, 'unresolvable' => 0, 'deferred' => 0, 'skipped' => false];
			}
		);

		$this->runWith(['slug' => 'nl', 'version' => '2.0.0']);

		// The failure stops the whole list: the suspended timers are not paged either.
		$this->assertSame([FlowTimer::STATE_ARMED], $asked);
		$this->assertSame([], $offered);
	}//end testAnUnreadableTimerPageEndsTheCandidatesWithAnError()
	/**
	 * The timers offered to the rule for one run, keyed as the candidate list yields them.
	 *
	 * @return array<int|string, int> Timer ids by yielded key.
	 */
	private function offeredIds(): array {
		$offered = [];
		$this->recompute->method('recompute')->willReturnCallback(
			static function (CalendarBatch $batch) use (&$offered): array {
				foreach ($batch->timers as $key => $timer) {
					$offered[$key] = (int)$timer->getId();
				}

				return ['examined' => 0, 'moved' => 0, 'unchanged' => 0, 'unresolvable' => 0, 'deferred' => 0, 'skipped' => false];
			}
		);
		$this->runWith(['slug' => 'nl', 'version' => '2.0.0']);

		return $offered;
	}//end offeredIds()

	/**
	 * Timers with the given ids.
	 *
	 * @param array<int> $ids The ids.
	 *
	 * @return array<FlowTimer>
	 */
	private static function timersWithIds(array $ids): array {
		return array_map(
			static function (int $id): FlowTimer {
				$timer = new FlowTimer();
				$timer->setId($id);
				return $timer;
			},
			$ids
		);
	}//end timersWithIds()

	/**
	 * A full page asks for the next page after its highest id; a short page ends that state; both states are walked in order.
	 *
	 * @return void
	 */
	public function testAFullPageIsFollowedFromItsHighestIdAndBothStatesAreWalked(): void {
		$asked = [];
		$full  = self::timersWithIds(range(1, 500));
		$this->timers->method('findByStatePaged')->willReturnCallback(
			static function (string $state, IdCursor $cursor) use (&$asked, $full): array {
				$asked[] = $state.'@'.$cursor->afterId;
				if ($state === FlowTimer::STATE_ARMED) {
					return match ($cursor->afterId) {
						0 => $full,
						500 => self::timersWithIds([600]),
						default => [],
					};
				}

				return self::timersWithIds([700]);
			}
		);

		$offered = $this->offeredIds();

		$this->assertSame(['armed@0', 'armed@500', 'suspended@0'], $asked);
		$this->assertSame(array_merge(range(1, 500), [600, 700]), $offered);
		$this->assertSame(range(0, 501), array_keys($offered));
	}//end testAFullPageIsFollowedFromItsHighestIdAndBothStatesAreWalked()

	/**
	 * A full page followed by an empty one ends the state without a third read.
	 *
	 * @return void
	 */
	public function testAnEmptyPageAfterAFullOneEndsTheState(): void {
		$asked = [];
		$full  = self::timersWithIds(range(1, 500));
		$this->timers->method('findByStatePaged')->willReturnCallback(
			static function (string $state, IdCursor $cursor) use (&$asked, $full): array {
				$asked[] = $state.'@'.$cursor->afterId;
				return ($state === FlowTimer::STATE_ARMED && $cursor->afterId === 0) ? $full : [];
			}
		);

		$this->assertCount(500, $this->offeredIds());
		$this->assertSame(['armed@0', 'armed@500', 'suspended@0'], $asked);
	}//end testAnEmptyPageAfterAFullOneEndsTheState()

	/**
	 * A suspended page that cannot be read keeps the armed timers already offered and stops there.
	 *
	 * @return void
	 */
	public function testAnUnreadableSecondStateKeepsWhatWasAlreadyOffered(): void {
		$this->timers->method('findByStatePaged')->willReturnCallback(
			static function (string $state, IdCursor $cursor): array {
				if ($state === FlowTimer::STATE_SUSPENDED) {
					throw new RuntimeException('gone');
				}

				return self::timersWithIds([3, 9]);
			}
		);
		$this->logger->expects($this->once())
			->method('error')
			->with('[RecomputeTimersForCalendarJob] could not page '.FlowTimer::STATE_SUSPENDED.' timers for nl: gone');

		$this->assertSame([3, 9], $this->offeredIds());
	}//end testAnUnreadableSecondStateKeepsWhatWasAlreadyOffered()
}//end class
