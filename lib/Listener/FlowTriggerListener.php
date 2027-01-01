<?php

/**
 * Fires object-lifecycle triggers into the flow engine.
 *
 * The object-lifecycle triggers: when an OpenRegister object is created,
 * updated, deleted, locked, unlocked, reverted or changes state, or a note is
 * added to it, this hands the
 * event to {@see FlowTriggerServiceInterface}, which queues a run for every flow wired to
 * it. Each is one line in the event map here; the mechanism is written once.
 *
 * The lock/revert/state triggers were declared in the event catalog from the
 * start but had no listener firing them — a flow could select "an object is
 * locked" and it would never run. Wiring them here closes that gap so every
 * catalog trigger a flow can pick is one the engine actually fires.
 *
 * Non-object native triggers (files, shares, calendar, users, tags) carry a
 * subject that is not an OpenRegister object, so they need a run-seed model this
 * object-centric listener does not have; they are a separate change.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-triggers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\AbstractObjectEntityEvent;
use OCA\OpenRegister\Event\CaseItemTransitionedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectLockedEvent;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Event\ObjectNoteChangedEvent;
use OCA\OpenRegister\Event\ObjectRevertedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUnlockedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Flow\FlowTriggerServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTriggerSlugsInterface;
use OCA\OpenRegister\Service\Flow\FlowFiringOrigin;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;

/**
 * Queues flow runs on every object-lifecycle event.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Each object and note event it maps to a trigger is a class it names.
 *
 * @template-implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent|ObjectLockedEvent|ObjectUnlockedEvent|ObjectRevertedEvent|ObjectTransitionedEvent|CaseItemTransitionedEvent|ObjectNoteAddedEvent|ObjectNoteChangedEvent>
 */
class FlowTriggerListener implements IEventListener {
	/**
	 * The trigger id each object event class is wired to, checked in this order.
	 *
	 * @var array<class-string<Event>, string>
	 */
	private const EVENT_IDS = [
		ObjectCreatedEvent::class => 'object.created',
		ObjectUpdatedEvent::class => 'object.updated',
		ObjectDeletedEvent::class => 'object.deleted',
		ObjectLockedEvent::class => 'object.locked',
		ObjectUnlockedEvent::class => 'object.unlocked',
		ObjectRevertedEvent::class => 'object.reverted',
		ObjectTransitionedEvent::class => 'object.transitioned',
	];

	/**
	 * Constructor.
	 *
	 * @param FlowTriggerServiceInterface $triggers Queues the runs.
	 * @param IUserSession $userSession The acting user, for attribution.
	 * @param FlowTriggerSlugsInterface $slugs Turns the object's numeric ids into the slugs triggers match on.
	 * @param FlowFiringOrigin|null $origin Names the flow run writing the change, for `ignoreWritesFrom`, and finds the
	 *                                      object a note was added to; without it `object.noteAdded` fires nothing.
	 */
	public function __construct(
		private readonly FlowTriggerServiceInterface $triggers,
		private readonly IUserSession $userSession,
		private readonly FlowTriggerSlugsInterface $slugs,
		private readonly ?FlowFiringOrigin $origin = null,
	) {

	}//end __construct()

