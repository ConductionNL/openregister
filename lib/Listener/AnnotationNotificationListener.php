<?php

/**
 * OpenRegister AnnotationNotificationListener
 *
 * Subscribes to ObjectCreatedEvent / ObjectUpdatedEvent /
 * ObjectTransitionedEvent / ObjectDeletedEvent and asks the dispatcher to fire any matching
 * notifications declared on the schema.
 *
 * Actor-forwarded deferral (openregister#408): rule evaluation and delivery
 * (which can perform synchronous outbound HTTP and mail) run in
 * AnnotationNotificationDispatchJob under the captured actor, so the
 * dispatcher's RBAC-scoped deeplink resolution evaluates as the user who
 * made the change. Inline remains: a request-cached schema-config gate
 * (schemas without `x-openregister-notifications` enqueue nothing) and the
 * full dispatch when the `listenerDeferral` kill switch is `inline`. Update
 * entries carry the pre-update data snapshot — the old state cannot be
 * re-fetched once the job runs; new data is re-read at run time. A delete
 * always dispatches inline: the object cannot be re-read once it is deleted,
 * so the job would find nothing to fire for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Service\Notification\UpdatedDataChanges;
use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntryObjectResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Listener that fires schema-declared notifications on object events.
 *
 * @template-implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectTransitionedEvent|ObjectNoteAddedEvent|ObjectDeletedEvent>
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A listener names every event it handles and the lookups each needs.
 */
class AnnotationNotificationListener implements IEventListener {
	use WrittenObjectOfEvent;

	/**
	 * Entries per enqueued dispatch job. Smaller than the projection chunk
	 * because `updated` entries carry pre-update data snapshots.
	 *
	 * @var integer
	 */
	private const CHUNK_SIZE = 25;

	/**
	 * Wire the notification dispatcher and the deferral contract.
	 *
	 * @param NotificationRulesInterface          $dispatcher Dispatcher used to fire notifications.
	 * @param SchemaMapperInterface $schemaMapper Schema lookup (request-cached) for the enqueue gate.
	 * @param ListenerDeferralInterface $deferral Actor-forwarding deferral service.
	 * @param DeferredEntryObjectResolverInterface|null $objects Finds the object a note was added to; without it `noteAdded` fires nothing.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly NotificationRulesInterface $dispatcher,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ListenerDeferralInterface $deferral,
		private readonly ?DeferredEntryObjectResolverInterface $objects = null,
	) {
	}//end __construct()

	/**
	 * Defer (or dispatch inline) any matching annotation notifications.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		// A quiet write notifies nobody.
		if ((new QuietWrites())->silences(event: $event) === true) {
			return;
		}

		if ($event instanceof ObjectTransitionedEvent) {
			$this->handleTransitioned(event: $event);
			return;
		}

		if ($event instanceof ObjectNoteAddedEvent) {
			$this->handleNoteAdded(event: $event);
			return;
		}

		$this->handleWrite(event: $event);
	}//end handle()

	/**
	 * Hand a created, updated or deleted object event to its trigger; any other event is ignored.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	private function handleWrite(Event $event): void {
		if ($event instanceof ObjectCreatedEvent) {
			$this->handleCreated(event: $event);
			return;
		}

		if ($event instanceof ObjectUpdatedEvent) {
			$this->handleUpdated(event: $event);
			return;
		}

		if ($event instanceof ObjectDeletedEvent) {
			$this->handleDeleted(event: $event);
		}
	}//end handleWrite()

	/**
	 * Dispatch the `deleted` trigger for a deleted object, always inline.
	 *
	 * The event carries the object as it was before the delete, which is what
	 * a rule's recipients and subject are read from. A deferred job could not
	 * find the object again, so this trigger is never deferred. `soft` tells a
	 * template whether the object can still be restored.
	 *
	 * @param ObjectDeletedEvent $event The deleted event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function handleDeleted(ObjectDeletedEvent $event): void {
		$object = $event->getObject();
		if ($this->schemaDeclaresNotifications(object: $object) === false) {
			return;
		}

		$this->dispatcher->dispatch(object: $object, trigger: 'deleted', context: ['soft' => $event->isSoft()]);
	}//end handleDeleted()

	/**
	 * Dispatch or defer the `noteAdded` trigger for the object a note was added to.
	 *
	 * The event names the object by uuid only, so the object is looked up the
	 * way a deferred entry is (a soft-deleted object fires nothing). The note's
	 * id, author and visibility travel as the trigger's context; the dispatcher
	 * reads the note text and filters the recipients.
	 *
	 * @param ObjectNoteAddedEvent $event The note event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-fire-when-a-note-is-added
	 */
	private function handleNoteAdded(ObjectNoteAddedEvent $event): void {
		$object = $this->objects?->resolve(entry: ['uuid' => $event->getObjectUuid()]);
		if ($object === null || $this->schemaDeclaresNotifications(object: $object) === false) {
			return;
		}

		$context = [
			'noteId' => $event->getNoteId(),
			'actorType' => $event->getActorType(),
			'actorId' => $event->getActorId(),
			'visibility' => $event->getVisibility(),
		];
		$this->dispatchOrDefer(object: $object, trigger: new NotificationTrigger(name: 'noteAdded', context: $context));
	}//end handleNoteAdded()

