<?php

/**
 * Unit tests for LifecycleScheduleReconciler and LifecycleFireMoment.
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

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCA\OpenRegister\Service\Flow\Timer\TimerDecision;
use OCA\OpenRegister\Service\Lifecycle\LifecycleFireMoment;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleReconciler;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleWrite;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * One armed timer per object and `firesAt` transition, while the object is in a source state.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
class LifecycleScheduleReconcilerTest extends TestCase {

	private const ZONE = 'Europe/Amsterdam';

	/** @var FlowTimerService&MockObject */
	private FlowTimerService $timers;

	/** @var FlowTimerMapperInterface&MockObject */
	private FlowTimerMapperInterface $store;

	private LifecycleScheduleReconciler $reconciler;

	private DateTimeImmutable $now;

	protected function setUp(): void {
		parent::setUp();
		$this->timers = $this->createMock(originalClassName: FlowTimerService::class);
		$this->store = $this->createMock(originalClassName: FlowTimerMapperInterface::class);
		$this->reconciler = new LifecycleScheduleReconciler(timers: $this->timers, store: $this->store, moments: new LifecycleFireMoment(zone: self::ZONE));
		$this->now = new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone(self::ZONE));
	}//end setUp()

	/**
	 * @return array<string, mixed>
	 */
	private static function annotation(): array {
		return [
			'field' => 'status',
			'transitions' => [
				'close-booking' => ['from' => ['booking-open'], 'to' => 'booking-closed', 'firesAt' => 'bookingClosesAt'],
				'close' => ['from' => ['booking-closed'], 'to' => 'closed'],
			],
		];
	}//end annotation()

	/**
	 * @return array<string, mixed>
	 */
	private static function properties(): array {
		return [
			'status' => ['type' => 'string', 'enum' => ['booking-open', 'booking-closed', 'closed']],
			'bookingClosesAt' => ['type' => 'string', 'format' => 'date-time'],
		];
	}//end properties()

	/**
	 * @param array<string, mixed> $data
	 */
	private function round(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('round-1');
		$object->setSchema('12');
		$object->setOrganisation('org-1');
		$object->setObject($data);

		return $object;
	}//end round()

	private function armedTimer(string $fireAt): FlowTimer {
		$timer = new FlowTimer();
		$timer->setUuid('timer-1');
		$timer->setState(FlowTimer::STATE_ARMED);
		$timer->setFireAt(new DateTime($fireAt, new DateTimeZone(self::ZONE)));
		$timer->setMetadata([LifecycleScheduleReconciler::METADATA_TRANSITION => 'close-booking']);

		return $timer;
	}//end armedTimer()

	/**
	 * @param array<int, FlowTimer> $timers
	 */
	private function openTimers(array $timers): void {
		$this->store->method('findBySubject')->willReturn($timers);
	}//end openTimers()

	public function testAnObjectInTheSourceStateWithADateArmsOneLifecycleTimer(): void {
		$this->openTimers(timers: []);
		$this->timers->expects(self::once())
			->method('arm')
			->with(
				self::callback(callback: function (array $config): bool {
					self::assertSame(expected: 'object', actual: $config['subjectType']);
					self::assertSame(expected: 'round-1', actual: $config['subjectUuid']);
					self::assertSame(expected: 'org-1', actual: $config['organisation']);
					self::assertSame(expected: 'expiry', actual: $config['purpose']);
					self::assertSame(expected: 'none', actual: $config['legalEffect']);
					self::assertSame(expected: 'transition:close-booking', actual: $config['onExpiry']);
					self::assertSame(expected: ['value' => 1, 'unit' => 'calendarDays'], actual: $config['sla']);
					self::assertSame(expected: '2027-01-14T22:59:00+00:00', actual: $config['anchorEventAt']->format('c'), message: 'one calendar day before the moment, in UTC');
					self::assertSame(expected: 'close-booking', actual: $config['metadata'][LifecycleScheduleReconciler::METADATA_TRANSITION]);

					return true;
				}),
				self::callback(callback: static fn (FlowTimerAct $act): bool => $act->isLifecycle() === true && $act->actor === FlowTimerAct::ACTOR_LIFECYCLE)
			);

		$done = $this->reconciler->reconcile(
			write: new LifecycleScheduleWrite(object: $this->round(data: ['status' => 'booking-open', 'bookingClosesAt' => '2027-01-15T23:59:00+01:00']), annotation: self::annotation(), properties: self::properties(), now: $this->now),
		);

		self::assertSame(expected: ['close-booking' => 'armed'], actual: $done);
	}//end testAnObjectInTheSourceStateWithADateArmsOneLifecycleTimer()

	public function testAnUnchangedDateKeepsTheTimer(): void {
		$this->openTimers(timers: [$this->armedTimer(fireAt: '2027-01-15 23:59:00')]);
		$this->timers->expects(self::never())->method('arm');
		$this->timers->expects(self::never())->method('supersede');
		$this->timers->expects(self::never())->method('cancelTimer');

		$done = $this->reconciler->reconcile(
			write: new LifecycleScheduleWrite(object: $this->round(data: ['status' => 'booking-open', 'bookingClosesAt' => '2027-01-15T23:59:00+01:00']), annotation: self::annotation(), properties: self::properties(), now: $this->now),
		);

		self::assertSame(expected: ['close-booking' => 'kept'], actual: $done);
	}//end testAnUnchangedDateKeepsTheTimer()

	public function testAMovedDateSupersedesTheTimer(): void {
		$this->openTimers(timers: [$this->armedTimer(fireAt: '2027-01-15 23:59:00')]);
		$this->timers->expects(self::never())->method('arm');
		$this->timers->expects(self::once())
			->method('supersede')
			->with(
				self::callback(callback: static fn (TimerAnchorMove $move): bool => $move->uuid === 'timer-1'
					&& $move->anchorEventAt->format('c') === '2027-01-21T22:59:00+00:00'),
				self::callback(callback: static fn (TimerChange $change): bool => $change->actor === FlowTimerAct::ACTOR_LIFECYCLE)
			);

		$done = $this->reconciler->reconcile(
			write: new LifecycleScheduleWrite(object: $this->round(data: ['status' => 'booking-open', 'bookingClosesAt' => '2027-01-22T23:59:00+01:00']), annotation: self::annotation(), properties: self::properties(), now: $this->now),
		);

		self::assertSame(expected: ['close-booking' => 'rearmed'], actual: $done);
	}//end testAMovedDateSupersedesTheTimer()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function noLongerScheduled(): array {
		return [
			'left the source state' => [['status' => 'booking-closed', 'bookingClosesAt' => '2027-01-15T23:59:00+01:00']],
			'date cleared' => [['status' => 'booking-open', 'bookingClosesAt' => '']],
			'date unreadable' => [['status' => 'booking-open', 'bookingClosesAt' => 'next friday-ish']],
		];
	}//end noLongerScheduled()

	/**
	 * @param array<string, mixed> $data
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('noLongerScheduled')]
	public function testAnObjectNoLongerScheduledCancelsItsTimer(array $data): void {
		$this->openTimers(timers: [$this->armedTimer(fireAt: '2027-01-15 23:59:00')]);
		$this->timers->expects(self::once())
			->method('cancelTimer')
			->with(self::callback(callback: static fn (TimerDecision $decision): bool => $decision->uuid === 'timer-1' && $decision->reason !== null));

		$done = $this->reconciler->reconcile(
			write: new LifecycleScheduleWrite(object: $this->round(data: $data), annotation: self::annotation(), properties: self::properties(), now: $this->now),
		);

		self::assertSame(expected: ['close-booking' => 'cancelled'], actual: $done);
	}//end testAnObjectNoLongerScheduledCancelsItsTimer()

	public function testAnObjectOutsideTheSourceStateWithoutATimerArmsNothing(): void {
		$this->openTimers(timers: []);
		$this->timers->expects(self::never())->method('arm');

		$done = $this->reconciler->reconcile(
			write: new LifecycleScheduleWrite(object: $this->round(data: ['status' => 'closed', 'bookingClosesAt' => '2027-01-15T23:59:00+01:00']), annotation: self::annotation(), properties: self::properties(), now: $this->now),
		);

		self::assertSame(expected: ['close-booking' => 'kept'], actual: $done);
	}//end testAnObjectOutsideTheSourceStateWithoutATimerArmsNothing()

	public function testASchemaWithoutFiresAtReadsNoTimers(): void {
		$this->store->expects(self::never())->method('findBySubject');

		$annotation = ['field' => 'status', 'transitions' => ['close' => ['from' => ['open'], 'to' => 'closed']]];
		$done = $this->reconciler->reconcile(
			write: new LifecycleScheduleWrite(object: $this->round(data: ['status' => 'open']), annotation: $annotation, properties: [], now: $this->now),
		);

		self::assertSame(expected: [], actual: $done);
	}//end testASchemaWithoutFiresAtReadsNoTimers()

	public function testAGraphBlockSchedulesNothing(): void {
		self::assertSame(expected: [], actual: $this->reconciler->scheduled(['field' => 'fase', 'graph' => ['schema' => 'fase'], 'transitions' => self::annotation()['transitions']]));
	}//end testAGraphBlockSchedulesNothing()

	public function testADeletedObjectHasEveryOpenTimerCancelled(): void {
		$this->openTimers(timers: [$this->armedTimer(fireAt: '2027-01-15 23:59:00')]);
		$this->timers->expects(self::once())
			->method('cancelTimer')
			->with(
				self::callback(callback: static fn (TimerDecision $decision): bool => $decision->uuid === 'timer-1' && $decision->reason === 'The object was deleted.'),
				self::anything()
			);

		$done = $this->reconciler->cancelAll(object: $this->round(data: ['status' => 'booking-open']), now: $this->now);

		self::assertSame(expected: ['close-booking' => 'cancelled'], actual: $done);
	}//end testADeletedObjectHasEveryOpenTimerCancelled()

	public function testADeletedObjectWithoutTimersCancelsNothing(): void {
		$this->openTimers(timers: []);
		$this->timers->expects(self::never())->method('cancelTimer');

		self::assertSame(expected: [], actual: $this->reconciler->cancelAll(object: $this->round(data: ['status' => 'booking-open']), now: $this->now));
	}//end testADeletedObjectWithoutTimersCancelsNothing()

	public function testADateFiresAtTheStartOfTheNextDay(): void {
		$moments = new LifecycleFireMoment(zone: self::ZONE);

		self::assertSame(expected: '2027-01-16T00:00:00+01:00', actual: $moments->of('2027-01-15', 'date')?->format('c'));
		self::assertSame(expected: '2027-01-15T23:59:00+01:00', actual: $moments->of('2027-01-15T23:59:00+01:00', 'date-time')?->format('c'));
		self::assertNull(actual: $moments->of('15-01-2027', 'date'));
		self::assertNull(actual: $moments->of(null, 'date-time'));
	}//end testADateFiresAtTheStartOfTheNextDay()
}//end class