	/**
	 * Translate an object event into a trigger.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline realtime — FlowTriggerService runs `executionMode: sync` flows inside the
	 *   triggering request, a published read-after-write contract; async flows already leave the request
	 *   through FlowRunWorker, and the trigger lookup is an indexed query.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		// A quiet write starts no flow, so a resync cannot echo back to its source.
		if ((new QuietWrites())->silences(event: $event) === true) {
			return;
		}

		if ($this->firedCaseOrNoteTrigger(event: $event) === true) {
			return;
		}

		$eventId = $this->eventIdFor(event: $event);
		if ($eventId === null) {
			return;
		}

		$this->fireObjectTrigger(event: $event, eventId: $eventId);
	}//end handle()

	/**
	 * Fire a case item or note event as its trigger; false for any other event.
	 *
	 * A plan item reaching a terminal state (flow-cmmn-case-semantics) fires its
	 * catalog trigger against the ANCHORING object — the same subject shape as
	 * every object event, so it goes through the same seam: the item's numeric
	 * register/schema ids are resolved to the slugs the trigger index stores,
	 * and the acting user rides along. A non-terminal transition names no
	 * catalog trigger and fires nothing.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return boolean True when the event was a case item or note event.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	private function firedCaseOrNoteTrigger(Event $event): bool {
		if ($event instanceof CaseItemTransitionedEvent) {
			$this->fireCaseItemTrigger(event: $event);
			return true;
		}

		if ($event instanceof ObjectNoteAddedEvent) {
			$this->fireNoteTrigger(event: $event);
			return true;
		}

		if ($event instanceof ObjectNoteChangedEvent) {
			$this->fireNoteChangeTrigger(event: $event);
			return true;
		}

		return false;
	}//end firedCaseOrNoteTrigger()

	/**
	 * Fire an object event as its trigger, against the object's register and schema slugs.
	 *
	 * @param Event  $event   The object event.
	 * @param string $eventId The trigger id flows are wired to.
	 *
	 * @return void
	 */
	private function fireObjectTrigger(Event $event, string $eventId): void {
		$object = $this->objectOf(event: $event);
		if ($object === null) {
			return;
		}

		$user = $this->callerUid();

		// 🔴 SLUGS, NOT THE OBJECT'S NUMERIC IDS. The trigger index and the
		// flow trigger columns both hold slugs (`dossiq`/`case`) — an imported
		// `x-openregister-flows` declaration cannot know an instance's row ids
		// — while `$object->getRegister()` answers `16`. Firing the ids meant
		// the comparison was `16 === 'dossiq'` on every event: three case
		// creations on a clean instance queued NOTHING, with the flow enabled
		// and owned, and nothing logged. Measured 2026-09-01 on dossiq
		// 0.3.11-unstable / openregister 2.0.13-unstable.
		$this->triggers->fire(
			event: $eventId,
			subject: $this->slugSubject(
				subject: ['uuid' => (string)$object->getUuid(), 'register' => (string)$object->getRegister(), 'schema' => (string)$object->getSchema()]
			),
			user: $user,
			context: $this->contextFor(event: $event) + $this->writeOrigin()
		);
	}//end fireObjectTrigger()

	/**
	 * Fire `object.noteAdded` against the object the note hangs on.
	 *
	 * The context names the note, its author and its visibility, so a trigger
	 * can narrow on visibility and a flow can read the note it was started by.
	 * It carries the note's text only for a public note without an audience:
	 * whoever may read the flow's runs reads the context, so a restricted
	 * note's text stays out and the flow reads the note by its id instead.
	 *
	 * @param ObjectNoteAddedEvent $event The note event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md#requirement-an-object-trigger-can-start-a-flow-when-a-note-is-added-g-or9
	 */
	private function fireNoteTrigger(ObjectNoteAddedEvent $event): void {
		$context = [
			'noteId' => $event->getNoteId(),
			'actorType' => $event->getActorType(),
			'actorId' => $event->getActorId(),
			'visibility' => $event->getVisibility(),
		];
		if ($event->getVisibility() === 'public' && $event->getAudienceGroups() === []) {
			$context['message'] = $event->getMessage();
		}

		$this->fireOnNoteObject(uuid: $event->getObjectUuid(), trigger: new NoteTriggerFiring(event: 'object.noteAdded', context: $context));
	}//end fireNoteTrigger()

