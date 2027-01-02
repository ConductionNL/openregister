<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\AppHost\Listener\ApplicationPublishListener;
use OCA\OpenRegister\Event\CaseItemTransitionedEvent;
use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Event\ObjectNoteChangedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\TaskTerminalEvent;
use OCA\OpenRegister\Event\TaskTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterFlowWriteThroughInterface;
use OCA\OpenRegister\Listener\AutoTransitionRecordListener;
use OCA\OpenRegister\Listener\CaseItemTimerListener;
use OCA\OpenRegister\Listener\CaseObjectEventListener;
use OCA\OpenRegister\Listener\CaseRunTerminalListener;
use OCA\OpenRegister\Listener\CaseTaskTerminalListener;
use OCA\OpenRegister\Listener\FlowCalendarIndexListener;
use OCA\OpenRegister\Listener\FlowNodePreflightListener;
use OCA\OpenRegister\Listener\FlowRunLockReleaseListener;
use OCA\OpenRegister\Listener\FlowTaskListenerRegistrar;
use OCA\OpenRegister\Listener\FlowTimerSubjectTerminalListener;
use OCA\OpenRegister\Listener\FlowTriggerListener;
use OCA\OpenRegister\Listener\LifecycleScheduleListener;
use OCA\OpenRegister\Listener\ObjectChangeListener;
use OCA\OpenRegister\Listener\PortalTaskReminderListener;
use OCA\OpenRegister\Listener\TaskAbsenceListener;
use OCA\OpenRegister\Listener\TaskBlockerReleaseListener;
use OCA\OpenRegister\Listener\TaskCalendarProjectionListener;
use OCA\OpenRegister\Listener\TaskDueSoonListener;
use OCA\OpenRegister\Listener\TaskNotificationListener;
use OCA\OpenRegister\Listener\TaskRunTerminalListener;
use OCA\OpenRegister\Listener\TaskTerminalProjectionListener;
use OCA\OpenRegister\Listener\UserTaskTerminalListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\User\Events\OutOfOfficeEndedEvent;
use OCP\User\Events\OutOfOfficeStartedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the flow, task, case and publish wiring: which listener hears which
 * event. A listener that silently drops out of this list stops a flow
 * trigger, a task projection or a timer cancellation without any error,
 * so every pair is asserted, and every class named must exist.
 */
final class FlowTaskListenerRegistrarTest extends TestCase {

	/** @var list<array{string, string}> The (event, listener) pairs in registration order. */
	private array $pairs = [];

	protected function setUp(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(function (string $event, string $listener): void {
			$this->pairs[] = [$event, $listener];
		});

		(new FlowTaskListenerRegistrar())->flowsTasksAndPublish(context: $context);
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function expectedPairs(): array {
		$pairs = [
			[ObjectCreatedEvent::class, ObjectChangeListener::class],
			[ObjectUpdatedEvent::class, ObjectChangeListener::class],
			[ObjectCreatedEvent::class, AutoTransitionRecordListener::class],
			[ObjectUpdatedEvent::class, AutoTransitionRecordListener::class],
			[ObjectCreatedEvent::class, FlowTriggerListener::class],
			[ObjectUpdatedEvent::class, FlowTriggerListener::class],
			[ObjectDeletedEvent::class, FlowTriggerListener::class],
			[ObjectTransitionedEvent::class, FlowTriggerListener::class],
			[ObjectNoteAddedEvent::class, FlowTriggerListener::class],
			[ObjectNoteChangedEvent::class, FlowTriggerListener::class],
			[CaseItemTransitionedEvent::class, FlowTriggerListener::class],
			[ObjectCreatedEvent::class, FlowCalendarIndexListener::class],
			[ObjectUpdatedEvent::class, FlowCalendarIndexListener::class],
			[ObjectDeletedEvent::class, FlowCalendarIndexListener::class],
			[ObjectCreatedEvent::class, RegisterFlowWriteThroughInterface::class],
			[ObjectUpdatedEvent::class, RegisterFlowWriteThroughInterface::class],
			[ObjectCreatingEvent::class, FlowNodePreflightListener::class],
			[ObjectUpdatingEvent::class, FlowNodePreflightListener::class],
			[FlowRunTerminalEvent::class, TaskRunTerminalListener::class],
			[FlowRunTerminalEvent::class, FlowRunLockReleaseListener::class],
			[FlowRunTerminalEvent::class, CaseRunTerminalListener::class],
			[FlowRunTerminalEvent::class, FlowTimerSubjectTerminalListener::class],
			[TaskTerminalEvent::class, UserTaskTerminalListener::class],
			[TaskTerminalEvent::class, TaskTerminalProjectionListener::class],
			[TaskTerminalEvent::class, CaseTaskTerminalListener::class],
			[TaskTerminalEvent::class, TaskBlockerReleaseListener::class],
			[TaskTerminalEvent::class, FlowTimerSubjectTerminalListener::class],
			[OutOfOfficeStartedEvent::class, TaskAbsenceListener::class],
			[OutOfOfficeEndedEvent::class, TaskAbsenceListener::class],
			[FlowTimerFiredEvent::class, PortalTaskReminderListener::class],
			[FlowTimerFiredEvent::class, CaseItemTimerListener::class],
			[FlowTimerFiredEvent::class, TaskDueSoonListener::class],
			[CaseItemTransitionedEvent::class, CaseItemTimerListener::class],
			[TaskTransitionedEvent::class, TaskNotificationListener::class],
			[TaskTransitionedEvent::class, TaskCalendarProjectionListener::class],
			[ObjectUpdatedEvent::class, CaseObjectEventListener::class],
			[ObjectTransitionedEvent::class, CaseObjectEventListener::class],
			[ObjectCreatedEvent::class, LifecycleScheduleListener::class],
			[ObjectUpdatedEvent::class, LifecycleScheduleListener::class],
			[ObjectCreatedEvent::class, ApplicationPublishListener::class],
			[ObjectUpdatedEvent::class, ApplicationPublishListener::class],
			[ObjectDeletedEvent::class, ApplicationPublishListener::class],
			[ObjectCreatedEvent::class, LifecycleScheduleListener::class],
			[ObjectUpdatedEvent::class, LifecycleScheduleListener::class],
			[ObjectDeletedEvent::class, LifecycleScheduleListener::class],
		];

		$cases = [];
		foreach ($pairs as [$event, $listener]) {
			$cases[substr(strrchr($listener, '\\'), 1) . ' hears ' . substr(strrchr($event, '\\'), 1)] = [$event, $listener];
		}

		return $cases;
	}

	#[DataProvider('expectedPairs')]
	public function testTheListenerIsRegisteredForTheEvent(string $event, string $listener): void {
		$this->assertContains([$event, $listener], $this->pairs);
	}

	public function testNoPairIsRegisteredBeyondTheExpectedOnes(): void {
		$expected = array_values(self::expectedPairs());
		$unique   = array_values(array_unique(array_map(static fn (array $p): string => $p[0] . ' => ' . $p[1], $this->pairs)));

		$this->assertCount(count($expected), $unique);
	}

	public function testEveryEventAndListenerNamedExists(): void {
		foreach ($this->pairs as [$event, $listener]) {
			$this->assertTrue(class_exists($event) || interface_exists($event), $event . ' does not exist');
			$this->assertTrue(class_exists($listener) || interface_exists($listener), $listener . ' does not exist');
		}
	}

	public function testThePortalReminderHearsTheTimerFiredEvent(): void {
		$this->assertSame(FlowTimerFiredEvent::class, PortalTaskReminderListener::EVENT_CLASS);
	}
}
