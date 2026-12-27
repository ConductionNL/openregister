<?php

/**
 * OpenRegister NotifyPushListener
 *
 * Listens for object lifecycle events (created/updated/deleted) and pushes
 * real-time notifications to connected browser clients via the Nextcloud
 * notify_push app.
 *
 * Investigation findings (Task 1):
 *  - ObjectCreatedEvent::getObject()    → ObjectEntity (the new object)
 *  - ObjectUpdatedEvent::getObject()    → ObjectEntity (new state, alias of getNewObject())
 *  - ObjectDeletedEvent::getObject()    → ObjectEntity (the deleted object)
 *  - ObjectEntity::getUuid()            → string|null
 *  - ObjectEntity::getRegister()        → string|null (UUID of register)
 *  - ObjectEntity::getSchema()          → string|null (UUID of schema)
 *  - ObjectEntity::getVersion()         → string|null
 *  - Register::getSlug() / Schema::getSlug() → string|null
 *    Slugs are resolved via RegisterMapper and SchemaMapper, injected lazily.
 *  - PermissionHandlerInterface::getReadableByUsers(ObjectEntity) → array<string>
 *    Returns user IDs that can read the object (empty array = all users / broadcast).
 *  - IQueue is resolved lazily from the container (OCA\NotifyPush\Queue\IQueue).
 *    If notify_push is not installed the container throws — soft-fail at most once.
 *  - Registration site: ListenerRegistrar::register(), next to
 *    the GraphQLSubscriptionListener registrations, through
 *    ObjectWritePushInterface (aliased by PlatformListenerBindings).
 *  - IAppConfig key `openregister.push_available` is set to '1' on the first
 *    successful IQueue::push() call (consumed by OpenRegisterAdmin::getPushStatus()).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/add-live-updates/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ObjectWritePushInterface;
use OCA\OpenRegister\Listener\Support\PushSlugResolver;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCA\OpenRegister\Listener\Support\NotifyPushPlatform;

/**
 * Pushes object lifecycle events to browser clients via notify_push.
 *
 * Implements soft-fail behaviour: if notify_push is not installed the listener
 * silently skips without logging warnings. Only one DEBUG entry is emitted per
 * request when the queue cannot be resolved.
 *
 * Static batch mode is provided for bulk-import paths to suppress per-object
 * pushes and instead emit one collection event per (register, schema) pair at
 * the end of the import.
 *
 * @implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent>
 * @implements ObjectWritePushInterface<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Listener must reference three event types
 *   (ObjectCreated/Updated/DeletedEvent), the slug resolver, a container, logger, appConfig,
 *   and PermissionHandlerInterface; each dependency is required for the push-routing.
 */
class NotifyPushListener implements IEventListener, PresencePushInterface, ObjectWritePushInterface {

	/**
	 * Whether the IQueue could not be resolved this request.
	 *
	 * Avoids logging the same DEBUG message multiple times per request.
	 *
	 * @var boolean
	 */
	private static bool $queueUnavailable = false;

	/**
	 * The per-request batch state: batch mode, the accumulated pairs and the seen push keys.
	 *
	 * @var NotifyPushBatch
	 */
	private readonly NotifyPushBatch $batch;

	/**
	 * Constructor.
	 *
	 * @param NotifyPushPlatform $platform Logger, container and app config.
	 * @param ObjectAccessInterface $permissionHandler RBAC handler for reader-list resolution.
	 * @param PushSlugResolver $slugs Resolves register and schema slugs as the system.
	 * @param CollectionHint $hint Sends the collection hints that name no reader groups.
	 *
	 * @spec openspec/changes/add-live-updates/tasks.md#task-4
	 */
	public function __construct(
		private readonly NotifyPushPlatform $platform,
		private readonly ObjectAccessInterface $permissionHandler,
		private readonly PushSlugResolver $slugs,
		private readonly CollectionHint $hint=new CollectionHint(),
	) {
		$this->batch = new NotifyPushBatch(hint: $this->hint);

	}//end __construct()

	/**
	 * Handle an object lifecycle event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline realtime — it is the realtime push channel, and its per-request static
	 *   state (`$seen`, `$batchMode`, `$batchedCollections`) assumes one request lifetime.
	 *
	 * @spec openspec/changes/add-live-updates/tasks.md#task-4
	 */
	#[\Override]
	public function handle(Event $event): void {
		$resolved = $this->resolveEventAction(event: $event);
		if ($resolved === null) {
			return;
		}

		[$action, $object] = $resolved;

		// Lazy-resolve IQueue; soft-fail if notify_push is not installed.
		$queue = $this->resolveQueue();
		if ($queue === null || $this->firstSighting(action: $action, object: $object) === false) {
			return;
		}

		$this->route(run: self::runOf(queue: $queue, actionAndObject: $resolved));
	}//end handle()