	/**
	 * Dispatch or defer the `created` trigger for a created object.
	 *
	 * A deferred entry carries the data as the create left it: an update
	 * queued before the job runs must not decide who hears of the create
	 * (a task created unassigned and then assigned told the new assignee
	 * "assigned on create", live 12 Dec 2026).
	 *
	 * @param ObjectCreatedEvent $event The created event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	private function handleCreated(ObjectCreatedEvent $event): void {
		$object = $this->extractObject(event: $event);
		if ($object === null || $this->schemaDeclaresNotifications(object: $object) === false) {
			return;
		}

		if ($this->deferral->isDeferralEnabled() === false) {
			$this->dispatcher->dispatch(object: $object, trigger: 'created', context: []);
			return;
		}

		$this->deferEntry(object: $object, extra: ['trigger' => 'created', 'data' => $object->getObject()]);
	}//end handleCreated()

	/**
	 * Transition events: defer with the event-only context (action/from/to).
	 *
	 * @param ObjectTransitionedEvent $event The transition event.
	 *
	 * @return void
	 */
	private function handleTransitioned(ObjectTransitionedEvent $event): void {
		$object = $event->getObject();
		if ($this->schemaDeclaresNotifications(object: $object) === false) {
			return;
		}

		$context = ['action' => $event->getAction(), 'from' => $event->getFrom(), 'to' => $event->getTo()];
		$this->dispatchOrDefer(object: $object, trigger: new NotificationTrigger(name: 'transition', context: $context));
	}//end handleTransitioned()

	/**
	 * Dispatch a trigger now, or defer it when deferral is on.
	 *
	 * @param ObjectEntity        $object  The object the trigger is about.
	 * @param NotificationTrigger $trigger The trigger and its context.
	 *
	 * @return void
	 */
	private function dispatchOrDefer(ObjectEntity $object, NotificationTrigger $trigger): void {
		if ($this->deferral->isDeferralEnabled() === false) {
			$this->dispatcher->dispatch(object: $object, trigger: $trigger->name, context: $trigger->context);
			return;
		}

		$this->deferEntry(object: $object, extra: $trigger->deferredFields());
	}//end dispatchOrDefer()

	/**
	 * Update events: defer with the pre-update snapshot so field-change and
	 * calculatedChange conditions can compare without re-reading versioned
	 * history — the job re-fetches current data for `_newData` and fires the
	 * same `updated` + `calculatedChange` pair the inline path fired.
	 *
	 * @param ObjectUpdatedEvent $event The update event.
	 *
	 * @return void
	 */
	private function handleUpdated(ObjectUpdatedEvent $event): void {
		$newObject = $event->getNewObject();
		$oldObject = $event->getOldObject();
		if ($this->schemaDeclaresNotifications(object: $newObject) === false) {
			return;
		}

		if ($this->deferral->isDeferralEnabled() === false) {
			$this->dispatchUpdatedInline(newObject: $newObject, oldObject: $oldObject);
			return;
		}

		$this->deferEntry(object: $newObject, extra: self::updatedEntry(newObject: $newObject, oldData: $this->dataOf(object: $oldObject)));
	}//end handleUpdated()

