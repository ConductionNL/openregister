<?php

/**
 * OpenRegister Webhook Event Listener
 *
 * Listener for webhook events.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-event-payload-input-must-include-full-context-for-mapping-templates
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\AbstractGeoFenceMoveEvent;
use OCA\OpenRegister\Event\AppWebhookEvents;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedInGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectEnteredGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectExitedGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectRevertedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\AppEventWebhookListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookDeliveryListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCA\OpenRegister\Service\WebhookServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * WebhookEventListener dispatches webhooks for all OpenRegister events
 *
 * @template-implements IEventListener<Event>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class WebhookEventListener implements IEventListener, AppEventWebhookListenerInterface, WebhookDeliveryListenerInterface {

	/**
	 * Object save and delete events: event class => [action, getter of the object].
	 *
	 * @var array<class-string<Event>, array{0: string, 1: string}>
	 */
	private const OBJECT_STATE_EVENTS = [
		ObjectCreatedEvent::class => ['create', 'getObject'],
		ObjectUpdatedEvent::class => ['update', 'getNewObject'],
		ObjectDeletedEvent::class => ['delete', 'getObject'],
	];

	/**
	 * Webhook service
	 *
	 * @var WebhookServiceInterface
	 */
	private WebhookServiceInterface $webhookService;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Constructor
	 *
	 * @param WebhookServiceInterface $webhookService Webhook service
	 * @param LoggerInterface $logger Logger
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		WebhookServiceInterface $webhookService,
		LoggerInterface $logger,
	) {
		$this->webhookService = $webhookService;
		$this->logger = $logger;
	}//end __construct()

	/**
	 * Handle event
	 *
	 * @param Event $event The event to handle
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-trigger-flow-and-rule-resolution-must-filter-at-query-time
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listener-isolation-must-prevent-cascading-failures
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#requirement-test-all-backgroundjob-command-cron-and-listener-classes
	 */
	#[\Override]
	public function handle(Event $event): void {
		// A quiet write delivers no webhook.
		if ((new QuietWrites())->silences(event: $event) === true) {
			return;
		}

		$eventClass = get_class($event);

		// No webhook for this event: return before the entity is serialised.
		if ($this->webhookService->hasWebhooksFor(eventName: $eventClass) === false) {
			return;
		}

		$payload = $this->extractPayload(event: $event);

		if ($payload === null) {
			$this->logUnextractable(eventClass: $eventClass);
			return;
		}

		$this->logProcessing(eventClass: $eventClass);

		$this->dispatch(eventClass: $eventClass, payload: $payload);
	}//end handle()

	/**
	 * Dispatch the payload to the webhook service.
	 *
	 * A failure there is logged, never thrown: it must not stop the other
	 * listeners or fail the write that fired the event.
	 *
	 * @param string               $eventClass The event class.
	 * @param array<string, mixed> $payload    The extracted payload.
	 *
	 * @return void
	 */
	private function dispatch(string $eventClass, array $payload): void {
		try {
			$this->webhookService->dispatchEvent(eventName: $eventClass, payload: $payload);
		} catch (\Exception $failure) {
			$this->logDispatchFailure(eventClass: $eventClass, failure: $failure);
		}
	}//end dispatch()

	/**
	 * Log a webhook dispatch that failed.
	 *
	 * @param string     $eventClass The event class.
	 * @param \Exception $failure    What the webhook service threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listener-isolation-must-prevent-cascading-failures
	 */
	private function logDispatchFailure(string $eventClass, \Exception $failure): void {
		$this->logger->error(
			message: '[WebhookEventListener] Dispatching the event to the webhooks failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'event' => $eventClass,
				'error' => $failure->getMessage(),
			]
		);
	}//end logDispatchFailure()

	/**
	 * Log an event no payload could be extracted from.
	 *
	 * @param string $eventClass The event class.
	 *
	 * @return void
	 */
	private function logUnextractable(string $eventClass): void {
		$this->logger->warning(
			message: '[WebhookEventListener] Could not extract payload from event',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'event' => $eventClass,
			]
		);
	}//end logUnextractable()

	/**
	 * Log an event about to be dispatched to the webhooks.
	 *
	 * @param string $eventClass The event class.
	 *
	 * @return void
	 */
	private function logProcessing(string $eventClass): void {
		$this->logger->debug(
			message: '[WebhookEventListener] Processing event for webhooks',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'event' => $eventClass,
			]
		);
	}//end logProcessing()

	/**
	 * Extract payload from event
	 *
	 * Events that carry one entity map to `objectType`, `action` and the
	 * serialised entity under the objectType key (webhook-snapshot-events.json
	 * beside this class: event class => [objectType, action, getter]). Object
	 * create, update and revert events carry more context (objectPayload()).
	 * An event another app declared through AppWebhookEvents returns its own
	 * payload.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The event payload or null if not extractable
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-event-payload-input-must-include-full-context-for-mapping-templates
	 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-a-declared-event-is-delivered-with-its-own-payload
	 */
	private function extractPayload(Event $event): ?array {
		foreach (self::snapshotEvents() as $class => [$objectType, $action, $getter]) {
			if ($event instanceof $class) {
				return [
					'objectType' => $objectType,
					'action' => $action,
					$objectType => $event->{$getter}()->jsonSerialize(),
				];
			}
		}

		// An event another app declared hands over its own payload.
		return ($this->objectPayload(event: $event) ?? (new AppWebhookEvents())->payloadFor(event: $event));
	}//end extractPayload()

	/**
	 * The events whose payload is one serialised entity, from
	 * webhook-snapshot-events.json, read once per process.
	 *
	 * @return array<class-string<Event>, array{0: string, 1: string, 2: string}> Event class => [objectType, action, getter].
	 */
	private static function snapshotEvents(): array {
		static $events = null;
		if ($events === null) {
			$events = json_decode((string) file_get_contents(__DIR__ . '/webhook-snapshot-events.json'), true, 3, JSON_THROW_ON_ERROR);
		}

		return $events;
	}//end snapshotEvents()

	/**
	 * Build the payload of an object create, update or revert event.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The payload, or null for any other event
	 */
	private function objectPayload(Event $event): ?array {
		return ($this->lifecyclePayload(event: $event) ?? $this->geoFencePayload(event: $event) ?? $this->statePayload(event: $event));
	}//end objectPayload()

	/**
	 * Build the payload of an object create, update or revert in progress.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The payload, or null for any other event
	 */
	private function lifecyclePayload(Event $event): ?array {
		if ($event instanceof ObjectCreatingEvent) {
			return $this->creatingPayload(event: $event);
		}

		if ($event instanceof ObjectUpdatingEvent) {
			return $this->updatingPayload(event: $event);
		}

		if ($event instanceof ObjectRevertedEvent) {
			return $this->revertedPayload(event: $event);
		}

		return null;
	}//end lifecyclePayload()

	/**
	 * Build the payload of a created, updated or deleted object.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The payload, or null for any other event
	 */
	private function statePayload(Event $event): ?array {
		foreach (self::OBJECT_STATE_EVENTS as $class => [$action, $getter]) {
			if ($event instanceof $class) {
				$payload = $this->objectStatePayload(object: $event->{$getter}(), action: $action);
				if ($event instanceof ObjectUpdatedEvent) {
					$payload = $this->withUpdateStates(payload: $payload, event: $event);
				}

				return $payload;
			}
		}

		return null;
	}//end statePayload()

	/**
	 * Add the object before and after an update to its payload.
	 *
	 * `newObject` and `oldObject` let a webhook filter on a change rather than
	 * on a state, such as `{"oldObject.status": "draft", "newObject.status":
	 * "final"}`, which matches only the update that made the move. `object`
	 * stays as it was, so existing subscriptions and mappings see the same
	 * payload. Without an old object `oldObject` is null.
	 *
	 * @param array<string, mixed> $payload The update payload.
	 * @param ObjectUpdatedEvent   $event   The event.
	 *
	 * @return array<string, mixed> The payload with both states.
	 *
	 * @spec openspec/specs/webhooks/spec.md#requirement-an-update-payload-carries-the-object-before-and-after
	 */
	private function withUpdateStates(array $payload, ObjectUpdatedEvent $event): array {
		$payload['newObject'] = $payload['object'];
		$payload['oldObject'] = $event->getOldObject()?->jsonSerialize();

		return $payload;
	}//end withUpdateStates()

	/**
	 * Build the payload of an object about to be created.
	 *
	 * @param ObjectCreatingEvent $event The event
	 *
	 * @return array<string, mixed> The payload
	 */
	private function creatingPayload(ObjectCreatingEvent $event): array {
		$object = $event->getObject();
		return [
			'objectType' => 'object',
			'action' => 'creating',
			'object' => $object->jsonSerialize(),
			'register' => $object->getRegister(),
			'schema' => $object->getSchema(),
		];
	}//end creatingPayload()

	/**
	 * Build the payload of an object about to be updated, with its old version.
	 *
	 * @param ObjectUpdatingEvent $event The event
	 *
	 * @return array<string, mixed> The payload
	 */
	private function updatingPayload(ObjectUpdatingEvent $event): array {
		$newObject = $event->getNewObject();
		return [
			'objectType' => 'object',
			'action' => 'updating',
			'newObject' => $newObject->jsonSerialize(),
			'oldObject' => $event->getOldObject()?->jsonSerialize(),
			'register' => $newObject->getRegister(),
			'schema' => $newObject->getSchema(),
		];
	}//end updatingPayload()

	/**
	 * Build the payload of an object reverted to an earlier point.
	 *
	 * @param ObjectRevertedEvent $event The event
	 *
	 * @return array<string, mixed> The payload
	 */
	private function revertedPayload(ObjectRevertedEvent $event): array {
		return [
			'objectType' => 'object',
			'action' => 'reverted',
			'object' => $event->getObject()->jsonSerialize(),
			'revertPoint' => $event->getRevertPoint(),
		];
	}//end revertedPayload()

	/**
	 * Build the payload of an object created inside a geo-fence.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The object, its register and schema, and the geo-fence's name and boundary id; null for any other event
	 *
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
	 */
	private function geoFencePayload(Event $event): ?array {
		if (($event instanceof ObjectCreatedInGeoFenceEvent) === false) {
			return $this->geoFenceMovePayload(event: $event);
		}

		return $this->fencePayload(event: $event, action: 'createdInGeoFence');
	}//end geoFencePayload()

	/**
	 * Build the payload of an updated object entering or leaving a geo-fence.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The created-style payload plus `occurredAt`; null for any other event
	 *
	 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-entering-a-geo-fence
	 */
	private function geoFenceMovePayload(Event $event): ?array {
		if (($event instanceof AbstractGeoFenceMoveEvent) === false) {
			return null;
		}

		$action = 'exitedGeoFence';
		if ($event instanceof ObjectEnteredGeoFenceEvent) {
			$action = 'enteredGeoFence';
		}

		return $this->fencePayload(event: $event, action: $action)
			+ ['occurredAt' => $event->getOccurredAt()->format(\DateTimeInterface::ATOM)];
	}//end geoFenceMovePayload()

	/**
	 * The payload every geo-fence event shares: the object, its register and schema, and the geo-fence.
	 *
	 * @param ObjectCreatedInGeoFenceEvent|AbstractGeoFenceMoveEvent $event The geo-fence event
	 * @param string $action The webhook action name
	 *
	 * @return array<string, mixed> The payload
	 *
	 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-entering-a-geo-fence
	 */
	private function fencePayload(ObjectCreatedInGeoFenceEvent|AbstractGeoFenceMoveEvent $event, string $action): array {
		return $this->objectFields(object: $event->getObject(), action: $action)
			+ ['geoFence' => ['name' => $event->getGeoFenceName(), 'boundaryId' => $event->getBoundaryId()]];
	}//end fencePayload()

	/**
	 * Build the payload of a saved or deleted object.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The object
	 * @param string                             $action The action: create, update or delete
	 *
	 * @return array<string, mixed> The payload, stamped with the current time
	 */
	private function objectStatePayload(\OCA\OpenRegister\Db\ObjectEntity $object, string $action): array {
		return $this->objectFields(object: $object, action: $action) + ['timestamp' => date('c')];
	}//end objectStatePayload()

	/**
	 * The fields every object payload starts with: the object, its uuid, register and schema, and the action.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The object
	 * @param string                             $action The webhook action name
	 *
	 * @return array<string, mixed> The shared fields
	 */
	private function objectFields(\OCA\OpenRegister\Db\ObjectEntity $object, string $action): array {
		return [
			'objectType' => 'object',
			'action' => $action,
			'object' => $object->jsonSerialize(),
			'objectUuid' => $object->getUuid(),
			'register' => $object->getRegister(),
			'schema' => $object->getSchema(),
		];
	}//end objectFields()
}//end class