	/**
	 * Fire `object.noteEdited` or `object.noteDeleted` against the object the note hangs on.
	 *
	 * The context carries the writing run and flow, so a sync's own rewrite is
	 * skipped by a trigger that lists that flow in `ignoreWritesFrom`.
	 *
	 * @param ObjectNoteChangedEvent $event The note event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	private function fireNoteChangeTrigger(ObjectNoteChangedEvent $event): void {
		$eventId = 'object.noteEdited';
		if ($event->getChange() === ObjectNoteChangedEvent::DELETED) {
			$eventId = 'object.noteDeleted';
		}

		$context = ['noteId' => $event->getNoteId(), 'visibility' => $event->getVisibility()];
		$this->fireOnNoteObject(uuid: $event->getObjectUuid(), trigger: new NoteTriggerFiring(event: $eventId, context: $context));
	}//end fireNoteChangeTrigger()

	/**
	 * Fire a note trigger against the object the note hangs on; nothing when it cannot be found.
	 *
	 * @param string            $uuid    The object uuid.
	 * @param NoteTriggerFiring $trigger The trigger id and its note context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-note-edited-or-deleted-here-starts-the-flows-that-sync-it-outward-req-syn-009
	 */
	private function fireOnNoteObject(string $uuid, NoteTriggerFiring $trigger): void {
		$object = $this->origin?->noteObject(uuid: $uuid);
		if ($object === null) {
			return;
		}

		$this->triggers->fire(
			event: $trigger->event,
			subject: $this->slugSubject(
				subject: ['uuid' => (string)$object->getUuid(), 'register' => (string)$object->getRegister(), 'schema' => (string)$object->getSchema()]
			),
			user: $this->callerUid(),
			context: $trigger->context + $this->writeOrigin()
		);
	}//end fireOnNoteObject()

	/**
	 * The flow run writing the change, as firing context; empty outside a run.
	 *
	 * @return array<string, string> The writing run and flow.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
	 */
	private function writeOrigin(): array {
		if ($this->origin === null) {
			return [];
		}

		return $this->origin->context();
	}//end writeOrigin()

	/**
	 * The acting user's uid; null when nobody is signed in.
	 *
	 * @return string|null
	 */
	private function callerUid(): ?string {
		$user = null;
		if ($this->userSession->getUser() !== null) {
			$user = $this->userSession->getUser()->getUID();
		}

		return $user;
	}//end callerUid()

	/**
	 * Fire a terminal plan-item transition as its catalog trigger.
	 *
	 * Lived in `EventCatalogListener` for the days between the case layer
	 * landing and that listener's retirement as a duplicate trigger path.
	 * Moving here rather than surviving there is what the retirement MEANS:
	 * one listener decides what a fired subject looks like. This branch also
	 * gains the two things the duplicate path dropped — the id-to-slug
	 * resolution without which a case trigger never matches an imported
	 * flow's index rows, and the acting user on the run.
	 *
	 * @param CaseItemTransitionedEvent $event The transition, already persisted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function fireCaseItemTrigger(CaseItemTransitionedEvent $event): void {
		$trigger = $event->getCatalogTrigger();
		if ($trigger === null) {
			return;
		}

		$subject = $this->caseItemSubject(subject: $event->getSubject());
		$user = $this->userSession->getUser()?->getUID();

		$this->triggers->fire(event: $trigger, subject: $subject, user: $user);
	}//end fireCaseItemTrigger()

	/**
	 * The fired subject of a plan-item transition, from the subject it carries.
	 *
	 * @param array<string, mixed> $subject The transition's subject: uuid, register and schema.
	 *
	 * @return array{uuid: string, register: string, schema: string} The subject with slugs.
	 */
	private function caseItemSubject(array $subject): array {
		return $this->slugSubject(
			subject: [
				'uuid' => (string)($subject['uuid'] ?? ''),
				'register' => (string)($subject['register'] ?? ''),
				'schema' => (string)($subject['schema'] ?? ''),
			]
		);
	}//end caseItemSubject()

	/**
	 * A fired subject: the uuid with its register and schema resolved to slugs.
	 *
	 * @param array{uuid: string, register: string, schema: string} $subject The uuid, and the register and schema by id or slug.
	 *
	 * @return array{uuid: string, register: string, schema: string} The subject.
	 */
	private function slugSubject(array $subject): array {
		return [
			'uuid' => $subject['uuid'],
			'register' => $this->slugs->registerSlug(identifier: $subject['register']),
			'schema' => $this->slugs->schemaSlug(identifier: $subject['schema']),
		];
	}//end slugSubject()