	/**
	 * The entry of a deferred update: the data before it and, with it, the fields it changed.
	 *
	 * The change set lets the job rebuild the data as this update left it: a
	 * later update of the same object, queued before the job runs, must not
	 * count as a change of this one.
	 *
	 * @param ObjectEntity              $newObject The object after the update.
	 * @param array<string, mixed>|null $oldData   The data before the update, null when unknown.
	 *
	 * @return array<string, mixed> The entry's trigger fields.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	private static function updatedEntry(ObjectEntity $newObject, ?array $oldData): array {
		if ($oldData === null) {
			return ['trigger' => 'updated', 'oldData' => null];
		}

		return [
			'trigger' => 'updated',
			'oldData' => $oldData,
			'changes' => UpdatedDataChanges::between(oldData: $oldData, newData: $newObject->getObject()),
		];
	}//end updatedEntry()

	/**
	 * The data of an object, or null when there is no object.
	 *
	 * @param ObjectEntity|null $object The object, if any.
	 *
	 * @return array<string, mixed>|null
	 */
	private function dataOf(?ObjectEntity $object): ?array {
		if ($object === null) {
			return null;
		}

		return ($object->getObject());
	}//end dataOf()

	/**
	 * Pre-deferral inline behaviour for updates (kill-switch path).
	 *
	 * Forward old/new data on the plain `updated` dispatch too (when an old
	 * object is available) so rules declaring a field-change `condition` can
	 * compare without re-reading versioned history; condition-less `updated`
	 * rules ignore this context. Also evaluate calculatedChange rules when
	 * both old and new objects are available.
	 *
	 * @param ObjectEntity $newObject Persisted new state.
	 * @param ObjectEntity|null $oldObject Pre-update state when available.
	 *
	 * @return void
	 */
	private function dispatchUpdatedInline(ObjectEntity $newObject, ?ObjectEntity $oldObject): void {
		$change = [];
		if ($oldObject !== null) {
			$change = ['_newData' => ($newObject->getObject()), '_oldData' => ($oldObject->getObject())];
		}

		$this->dispatcher->dispatch(object: $newObject, trigger: 'updated', context: $change);
		if ($oldObject !== null) {
			$this->dispatcher->dispatch(object: $newObject, trigger: 'calculatedChange', context: $change);
		}
	}//end dispatchUpdatedInline()

	/**
	 * Buffer one dispatch entry on the deferral service.
	 *
	 * @param ObjectEntity $object The triggering object.
	 * @param array<string, mixed> $extra Trigger-specific entry fields.
	 *
	 * @return void
	 */
	private function deferEntry(ObjectEntity $object, array $extra): void {
		$this->deferral->defer(
			jobClass: ProcessesJobHandlesInterface::ANNOTATION_NOTIFICATION_DISPATCH,
			entry: array_merge(
				[
					'uuid' => (string)$object->getUuid(),
					'register' => (string)$object->getRegister(),
					'schema' => (string)$object->getSchema(),
					'version' => $object->getVersion(),
				],
				$extra
			),
			chunkSize: self::CHUNK_SIZE
		);
	}//end deferEntry()

	/**
	 * Whether the object's schema declares any x-openregister-notifications.
	 *
	 * Cheap request-cached lookup + config-array check; schemas without the
	 * annotation enqueue nothing. Resolution failures return false — the
	 * dispatcher's own schema load would bail identically.
	 *
	 * @param ObjectEntity $object Object whose schema to inspect.
	 *
	 * @return bool True when notification rules are declared.
	 */
	private function schemaDeclaresNotifications(ObjectEntity $object): bool {
		$config = ($this->schemaOf(object: $object)?->getConfiguration() ?? []);
		$notifications = ($config['x-openregister-notifications'] ?? null);

		return is_array($notifications) === true && count($notifications) > 0;
	}//end schemaDeclaresNotifications()

	/**
	 * The object's schema, or null when it has none or it cannot be loaded.
	 *
	 * @param ObjectEntity $object Object whose schema to load.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		if ((string)$object->getSchema() === '') {
			return null;
		}

		try {
			// System read: the definition serves this step's own work (register-schema-read-rbac).
			return $this->schemaMapper->find((string)$object->getSchema(), _rbac: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end schemaOf()
}//end class
