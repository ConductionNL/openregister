<?php

/**
 * The flow, task and case listener registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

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
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\User\Events\OutOfOfficeEndedEvent;
use OCP\User\Events\OutOfOfficeStartedEvent;

/**
 * One positioned slot of ListenerRegistrar's ordered list: text extraction,
 * flow triggers and runs, tasks, timers, cases and the manifest publish hook.
 *
 * ListenerRegistrar::register() calls flowsTasksAndPublish() at the place
 * these registrations always had, so the registration order, which
 * ListenerOrderTest pins per event, is unchanged. It is a slot, not a
 * component registrar: these events are shared with other components.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every listener
 *   and every event it subscribes to; that coupling is what it is for. The same
 *   note covered these registrations while they lived in ListenerRegistrar.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class FlowTaskListenerRegistrar {

	/**
	 * Text extraction, lifecycle transitions, flow triggers, tasks, timers, cases and the manifest publish hook, in that order.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	public function flowsTasksAndPublish(IRegistrationContext $context): void {
		$this->registerExtractionAndTriggerListeners(context: $context);
		$this->registerFlowRunListeners(context: $context);
		$this->registerTaskAndCaseListeners(context: $context);
		$this->registerTaskProjectionAndCaseListeners(context: $context);
		$this->registerCaseItemAndTimerListeners(context: $context);
		$this->registerPublishListener(context: $context);
	}//end flowsTasksAndPublish()

	/**
	 * Text extraction, automatic transitions, object flow triggers and the flow calendar index.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerExtractionAndTriggerListeners(IRegistrationContext $context): void {
		// ObjectChangeListener for automatic object text extraction.
		$context->registerEventListener(ObjectCreatedEvent::class, ObjectChangeListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ObjectChangeListener::class);

		$this->registerLifecycleListeners(context: $context);

		// Object-lifecycle flow triggers: queue a run for every flow wired to a
		// lifecycle event. Create / update / delete plus lock / unlock / revert /
		// state-change — the last four were declared in the event catalog but had
		// no listener firing them until now, so a flow could select them and never
		// run.
		$context->registerEventListener(ObjectCreatedEvent::class, FlowTriggerListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, FlowTriggerListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, FlowTriggerListener::class);
		$context->registerEventListener(ObjectTransitionedEvent::class, FlowTriggerListener::class);
		$context->registerEventListener(ObjectNoteAddedEvent::class, FlowTriggerListener::class);
		$context->registerEventListener(ObjectNoteChangedEvent::class, FlowTriggerListener::class);

		// Calendar flow triggers (flow-calendar-and-webhook-triggers): a write
		// places, moves or removes the record's moment on every calendar trigger
		// of its schema; FlowCalendarWorker fires the moments that come due.
		$context->registerEventListener(ObjectCreatedEvent::class, FlowCalendarIndexListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, FlowCalendarIndexListener::class);
	}//end registerExtractionAndTriggerListeners()

	/**
	 * The listeners behind automatic and date-driven lifecycle transitions, on object create and update.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	private function registerLifecycleListeners(IRegistrationContext $context): void {
		// Automatic lifecycle transitions: note the written object so the
		// request-scoped pass can decide its `autoWhen` rules once the write is
		// finished. The listener records and nothing else; applying here would
		// be lost to the second write a file-bearing save makes. NOT wired to
		// ObjectTransitionedEvent: a named transition's save already dispatched
		// ObjectUpdatedEvent, so both would record it twice.
		$context->registerEventListener(ObjectCreatedEvent::class, AutoTransitionRecordListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, AutoTransitionRecordListener::class);

		// Date-driven lifecycle transitions: arm, re-arm or cancel the timer of
		// every transition that declares `firesAt`. A named transition's save
		// dispatches ObjectUpdatedEvent, so leaving the source state cancels too.
		$context->registerEventListener(ObjectCreatedEvent::class, LifecycleScheduleListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, LifecycleScheduleListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, LifecycleScheduleListener::class);
	}//end registerLifecycleListeners()

	/**
	 * Register-flow write-through, the flow calendar index on delete, flow preflight and the run-terminal task and lock release.
	 *
	 * Registered right after registerExtractionAndTriggerListeners(), so the registration order is unchanged.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerFlowRunListeners(IRegistrationContext $context): void {
		// A flow authored in the `flows` register lands in the flow table at once
		// (openregister#2905): before this, only the upgrade-time repair step
		// copied it, so a later one never ran, bundled or listed.
		$context->registerEventListener(ObjectCreatedEvent::class, RegisterFlowWriteThroughInterface::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, RegisterFlowWriteThroughInterface::class);
		$context->registerEventListener(ObjectDeletedEvent::class, FlowCalendarIndexListener::class);

		// A written or deleted `flow` object starts a new generation of the
		// flow read cache the object-backed trigger lookup answers from.
		$context->registerEventListener(ObjectCreatedEvent::class, FlowObjectReadsListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, FlowObjectReadsListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, FlowObjectReadsListener::class);

		// Flow preflight — refuse a flow document naming a step type this
		// instance cannot run. Registered FIRST on both events so an unrunnable
		// flow is rejected before any other listener does work on the way in.
		// The registry has always refused an unknown type, but only at dispatch,
		// mid-run, after earlier steps had already made changes that do not roll
		// back (or#2247: a flow named `openregister.explode` against an instance
		// that predated it, and nothing noticed until someone checked by hand).
		$context->registerEventListener(ObjectCreatingEvent::class, FlowNodePreflightListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, FlowNodePreflightListener::class);

		// Task cancellation propagation (flow-task-entity, design D-8): a run
		// persisted in a terminal status terminates its open tasks, with the
		// reason recorded. The event fires from FlowRunMapper::update() — the
		// one choke point all terminal writes pass — and may fire repeatedly;
		// the listener is idempotent, and a task with run_uuid null is
		// structurally out of its reach.
		$context->registerEventListener(FlowRunTerminalEvent::class, TaskRunTerminalListener::class);

		// Release layer 1 of run-scoped object locking: a run that holds object
		// locks releases every one of them when it ends, on ANY of the four
		// terminal statuses. Hooked here rather than in a node because a run
		// that failed or was reaped never reaches another step, and that is
		// exactly the run whose lock most needs releasing. Idempotent, and it
		// never rethrows: the dispatch happens inside the run's own terminal
		// write.
		$context->registerEventListener(FlowRunTerminalEvent::class, FlowRunLockReleaseListener::class);
	}//end registerFlowRunListeners()

	/**
	 * User task terminal handling, task absence and flow timer cancellation.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerTaskAndCaseListeners(IRegistrationContext $context): void {
// The other direction (flow-user-task-node): a task the graph raised
		// reached a terminal state, so its suspended run is woken and, per the
		// node's `advance` budget, continued in-request. Fires AFTER the task's
		// own transaction committed (the listener skips uncommitted dispatches);
		// a failure here costs latency, never the completion.
		$context->registerEventListener(TaskTerminalEvent::class, UserTaskTerminalListener::class);

		// Substitution (tasks-delegation-and-substitution, design D-5): an
		// absence that starts or ends only queues TaskSubstitutionJob, which
		// moves the person's open tasks to the stand-in or gives untouched ones back.
		$context->registerEventListener(OutOfOfficeStartedEvent::class, TaskAbsenceListener::class);
		$context->registerEventListener(OutOfOfficeEndedEvent::class, TaskAbsenceListener::class);

		// Business-timer cancellation propagation (flow-business-timers, design
		// D-9): a terminal task (TaskMapper, both write paths) or a terminal run
		// (FlowRunMapper) cancels its open timers, so no escalation goes out about
		// finished work. TaskTerminalEvent fires inside the terminal write
		// (TaskMapper) and again right after it commits (TaskService::transactional),
		// FlowRunTerminalEvent inside the run's own write. Registered once per
		// event: Nextcloud calls a listener once per registration. The listener
		// is idempotent and never deletes, and the invariant repair step counts
		// anything a crash window leaves behind.
		$context->registerEventListener(TaskTerminalEvent::class, FlowTimerSubjectTerminalListener::class);
		$context->registerEventListener(FlowRunTerminalEvent::class, FlowTimerSubjectTerminalListener::class);

		// The portal reminder (flow-portal-task, design D-8): a preBreach rung
		// of flow-business-timers on an EXTERNAL task becomes a reminder
		// delivery request through the portal seam; a slaBreached rung stays
		// inward. Registered by the event's NAME because the timers change is
		// built in parallel and its event class may not be on this branch yet;
		// the listener is duck-typed against the event's published surface, so
		// the two merge in either order.
		$context->registerEventListener(PortalTaskReminderListener::EVENT_CLASS, PortalTaskReminderListener::class);
	}//end registerTaskAndCaseListeners()

	/**
	 * Task notifications and projections, blocker release and the case layer.
	 *
	 * Registered right after registerTaskAndCaseListeners(), so the registration order is unchanged.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerTaskProjectionAndCaseListeners(IRegistrationContext $context): void {
		// Task projections (flow-task-inbox-projections): a committed
		// transition becomes a declarative notification and a VTODO in the
		// assignee's calendar. Both run AFTER the commit and neither can fail
		// the transition (design D-8). Withdrawal runs before delivery, so the
		// notification listener is registered first.
		$context->registerEventListener(TaskTransitionedEvent::class, TaskNotificationListener::class);
		$context->registerEventListener(TaskTransitionedEvent::class, TaskCalendarProjectionListener::class);

		// Dismiss-on-terminality, on the same terminal-task event the
		// user-task node listens to: no approve button and no open VTODO
		// survives a terminal task, however it became terminal. Idempotent
		// beside the transition listeners above: a second withdrawal finds
		// nothing to withdraw and a second render finds nothing changed.
		$context->registerEventListener(TaskTerminalEvent::class, TaskTerminalProjectionListener::class);

		// The case layer (flow-cmmn-case-semantics). A realisation ending (a task
		// or a run) drives its plan item; an object change may satisfy a sentry;
		// and a plan item reaching a terminal state is a catalog event fired
		// against the anchoring object. Nothing under Service\Flow depends on
		// Service\Case: these listeners are the only coupling, and it points one
		// way. TaskTerminalEvent is dispatched by TaskService after the
		// terminal transition commits (flow-user-task-node); the same
		// reconciliation also runs on every case-plan evaluation, so a missed
		// event costs latency, never correctness.
		$context->registerEventListener(TaskTerminalEvent::class, CaseTaskTerminalListener::class);

		// A closed task releases the tasks that waited on it
		// (a-task-may-wait-on-another-task D-4): a `released` audit entry and a
		// fresh announcement per open dependant. Post-event work on the
		// committed dispatch; the blocked flag itself is derived on read.
		$context->registerEventListener(TaskTerminalEvent::class, TaskBlockerReleaseListener::class);
		$context->registerEventListener(FlowRunTerminalEvent::class, CaseRunTerminalListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, CaseObjectEventListener::class);
		$context->registerEventListener(ObjectTransitionedEvent::class, CaseObjectEventListener::class);
	}//end registerTaskProjectionAndCaseListeners()

	/**
	 * Case item triggers and timers, and the due-soon reminder.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerCaseItemAndTimerListeners(IRegistrationContext $context): void {
		// Routed through FlowTriggerListener, the ONE object-trigger path (the
		// branch that retired EventCatalogListener as a duplicate). The case
		// branch moved with the retirement, and gains what the one path has:
		// the subject's register/schema resolved to the SLUGS the trigger
		// index stores — CaseItemTransitionedEvent::getSubject() answers the
		// item's numeric ids — and the acting user attributed to the run.
		$context->registerEventListener(CaseItemTransitionedEvent::class, FlowTriggerListener::class);

		// Plan items on the shared clock (one-engine-bpmn-and-cmmn): entering
		// active arms an item's timers, a terminal state cancels them, and an
		// enforcing expiry terminates the item. The case layer keeps no clock.
		$context->registerEventListener(CaseItemTransitionedEvent::class, CaseItemTimerListener::class);
		$context->registerEventListener(FlowTimerFiredEvent::class, CaseItemTimerListener::class);

		// The deadline warning (flow-task-inbox-projections, task 7): a fired
		// preBreach rung of a task's due timer is recorded as the task's
		// `due-soon` action, once per deadline value, which the `taskDueSoon`
		// notification rule delivers.
		$context->registerEventListener(FlowTimerFiredEvent::class, TaskDueSoonListener::class);
	}//end registerCaseItemAndTimerListeners()

	/**
	 * Register the hook that applies a published manifest's schedules as scheduled flows.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	private function registerPublishListener(IRegistrationContext $context): void {
		$publish = \OCA\OpenRegister\AppHost\Listener\ApplicationPublishListener::class;
		$context->registerEventListener(ObjectCreatedEvent::class, $publish);
		$context->registerEventListener(ObjectUpdatedEvent::class, $publish);
		$context->registerEventListener(ObjectDeletedEvent::class, $publish);
	}//end registerPublishListener()
}//end class