	/**
	 * A run for one action on one object, through the given queue.
	 *
	 * @param object                          $queue           The notify_push queue.
	 * @param array{0: string, 1: ObjectEntity} $actionAndObject The action and the object.
	 *
	 * @return NotifyPushRun The run, without payload or readers yet.
	 */
	private static function runOf(object $queue, array $actionAndObject): NotifyPushRun {
		$run        = new NotifyPushRun();
		$run->queue = $queue;
		[$run->action, $run->object] = $actionAndObject;
		return $run;
	}//end runOf()

	/**
	 * The action of an update: a soft delete (an update that sets `deleted`) leaves its
	 * collection and a restore (one that clears it) joins it again.
	 *
	 * @param ObjectUpdatedEvent $event The update.
	 *
	 * @return string `delete` for a soft delete, `create` for a restore, else `update`.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	private function updateAction(ObjectUpdatedEvent $event): string {
		$wasDeleted = empty($event->getOldObject()?->getDeleted()) === false;
		$isDeleted  = empty($event->getNewObject()->getDeleted()) === false;
		if ($wasDeleted === $isDeleted) {
			return 'update';
		}

		if ($isDeleted === true) {
			return 'delete';
		}

		return 'create';
	}//end updateAction()

	/**
	 * Accumulate the object's collection in batch mode, else push it now.
	 *
	 * @param NotifyPushRun $run The queue, action and object.
	 *
	 * @return void
	 */
	private function route(NotifyPushRun $run): void {
		if ($this->batch->isBatchMode() === true) {
			$this->accumulateBatchEntry(object: $run->object);
			return;
		}

		$this->dispatchPushes(run: $run);
	}//end route()

	/**
	 * Record an (uuid, action) pair; false when it has no uuid or was seen this request.
	 *
	 * Per-request deduplication — same (uuid, action) within one request fires once.
	 *
	 * @param string       $action Action verb.
	 * @param ObjectEntity $object The affected object entity.
	 *
	 * @return boolean True the first time the pair is seen.
	 */
	private function firstSighting(string $action, ObjectEntity $object): bool {
		$uuid = $object->getUuid();
		if ($uuid === null || $uuid === '') {
			return false;
		}

		$dedupKey = $uuid . '|' . $action;
		return $this->batch->firstSighting(key: $dedupKey);
	}//end firstSighting()

	/**
	 * Resolve the action verb and object entity from a lifecycle event.
	 *
	 * Returns null for unrecognised event types so handle() can early-return.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string, 1: ObjectEntity}|null Tuple of [action, object], or null.
	 */
	private function resolveEventAction(Event $event): ?array {
		if ($event instanceof ObjectCreatedEvent) {
			return ['create', $event->getObject()];
		}

		if ($event instanceof ObjectUpdatedEvent) {
			return [$this->updateAction(event: $event), $event->getObject()];
		}

		if ($event instanceof ObjectDeletedEvent) {
			return ['delete', $event->getObject()];
		}

		return null;
	}//end resolveEventAction()

	/**
	 * Accumulate a (register-slug, schema-slug) pair during batch mode.
	 *
	 * @param ObjectEntity $object The object whose slugs should be accumulated.
	 *
	 * @return void
	 */
	private function accumulateBatchEntry(ObjectEntity $object): void {
		$registerSlug = $this->slugs->registerSlug(registerUuid: $object->getRegister());
		$schemaSlug = $this->slugs->schemaSlug(schemaUuid: $object->getSchema());

		if ($registerSlug !== null && $schemaSlug !== null) {
			$this->batch->addBatchedCollection(registerSlug: $registerSlug, schemaSlug: $schemaSlug);
		}
	}//end accumulateBatchEntry()

	/**
	 * Dispatch notify_push events for a single object lifecycle action.
	 *
	 * Emits:
	 *   - `or-object-{uuid}` per authorised user (all actions)
	 *   - `or-collection-{register-slug}-{schema-slug}` per authorised user (create/delete only)
	 *
	 * @param NotifyPushRun $run The queue, action (`create`, `update`, `delete`) and object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/add-live-updates/tasks.md#task-4
	 */
	private function dispatchPushes(NotifyPushRun $run): void {
		$run->payload = $this->lifecyclePayload(action: $run->action, object: $run->object);
		$run->readers = $this->permissionHandler->getReadableByUsers(object: $run->object);
		if ($run->readers === []) {
			$this->hintOpenCollection(run: $run);
			return;
		}

		$this->markPushAvailable(pushed: $this->pushToReaders(run: $run));
	}//end dispatchPushes()

