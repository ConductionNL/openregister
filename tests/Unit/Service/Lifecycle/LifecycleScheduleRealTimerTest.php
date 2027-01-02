<?php

/**
 * Unit tests: a lifecycle timer armed through the real timer engine fires at the declared moment.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Flow\Timer\EscalationLadderService;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerArithmetic;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerDefinitionStore;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerStorage;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerSubjects;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleStep;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleTimers;
use OCA\OpenRegister\Service\Lifecycle\LifecycleStepTiming;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Tests\Unit\Service\Flow\Timer\InMemoryTimerStore;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The reconciler's `kept` branch compares the stored `fireAt` with the declared moment exactly, so the
 * real SLA arithmetic has to land on that moment, also across a DST change.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
class LifecycleScheduleRealTimerTest extends TestCase {

	private LifecycleScheduleTimers $timers;

	private InMemoryTimerStore $store;

	protected function setUp(): void {
		parent::setUp();
		$this->store = new InMemoryTimerStore(db: $this->createMock(type: IDBConnection::class));
		$definitions = $this->createMock(type: FlowTimerDefinitionStore::class);
		$definitions->method('calendars')->willReturn(self::calendars());
		$definitions->method('ladders')->willReturn([]);
		$calculator = new SlaCalculator();
		$service = new FlowTimerService(
			storage: new FlowTimerStorage(timers: $this->store->timerMapper(), fires: $this->store->fireMapper(), events: $this->store->eventMapper(), db: $this->createMock(type: IDBConnection::class)),
			subjects: new FlowTimerSubjects(tasks: $this->store->taskMapper(), taskService: $this->createMock(type: TaskService::class), dispatcher: $this->createMock(type: IEventDispatcher::class), objects: null),
			arithmetic: new FlowTimerArithmetic(
				calendars: new WorkingCalendarService(definitions: $definitions),
				calculator: $calculator,
				ladder: new EscalationLadderService(definitions: $definitions, calculator: $calculator)
			),
			logger: new NullLogger()
		);
		$this->timers = new LifecycleScheduleTimers(timers: $service, store: $this->store->timerMapper());
	}//end setUp()

	/**
	 * The seeded working calendars.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function calendars(): array {
		$data = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/flow_timer_register.json'), true);
		$calendars = [];
		foreach ($data['components']['objects'] as $object) {
			if (($object['@self']['schema'] ?? '') === 'working-calendar') {
				unset($object['@self']);
				$calendars[$object['slug']] = $object;
			}
		}

		return $calendars;
	}//end calendars()

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function moments(): array {
		return [
			'a winter day'                          => ['2027-01-15T23:59:00', 'Europe/Amsterdam'],
			'the day after the spring DST change'   => ['2027-03-29T00:00:00', 'Europe/Amsterdam'],
			'the day after the autumn DST change'   => ['2027-10-31T00:00:00', 'Europe/Amsterdam'],
			'a zone far from UTC'                   => ['2027-06-01T00:00:00', 'Pacific/Auckland'],
		];
	}//end moments()

	#[\PHPUnit\Framework\Attributes\DataProvider('moments')]
	public function testTheArmedTimerFiresAtTheDeclaredMoment(string $local, string $zone): void {
		$moment = new DateTimeImmutable($local, new DateTimeZone($zone));
		$object = new ObjectEntity();
		$object->setUuid('round-1');
		$object->setSchema('12');
		$object->setOrganisation('org-1');
		$step = new LifecycleScheduleStep(object: $object, name: 'close-booking', timing: new LifecycleStepTiming(moment: $moment, timer: null, reason: null), now: new DateTimeImmutable('2026-12-28T10:00:00Z'));

		self::assertSame(expected: 'armed', actual: $this->timers->arm($step, $moment));

		$armed = array_values($this->store->timers);
		self::assertCount(expectedCount: 1, haystack: $armed);
		self::assertSame(expected: $moment->getTimestamp(), actual: $armed[0]->getFireAt()?->getTimestamp());
	}//end testTheArmedTimerFiresAtTheDeclaredMoment()
}//end class