	/**
	 * Extra run context an event carries beyond the object it is about.
	 *
	 * A state change is the one lifecycle event that is *about* a change rather
	 * than a moment: which action ran and the places it moved between are what a
	 * flow wired to "an object changes state" needs to branch on, so they are
	 * put on the run context where the flow's conditions can read them.
	 *
	 * A deletion is the one lifecycle event whose SUBJECT CANNOT BE RE-RESOLVED.
	 * Every run — inline or queued — re-reads its subject by uuid before any
	 * node executes ({@see \OCA\OpenRegister\Service\Flow\FlowRunAdvancer::advance()}),
	 * and a deleted object is, by definition, never there to find: the delete
	 * already happened by the time ANY run reaches it, so a flow wired to
	 * `object.deleted` failed with "Subject ... no longer exists" on every
	 * firing, unconditionally — not a bug in the flow, a gap in what the trigger
	 * handed the run. The object's last-known state travels under `payload`
	 * instead, the same slot a subjectless trigger (a file, a user) already
	 * seeds its first item from, so the advancer's existing fallback picks it up
	 * with no new mechanism.
	 *
	 * Every other lifecycle event adds nothing beyond its subject — the object
	 * still exists, so a flow that needs more than its uuid already has a
	 * resolvable subject to read it from.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array<string, mixed> The extra context, empty for most events.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function contextFor(Event $event): array {
		if ($event instanceof ObjectTransitionedEvent) {
			return self::transitionContext(event: $event);
		}

		if ($event instanceof ObjectDeletedEvent) {
			return ['payload' => $event->getObject()->jsonSerialize()];
		}

		if ($event instanceof ObjectUpdatedEvent) {
			return ['changedFields' => $this->changedFields(event: $event)];
		}

		return [];
	}//end contextFor()

	/**
	 * The run context of a state change: the action, the places, and whether a rule made it.
	 *
	 * A flow branching on a state change needs to know whether a person asked
	 * for the move or a rule made it: "notify the applicant" is right for one
	 * and wrong for the other.
	 *
	 * @param ObjectTransitionedEvent $event The transition.
	 *
	 * @return array<string, mixed> The context.
	 */
	private static function transitionContext(ObjectTransitionedEvent $event): array {
		$automatic = 'false';
		if ($event->isAutomatic() === true) {
			$automatic = 'true';
		}

		return ['action' => $event->getAction(), 'from' => $event->getFrom(), 'to' => $event->getTo(), 'automatic' => $automatic];
	}//end transitionContext()

	/**
	 * The top-level properties whose values differ between the old and new object.
	 *
	 * `@self` metadata is left out. Without the old object nothing proves a
	 * field changed, so the list is empty and a watching trigger does not start.
	 *
	 * @param ObjectUpdatedEvent $event The update.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	private function changedFields(ObjectUpdatedEvent $event): array {
		$old = $event->getOldObject();
		if ($old === null) {
			return [];
		}

		return self::changedKeys(before: $old->getObject(), after: $event->getNewObject()->getObject());
	}//end changedFields()

	/**
	 * The top-level keys, `@self` aside, that one side lacks or that hold different values.
	 *
	 * @param array<string, mixed> $before The object's data before.
	 * @param array<string, mixed> $after  The object's data after.
	 *
	 * @return array<int, string> The changed keys.
	 */
	private static function changedKeys(array $before, array $after): array {
		$changed = [];
		foreach (array_keys($before + $after) as $key) {
			if ((string)$key === '@self') {
				continue;
			}

			if (array_key_exists($key, $before) !== array_key_exists($key, $after) || ($before[$key] ?? null) !== ($after[$key] ?? null)) {
				$changed[] = (string)$key;
			}
		}

		return $changed;
	}//end changedKeys()

	/**
	 * The object an object event carries; null for an event that carries none.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null The object, or null.
	 */
	private function objectOf(Event $event): ObjectEntity|null {
		if ($event instanceof AbstractObjectEntityEvent
			|| $event instanceof ObjectUpdatedEvent
			|| $event instanceof ObjectRevertedEvent
			|| $event instanceof ObjectTransitionedEvent
		) {
			return $event->getObject();
		}

		return null;
	}//end objectOf()

	/**
	 * Map an event class to the trigger id flows are wired to.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return string|null The trigger id, or null when this is not an object event.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md
	 */
	private function eventIdFor(Event $event): ?string {
		foreach (self::EVENT_IDS as $class => $eventId) {
			if ($event instanceof $class) {
				return $eventId;
			}
		}

		return null;
	}//end eventIdFor()
}//end class