	/**
	 * With no resolved readers, hint only an open object's collection (CollectionHint).
	 *
	 * @param NotifyPushRun $run The run, with its payload.
	 *
	 * @return void
	 */
	private function hintOpenCollection(NotifyPushRun $run): void {
		$this->markPushAvailable(
			pushed: $this->hint->toOpenCollection(
				queue: $run->queue,
				open: $this->permissionHandler->readsAreOpen(object: $run->object),
				channel: $this->hint->channelFor(prefix: MessageChannelsInterface::PUSH_COLLECTION, payload: $run->payload),
				payload: $run->payload
			)
		);
	}//end hintOpenCollection()

	/**
	 * Push to the readers on the object's channel, then on its collection's channel when it has one.
	 *
	 * @param NotifyPushRun $run The run, with its payload and readers.
	 *
	 * @return boolean True when at least one push was queued.
	 */
	private function pushToReaders(NotifyPushRun $run): bool {
		$pushed = $this->pushToUsers(run: $run, channel: MessageChannelsInterface::PUSH_OBJECT . '-' . $run->payload['uuid']);

		$collectionChannel = $this->hint->channelFor(prefix: MessageChannelsInterface::PUSH_COLLECTION, payload: $run->payload);
		if ($collectionChannel !== null) {
			$pushed = ($this->pushToUsers(run: $run, channel: $collectionChannel) || $pushed);
		}

		return $pushed;
	}//end pushToReaders()

	/**
	 * The body of a lifecycle push: action, slugs, uuid and version.
	 *
	 * @param string       $action Action verb (`create`, `update`, `delete`).
	 * @param ObjectEntity $object The affected object entity.
	 *
	 * @return array{action: string, register: string|null, schema: string|null, uuid: string|null, version: mixed}
	 */
	private function lifecyclePayload(string $action, ObjectEntity $object): array {
		return [
			'action' => $action,
			'register' => $this->slugs->registerSlug(registerUuid: $object->getRegister()),
			'schema' => $this->slugs->schemaSlug(schemaUuid: $object->getSchema()),
			'uuid' => $object->getUuid(),
			'version' => $object->getVersion(),
		];
	}//end lifecyclePayload()

	/**
	 * Push one message to each of the run's readers on one channel.
	 *
	 * @param NotifyPushRun $run     The queue, the readers and the body.
	 * @param string        $channel The channel.
	 *
	 * @return boolean True when at least one push was queued.
	 */
	private function pushToUsers(NotifyPushRun $run, string $channel): bool {
		$pushed = false;
		foreach ($run->readers as $userId) {
			$run->queue->push(
				'notify_custom',
				[
					'user' => $userId,
					'message' => $channel,
					'body' => $run->payload,
				]
			);
			$pushed = true;
		}

		return $pushed;
	}//end pushToUsers()

	/**
	 * On first successful push, flag the app config so admin UI shows "active".
	 *
	 * @param boolean $pushed Whether anything was pushed.
	 *
	 * @return void
	 */
	private function markPushAvailable(bool $pushed): void {
		if ($pushed === true && $this->platform->appConfig->getValueString('openregister', 'push_available', '') !== '1') {
			$this->platform->appConfig->setValueString('openregister', 'push_available', '1');
		}
	}//end markPushAvailable()

	/**
	 * Enable or disable batch mode.
	 *
	 * When batch mode is active, handle() accumulates (register, schema) pairs
	 * instead of pushing individual object events. Call flushBatch() to emit
	 * one collection event per pair and clear the accumulator.
	 *
	 * @param bool $enabled True to enable batch mode, false to disable.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/add-live-updates/tasks.md#task-4
	 */
	public static function setBatchMode(bool $enabled): void {
		(new NotifyPushBatch())->setBatchMode(enabled: $enabled);
	}//end setBatchMode()

