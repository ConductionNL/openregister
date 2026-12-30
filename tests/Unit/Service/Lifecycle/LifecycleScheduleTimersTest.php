<?php

/**
 * Unit tests for LifecycleScheduleTimers, LifecycleScheduleStep and LifecycleScheduleWrite.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimer\TimerSubject;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCA\OpenRegister\Service\Flow\Timer\SlaDayWalk;
use OCA\OpenRegister\Service\Flow\Timer\TimerDecision;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleReconciler;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleStep;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleTimers;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleWrite;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The timer commands a schedule step turns into, as the lifecycle actor.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
class LifecycleScheduleTimersTest extends TestCase {

	/** @var FlowTimerService&MockObject */
	private FlowTimerService $engine;

	/** @var FlowTimerMapperInterface&MockObject */
	private FlowTimerMapperInterface $store;

	private LifecycleScheduleTimers $timers;

	private DateTimeImmutable $now;

	protected function setUp(): void {
		parent::setUp();
		$this->engine = $this->createMock(FlowTimerService::class);
		$this->store = $this->createMock(FlowTimerMapperInterface::class);
		$this->timers = new LifecycleScheduleTimers(timers: $this->engine, store: $this->store);
		$this->now = new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone('Europe/Amsterdam'));
	}//end setUp()

	private function step(?FlowTimer $timer = null, ?string $reason = null): LifecycleScheduleStep {
		$object = new ObjectEntity();
		$object->setUuid('round-1');
		$object->setSchema('12');
		$object->setOrganisation('org-1');

		return new LifecycleScheduleStep(object: $object, name: 'close-booking', moment: null, timer: $timer, now: $this->now, reason: $reason);
	}//end step()

	private function timer(string $uuid, ?array $metadata): FlowTimer {
		$timer = new FlowTimer();
		$timer->setUuid($uuid);
		$timer->setMetadata($metadata);

		return $timer;
	}//end timer()

	public function testArmingRunsOneCalendarDayFromTheDayBefore(): void {
		$moment = new DateTimeImmutable('2027-01-15T23:59:00+01:00');
		$this->engine->expects(self::once())
			->method('arm')
			->with(
				self::callback(static fn (array $config): bool => $config['subjectType'] === 'object'
					&& $config['subjectUuid'] === 'round-1'
					&& $config['onExpiry'] === 'transition:close-booking'
					&& $config['sla'] === ['value' => 1, 'unit' => 'calendarDays']
					&& $config['anchorEventAt']->format('c') === '2027-01-14T22:59:00+00:00'),
				self::callback(fn (FlowTimerAct $act): bool => $act->isLifecycle() === true && $act->now === $this->now)
			);

		self::assertSame('armed', $this->timers->arm($this->step(), $moment));
	}//end testArmingRunsOneCalendarDayFromTheDayBefore()

	public function testTheAnchorPlusOneCalendarDayIsTheMomentAcrossADstChange(): void {
		// Amsterdam moves to summer time on 2027-03-28: the day before the 29th is 23 hours long.
		$moment = new DateTimeImmutable('2027-03-29T00:00:00', new DateTimeZone('Europe/Amsterdam'));
		$anchor = null;
		$this->engine->expects(self::once())
			->method('arm')
			->willReturnCallback(static function (array $config) use (&$anchor): mixed {
				$anchor = $config['anchorEventAt'];

				return new FlowTimer();
			});

		$this->timers->arm($this->step(), $moment);

		self::assertInstanceOf(DateTimeImmutable::class, $anchor);
		$fires = (new SlaDayWalk())->addCalendarDays($anchor, 1.0);
		self::assertSame($moment->getTimestamp(), $fires->getTimestamp());
	}//end testTheAnchorPlusOneCalendarDayIsTheMomentAcrossADstChange()

	public function testReArmingSupersedesFromTheNewAnchor(): void {
		$this->engine->expects(self::once())
			->method('supersede')
			->with(
				self::callback(static fn (TimerAnchorMove $move): bool => $move->uuid === 'timer-1'
					&& $move->anchorEventAt->format('c') === '2027-01-21T22:59:00+00:00'),
				self::callback(static fn (TimerChange $change): bool => $change->actor === FlowTimerAct::ACTOR_LIFECYCLE)
			);

		$result = $this->timers->rearm($this->step(timer: $this->timer('timer-1', null)), new DateTimeImmutable('2027-01-22T23:59:00+01:00'));

		self::assertSame('rearmed', $result);
	}//end testReArmingSupersedesFromTheNewAnchor()

	public function testCancellingNamesTheTimerAndTheReason(): void {
		$this->engine->expects(self::once())
			->method('cancelTimer')
			->with(
				self::callback(static fn (TimerDecision $decision): bool => $decision->uuid === 'timer-1' && $decision->reason === 'gone'),
				self::callback(fn (TimerChange $change): bool => $change->now === $this->now)
			);

		self::assertSame('cancelled', $this->timers->cancel($this->step(timer: $this->timer('timer-1', null)), 'gone'));
	}//end testCancellingNamesTheTimerAndTheReason()

	public function testOpenListsOnlyTheArmedLifecycleTimersByTransition(): void {
		$this->store->expects(self::once())
			->method('findBySubject')
			->with(
				self::callback(static fn (TimerSubject $subject): bool => $subject->type === 'object' && $subject->uuid === 'round-1'),
				[FlowTimer::STATE_ARMED]
			)
			->willReturn([
				$this->timer('timer-1', [LifecycleScheduleReconciler::METADATA_TRANSITION => 'close-booking']),
				$this->timer('timer-2', ['basis' => 'Awb 4:13']),
				$this->timer('timer-3', null),
			]);

		$open = $this->timers->open('round-1');

		self::assertSame(['close-booking'], array_keys($open));
		self::assertSame('timer-1', $open['close-booking']->getUuid());
	}//end testOpenListsOnlyTheArmedLifecycleTimersByTransition()

	public function testTheValueObjectsCarryWhatTheyAreGiven(): void {
		$step = $this->step(reason: 'why');
		$write = new LifecycleScheduleWrite(object: $step->object, annotation: ['field' => 'status'], properties: ['x' => []], now: $this->now);

		self::assertSame(['close-booking', null, null, 'why'], [$step->name, $step->moment, $step->timer, $step->reason]);
		self::assertSame([['field' => 'status'], ['x' => []], $this->now], [$write->annotation, $write->properties, $write->now]);
	}//end testTheValueObjectsCarryWhatTheyAreGiven()
}//end class