	/**
	 * Reset all static state.
	 *
	 * Intended for test isolation only. Resets batch mode, accumulated
	 * collections, deduplication accumulator, and the queue-unavailable flag.
	 *
	 * @return void
	 *
	 * @internal For use in unit tests only.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public static function resetStaticState(): void {
		(new NotifyPushBatch())->reset();
		self::$queueUnavailable = false;
	}//end resetStaticState()

	/**
	 * Whether any (register, schema) pairs have been accumulated in batch mode.
	 *
	 * Lets import callers skip IQueue resolution entirely when nothing was
	 * accumulated (e.g. notify_push not installed, so handle() never reached
	 * the accumulator) — avoiding even the one DEBUG log of a failed resolve.
	 *
	 * @return bool True when at least one collection event is pending flush.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public static function hasBatchedCollections(): bool {
		return (new NotifyPushBatch())->hasBatchedCollections();
	}//end hasBatchedCollections()

	/**
	 * Accumulate a (register-slug, schema-slug) pair directly, bypassing event dispatch.
	 *
	 * Bulk saves run with lifecycle events DISABLED by default (`events=false`
	 * throughout ImportService / SaveObjects), so handle() never fires during a
	 * standard import and the accumulator would stay empty. Import callers that
	 * already know which collection changed use this entry point to queue the
	 * collection hint themselves; flushBatch() then broadcasts it. Duplicate
	 * pairs collapse onto the same accumulator key — safe to combine with
	 * event-driven accumulation when events ARE enabled.
	 *
	 * @param string $registerSlug The register slug (empty = ignored).
	 * @param string $schemaSlug The schema slug (empty = ignored).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public static function addBatchedCollection(string $registerSlug, string $schemaSlug): void {
		(new NotifyPushBatch())->addBatchedCollection(registerSlug: $registerSlug, schemaSlug: $schemaSlug);
	}//end addBatchedCollection()

	/**
	 * Emit one collection event per accumulated (register, schema) pair and clear state.
	 *
	 * Should be called in a `finally` block after a bulk-import loop, BEFORE
	 * setBatchMode(false) — disabling batch mode clears the accumulator:
	 * ```php
	 * NotifyPushListener::setBatchMode(true);
	 * try {
	 *     // ... import loop
	 * } finally {
	 *     NotifyPushListener::flushBatch($queue);
	 *     NotifyPushListener::setBatchMode(false);
	 * }
	 * ```
	 *
	 * The flush is a collection hint: the payload is slugs + action only, and
	 * clients refetch through the RBAC-filtered REST API, so no data can leak to
	 * unauthorised subscribers. The push server refuses a message without a
	 * `user`, so the hint goes to each user of the given CollectionHint's audience.
	 *
	 * @param object         $queue Resolved IQueue instance.
	 * @param CollectionHint $hint  Sends the hints; without an audience one user-less push per pair.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public static function flushBatch(object $queue, CollectionHint $hint=new CollectionHint()): void {
		(new NotifyPushBatch(hint: $hint))->flushBatch(queue: $queue);

	}//end flushBatch()

	/**
	 * Lazily resolve the IQueue from the container.
	 *
	 * Returns null and logs one DEBUG message per request when notify_push is
	 * not installed or not reachable. Never logs WARNING/ERROR.
	 *
	 * @return object|null The IQueue instance, or null when unavailable.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	private function resolveQueue(): ?object {
		if (self::$queueUnavailable === true) {
			return null;
		}

		try {
			return $this->platform->container->get('OCA\NotifyPush\Queue\IQueue');
		} catch (\Throwable $e) {
			$this->markQueueUnavailable(error: $e);
			return null;
		}
	}//end resolveQueue()

	/**
	 * Remember for the request that the queue is missing, and say so once at DEBUG.
	 *
	 * @param \Throwable $error Why the queue could not be resolved.
	 *
	 * @return void
	 */
	private function markQueueUnavailable(\Throwable $error): void {
		self::$queueUnavailable = true;
		$this->platform->logger->debug(
			message: '[NotifyPushListener] notify_push IQueue not available; push disabled for this request',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $error->getMessage(),
			]
		);
	}//end markQueueUnavailable()

	/**
	 * Push that the readers of an object changed.
	 *
	 * 🔴 ON CHANGE ONLY (D-2). This is called on an arrival, a departure and an
	 * expiry, and NEVER on a renewal that changed nothing. Twenty readers on
	 * one page are twenty writes a minute, which is nothing, and would be twenty
	 * pushes a minute to twenty clients, which is not.
	 *
	 * 🔴 THE AUDIENCE IS THE OBJECT'S (D-3). `getReadableByUsers()` is the same
	 * resolution a lifecycle push takes, so presence can never tell somebody
	 * that an object exists, or that colleagues are interested in it, when they
	 * may not read the object itself.
	 *
	 * Soft-fails, like every other push here: an instance without notify_push
	 * simply has no live presence, and the list still answers on request.
	 *
	 * @param ObjectEntity                     $object  The object whose readers changed.
	 * @param array<int, array<string, mixed>> $present Who is present now.
	 *
	 * @return boolean True when at least one push was queued.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md#requirement-presence-changes-are-pushed-not-polled
	 */
	#[\Override]
	public function pushPresence(ObjectEntity $object, array $present): bool {
		$uuid = $object->getUuid();
		if ($uuid === null || $uuid === '') {
			return false;
		}

		$queue = $this->resolveQueue();
		if ($queue === null) {
			return false;
		}

		$run          = self::runOf(queue: $queue, actionAndObject: ['presence', $object]);
		$run->payload = ['action' => 'presence', 'uuid' => $uuid, 'present' => array_values($present)];
		$run->readers = $this->permissionHandler->getReadableByUsers(object: $object);

		return $this->pushToUsers(run: $run, channel: MessageChannelsInterface::PUSH_OBJECT . '-' . $uuid);
	}//end pushPresence()
}//end class
